<?php namespace Aero\Viral\Classes\Ads;

use Aero\Credits\Classes\Credits;
use Aero\Viral\Classes\Video\VideoBilling;
use Aero\Viral\Models\Ad;

/** Cobro de Ads IA: misma billetera que Videos y Logos; precios en Créditos → Acciones. */
class AdBilling
{
    public static function action(string $mode): string
    {
        return $mode === 'turbo' ? 'viral.ad.turbo' : 'viral.ad';
    }

    /** null = no hay cómo cobrar ese modo. */
    public static function price(string $mode): ?array
    {
        if (!VideoBilling::available()) {
            return null;
        }
        try {
            $cost = Credits::cost(self::action($mode));
        } catch (\RuntimeException) {
            return null;
        }

        return $cost['amount'] > 0 ? ['coins' => $cost['amount'], 'code' => $cost['type']->code, 'label' => $cost['type']->label] : null;
    }

    public static function balance(int $userId): ?int
    {
        $price = self::price('normal');

        return $price ? Credits::balance(VideoBilling::walletId($userId), $price['code']) : null;
    }

    /** @return int id del movimiento */
    public static function charge(int $userId, string $mode, string $uuid): int
    {
        return Credits::charge(VideoBilling::walletId($userId), self::action($mode), [
            'idempotency_key' => 'viral.ad:' . $uuid,
            'source_plugin'   => 'Aero.Viral',
            'reason'          => 'Anuncio IA',
        ])->id;
    }

    /** Devuelve lo cobrado por un anuncio que no salió. Repetirlo no devuelve dos veces. */
    public static function refund(Ad $ad): void
    {
        if (!$ad->credit_tx_id || !VideoBilling::available()) {
            return;
        }
        $tx = \Aero\Credits\Models\CreditTransaction::find($ad->credit_tx_id);
        $tx && Credits::refund($tx, "Anuncio IA {$ad->id} no se pudo producir");
    }
}
