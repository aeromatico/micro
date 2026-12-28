<?php namespace Aero\Viral\Classes\Video;

use Aero\Credits\Classes\Credits;
use Aero\Credits\Classes\Money;
use Aero\Viral\Models\AiVideo;

/**
 * Cobro de Videos IA con Aero.Credits. Las cuentas de viral no son tenants del panel:
 * su billetera usa un id reservado (BASE + id de usuario) que Sites nunca alcanzará,
 * así no aparecen como negocios ni reciben planes, comisiones o renovaciones.
 */
class VideoBilling
{
    public const BASE = 1_000_000_000;

    public static function walletId(int $userId): int
    {
        return self::BASE + $userId;
    }

    public static function available(): bool
    {
        return class_exists(Credits::class);
    }

    /** null = no hay cómo cobrar (sin Aero.Credits, sin la acción o desactivada). */
    public static function price(): ?array
    {
        if (!self::available()) {
            return null;
        }
        try {
            $cost = Credits::cost(config('aero.viral::videos.action'));
        } catch (\RuntimeException) {
            return null;
        }
        if ($cost['amount'] <= 0) {
            return null;
        }

        return [
            'coins' => $cost['amount'],
            'code'  => $cost['type']->code,
            'label' => $cost['type']->label,
            'bs'    => Money::format($cost['amount'] * $cost['type']->priceUnits(), 2, 'ceil'),
        ];
    }

    public static function balance(int $userId): int
    {
        $price = self::price();

        return $price ? Credits::balance(self::walletId($userId), $price['code']) : 0;
    }

    public static function canPay(int $userId): bool
    {
        $price = self::price();

        return $price && self::balance($userId) >= $price['coins'];
    }

    /** @return int id del movimiento */
    public static function charge(int $userId, string $uuid): int
    {
        return Credits::charge(self::walletId($userId), config('aero.viral::videos.action'), [
            'idempotency_key' => 'viral.video:' . $uuid,
            'source_plugin'   => 'Aero.Viral',
            'reason'          => 'Video IA',
        ])->id;
    }

    /** Devuelve lo cobrado por un video que no salió. Repetirlo no devuelve dos veces. */
    public static function refund(AiVideo $video): void
    {
        if (!$video->credit_tx_id || !self::available()) {
            return;
        }
        $tx = \Aero\Credits\Models\CreditTransaction::find($video->credit_tx_id);
        $tx && Credits::refund($tx, "Video IA {$video->id} no se pudo producir");
    }
}
