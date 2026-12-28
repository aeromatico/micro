<?php namespace Aero\Viral\Classes\Logo;

use Aero\Credits\Classes\Credits;
use Aero\Viral\Classes\Video\VideoBilling;
use Aero\Viral\Models\Logo;

/** Cobro de Logos IA: misma billetera que Videos IA; precios en Créditos → Acciones. */
class LogoBilling
{
    public static function action(string $mode): string
    {
        return $mode === 'turbo' ? 'viral.logo.turbo' : 'viral.logo';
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
            'idempotency_key' => 'viral.logo:' . $uuid,
            'source_plugin'   => 'Aero.Viral',
            'reason'          => 'Logo IA',
        ])->id;
    }

    /** Devuelve lo cobrado por un logo que no salió. Repetirlo no devuelve dos veces. */
    public static function refund(Logo $logo): void
    {
        if (!$logo->credit_tx_id || !VideoBilling::available()) {
            return;
        }
        $tx = \Aero\Credits\Models\CreditTransaction::find($logo->credit_tx_id);
        $tx && Credits::refund($tx, "Logo IA {$logo->id} no se pudo producir");
    }
}
