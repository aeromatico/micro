<?php namespace Aero\Viral\Classes\Voice;

use Aero\Viral\Classes\Video\VideoBilling;
use Aero\Viral\Models\Voiceover;
use ApplicationException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Media\Classes\MediaLibrary;

/** Voces IA: valida el pedido, lo cobra y genera el audio en el momento (tarda unos segundos). */
class VoiceoverFactory
{
    public const MAX_TEXT = 1000;
    public const ACTION = 'viral.voice';

    /** null = no hay cómo cobrar. */
    public static function price(): ?array
    {
        if (!VideoBilling::available()) {
            return null;
        }
        try {
            $cost = \Aero\Credits\Classes\Credits::cost(self::ACTION);
        } catch (\RuntimeException) {
            return null;
        }

        return $cost['amount'] > 0 ? ['coins' => $cost['amount'], 'code' => $cost['type']->code, 'label' => $cost['type']->label] : null;
    }

    public static function balance(int $userId): ?int
    {
        $price = self::price();

        return $price ? \Aero\Credits\Classes\Credits::balance(VideoBilling::walletId($userId), $price['code']) : null;
    }

    public static function request(int $userId, string $requester, string $voiceId, string $text, bool $charge = false, array $options = []): Voiceover
    {
        $voice = Voices::find($voiceId, $requester === 'admin') ?? throw new ApplicationException('Elige una voz de la lista.');
        $text = trim(str_replace("\r", '', $text));
        if (mb_strlen($text) < 2 || mb_strlen($text) > self::MAX_TEXT) {
            throw new ApplicationException('Escribe entre 2 y ' . self::MAX_TEXT . ' caracteres.');
        }

        $item = new Voiceover;
        $item->uuid = (string) Str::uuid();
        $item->requested_by = $userId;
        $item->requester_type = $requester;
        $item->voice = $voice['id'];
        $item->voice_name = mb_substr($voice['name'], 0, 80);
        $item->text = $text;
        if ($charge) {
            try {
                $item->credit_tx_id = \Aero\Credits\Classes\Credits::charge(VideoBilling::walletId($userId), self::ACTION, [
                    'idempotency_key' => 'viral.voice:' . $item->uuid, 'source_plugin' => 'Aero.Viral', 'reason' => 'Voz IA',
                ])->id;
            } catch (\Aero\Credits\Classes\Exceptions\InsufficientCreditsException) {
                throw new ApplicationException('Te falta saldo para este audio.');
            }
        }
        $temp = storage_path('app/viral-voices/' . $item->uuid . '.mp3');
        try {
            $item->save();
            File::ensureDirectoryExists(dirname($temp));
            Voices::synthesize($item->voice, $text, $temp, $options);
            $item->output_path = 'viral/voces-ia/' . $item->uuid . '.mp3';
            MediaLibrary::instance()->put($item->output_path, File::get($temp));
            $item->status = 'ready';
            $item->save();
        } catch (\Throwable $e) {
            \Log::error('Viral: voz IA ' . $item->uuid . ': ' . $e->getMessage());
            $item->status = 'failed';
            $item->output_path = null;
            $item->error_message = 'No se pudo generar el audio.';
            $item->exists && $item->save();
            self::refund($item);
            // El detalle del proveedor solo lo ve el administrador.
            throw new ApplicationException($requester === 'admin' ? $e->getMessage() : 'No se pudo generar el audio. No se te cobró; prueba de nuevo o con otra voz.');
        } finally {
            File::delete($temp);
        }

        return $item;
    }

    public static function refund(Voiceover $item): void
    {
        if (!$item->credit_tx_id || !VideoBilling::available()) {
            return;
        }
        $tx = \Aero\Credits\Models\CreditTransaction::find($item->credit_tx_id);
        $tx && \Aero\Credits\Classes\Credits::refund($tx, "Voz IA {$item->uuid} no se pudo producir");
    }

    public static function present(Voiceover $item): array
    {
        return [
            'id'     => $item->id,
            'title'  => $item->voice_name . ' · ' . Str::limit($item->text, 50),
            'status' => $item->status,
            'error'  => $item->error_message,
            'audio'  => $item->output_path ? MediaLibrary::url($item->output_path) : null,
            'date'   => $item->created_at?->timezone('America/La_Paz')->format('d/m H:i'),
        ];
    }
}
