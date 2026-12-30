<?php namespace Aero\Viral\Classes;

use Aero\Credits\Classes\Credits;
use Aero\Credits\Classes\Money;
use Aero\Credits\Classes\Recharges;
use Aero\Credits\Models\CreditAction;
use Aero\Credits\Models\CreditPurchase;
use Aero\Credits\Models\CreditType;
use Aero\Viral\Classes\Video\VideoBilling;

/**
 * Recarga de monedas de una cuenta de viral, con el mismo cobro por QR del portal principal
 * (Aero.Credits → Aero.Pay). Al confirmarse el pago, Aero.Credits acredita solo.
 */
class Topup
{
    /** Generadores con los que se explica para qué alcanza una recarga. */
    protected const USES = ['viral.video' => ['video', 'videos'], 'viral.logo' => ['logo', 'logos'], 'viral.ad' => ['anuncio', 'anuncios'], 'viral.voice' => ['audio', 'audios']];

    /** La moneda con la que se paga en viral. null = todavía no se puede recargar. */
    public static function coin(): ?array
    {
        $price = VideoBilling::price();
        if (!$price || !\Aero\Credits\Models\Settings::purchaseBankAccount()) {
            return null;
        }
        $units = CreditType::findByCode($price['code'])->priceUnits();

        return $units > 0 ? ['code' => $price['code'], 'label' => $price['label'], 'units' => $units, 'price' => Money::price($units)] : null;
    }

    public static function min(): int
    {
        return (int) config('aero.viral::credits.min');
    }

    /** @return array<int, int> monto en Bs => monedas que se reciben */
    public static function amounts(string $coin): array
    {
        $out = [];
        foreach ((array) config('aero.viral::credits.amounts') as $amount) {
            try {
                $out[$amount] = Recharges::quoteFree($amount, $coin, self::min())['coins'];
            } catch (\InvalidArgumentException) {
                continue; // por encima del máximo
            }
        }

        return $out;
    }

    /** Lo que cuesta cada generador en esa moneda. */
    public static function uses(string $coin): array
    {
        $actions = CreditAction::with('creditType')->whereIn('code', array_keys(self::USES))->where('is_active', true)->get()->keyBy('code');
        $out = [];
        foreach (self::USES as $code => [$one, $many]) {
            $action = $actions->get($code);
            if ($action && $action->default_cost > 0 && $action->creditType?->code === $coin) {
                $out[] = ['one' => $one, 'many' => $many, 'cost' => (int) $action->default_cost];
            }
        }

        return $out;
    }

    /** @throws \InvalidArgumentException|\RuntimeException */
    public static function start(int $userId, int $amount): array
    {
        $coin = self::coin() ?? throw new \RuntimeException('Las recargas no están disponibles en este momento.');

        return self::present(Recharges::createFree(VideoBilling::walletId($userId), $amount, $coin['code'], self::min()));
    }

    public static function find(int $userId, int $id): ?CreditPurchase
    {
        return CreditPurchase::where('tenant_id', VideoBilling::walletId($userId))->find($id);
    }

    /** La recarga que quedó a medio pagar (p. ej. al volver de la app del banco). */
    public static function pending(int $userId): ?array
    {
        $purchase = CreditPurchase::where('tenant_id', VideoBilling::walletId($userId))
            ->where('status', CreditPurchase::PENDING)->where('expires_at', '>', now())->latest('id')->first();

        return $purchase ? self::present($purchase) : null;
    }

    public static function balance(int $userId, string $coin): int
    {
        return Credits::balance(VideoBilling::walletId($userId), $coin);
    }

    /** El cambio de las recargas: cuánto es y cuántas monedas ya se pueden sacar de ahí. */
    public static function change(int $userId, array $coin): array
    {
        $units = Credits::walletUnits(VideoBilling::walletId($userId));

        return ['units' => $units, 'label' => Money::label($units), 'coins' => intdiv($units, $coin['units'])];
    }

    /** Pasa a monedas todo el cambio que alcance. */
    public static function useChange(int $userId): int
    {
        $coin = self::coin() ?? throw new \RuntimeException('Las recargas no están disponibles en este momento.');
        $coins = self::change($userId, $coin)['coins'];
        if ($coins < 1) {
            throw new \InvalidArgumentException('Tu cambio todavía no alcanza para una moneda.');
        }
        Credits::buyWithWallet(VideoBilling::walletId($userId), $coin['code'], $coins);

        return $coins;
    }

    protected static function present(CreditPurchase $purchase): array
    {
        $image = \Aero\Pay\Models\QrCode::find($purchase->qr_code_id)?->qr_image;

        return [
            'id'      => $purchase->id,
            'amount'  => number_format($purchase->amount_bob, 2, ',', '.'),
            'coins'   => $purchase->totalCoins(),
            'change'  => $purchase->wallet_units > 0 ? Money::label((int) $purchase->wallet_units) : null,
            'qr'      => $image ? 'data:image/png;base64,' . $image : null,
            // Segundos y no una hora: el reloj del teléfono puede estar mal.
            'seconds' => max(0, (int) now()->diffInSeconds($purchase->expires_at)),
        ];
    }
}
