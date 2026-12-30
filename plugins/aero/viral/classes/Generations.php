<?php namespace Aero\Viral\Classes;

use Aero\Viral\Classes\Ads\AdFactory;
use Aero\Viral\Classes\Logo\LogoFactory;
use Aero\Viral\Classes\Video\VideoFactory;
use Aero\Viral\Classes\Voice\VoiceoverFactory;
use Aero\Viral\Models\Ad;
use Aero\Viral\Models\AiVideo;
use Aero\Viral\Models\CharacterVideo;
use Aero\Viral\Models\Logo;
use Aero\Viral\Models\Voiceover;
use ApplicationException;
use Illuminate\Support\Facades\File;
use Media\Classes\MediaLibrary;

/** Todo lo que una cuenta genera, junto: es lo que muestra el panel. */
class Generations
{
    protected const PER_TYPE = 30;

    public static function all(Account $account): array
    {
        $items = [];
        $add = static function ($model, string $type, array $data) use (&$items) {
            $items[] = ['type' => $type, 'key' => "{$type}-{$model->id}", 'sort' => $model->created_at?->timestamp ?? 0,
                'running' => !in_array($model->status, ['ready', 'failed'], true)] + $data;
        };

        foreach ($account->scope(AiVideo::query())->latest('id')->limit(self::PER_TYPE)->get() as $video) {
            $config = (array) $video->config;
            $add($video, 'video', VideoFactory::present($video) + [
                // Corregir reutiliza la voz pagada; por ahora solo la plataforma.
                'fix' => $account->isMaster() && !empty($config['words']) && is_file(VideoFactory::workPath($video) . '/assets/voz.mp3') ? [
                    'instructions' => $config['instructions'] ?? '', 'music' => $config['music'] ?? '', 'mode' => $config['mode'] ?? 'normal',
                    'accent' => $config['brand']['accent'] ?? '#6ee7b7', 'brand_say' => $config['brand']['say'] ?? '', 'brand_url' => $config['brand']['url'] ?? '',
                ] : null,
            ]);
        }
        foreach ($account->scope(Logo::query())->latest('id')->limit(self::PER_TYPE)->get() as $logo) {
            $add($logo, 'logo', LogoFactory::present($logo));
        }
        foreach ($account->scope(Ad::query())->latest('id')->limit(self::PER_TYPE)->get() as $ad) {
            $add($ad, 'ad', AdFactory::present($ad));
        }
        foreach ($account->scope(Voiceover::query())->latest('id')->limit(self::PER_TYPE)->get() as $voiceover) {
            $add($voiceover, 'voice', VoiceoverFactory::present($voiceover));
        }
        // Videos de personajes (HeyGen): solo los genera la plataforma.
        if ($account->isMaster()) {
            foreach (CharacterVideo::with('character')->latest('id')->limit(self::PER_TYPE)->get() as $video) {
                $add($video, 'character', VideoStudio::present($video) + ['title' => ($video->character?->name ?: 'Avatar') . ' · ' . \Str::limit($video->script, 50)]);
            }
        }
        usort($items, static fn ($a, $b) => $b['sort'] <=> $a['sort']);

        return $items;
    }

    /** Borra un pedido terminado (listo o fallido) con sus archivos. No devuelve saldo: ya se produjo o ya se devolvió. */
    public static function delete(Account $account, string $type, int $id): void
    {
        $query = match ($type) {
            'video' => $account->scope(AiVideo::query()),
            'logo' => $account->scope(Logo::query()),
            'ad' => $account->scope(Ad::query()),
            'voice' => $account->scope(Voiceover::query()),
            'character' => $account->isMaster() ? CharacterVideo::query() : null,
            default => null,
        };
        $item = $query?->where('id', $id)->first() ?? throw new ApplicationException('Eso ya no existe.');
        if (!in_array($item->status, ['ready', 'failed'], true)) {
            throw new ApplicationException('Espera a que termine para borrarlo.');
        }
        if (in_array($type, ['logo', 'ad'], true) && $item::where('parent_id', $item->id)->whereIn('status', ['queued', 'working'])->exists()) {
            throw new ApplicationException('Hay un cambio en curso sobre este diseño. Espera a que termine.');
        }

        $media = MediaLibrary::instance();
        if (in_array($type, ['video', 'character', 'voice'], true)) {
            $item->output_path && $media->deleteFiles([$item->output_path]);
            $type === 'video' && File::deleteDirectory(VideoFactory::workPath($item));
        } else {
            $files = array_values(array_filter(array_map(static fn ($c) => $c[$type === 'logo' ? 'kit' : 'file'] ?? null, (array) $item->concepts)));
            $files && $media->deleteFiles($files);
            File::deleteDirectory($type === 'logo' ? LogoFactory::workPath($item) : AdFactory::workPath($item));
        }
        $item->delete();
    }
}
