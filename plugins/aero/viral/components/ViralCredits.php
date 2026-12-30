<?php namespace Aero\Viral\Components;

use Aero\Credits\Classes\Recharges;
use Aero\Viral\Classes\Topup;
use ApplicationException;
use Auth;
use Cms\Classes\ComponentBase;
use Illuminate\Support\Facades\RateLimiter;

/** Página /creditos: ver los montos es público; la cuenta se pide al pagar. */
class ViralCredits extends ComponentBase
{
    public function componentDetails(): array
    {
        return ['name' => 'Viral · créditos', 'description' => 'Recarga de monedas con QR, con montos fijos o libre.'];
    }

    public function onRun(): void
    {
        // Siempre la cuenta del sitio: el administrador no gasta monedas, así que no tiene billetera propia.
        $user = Auth::user();
        $coin = Topup::coin();
        $this->page['account'] = $user?->email;
        $this->page['siteAccount'] = (bool) $user;
        $this->page['coin'] = $coin;
        if (!$coin) {
            return;
        }
        $this->page['amounts'] = Topup::amounts($coin['code']);
        $this->page['minAmount'] = Topup::min();
        $this->page['maxAmount'] = Recharges::maximumAmount();
        $this->page['uses'] = Topup::uses($coin['code']);
        $this->page['balance'] = $user ? Topup::balance((int) $user->id, $coin['code']) : null;
        $this->page['change'] = $user ? Topup::change((int) $user->id, $coin) : null;
        $this->page['pending'] = $user ? Topup::pending((int) $user->id) : null;
    }

    public function onTopup(): array
    {
        $user = Auth::user();
        if (!$user) {
            return ['needsAccount' => true];
        }
        $amount = trim((string) post('amount'));
        if (!preg_match('/^\d{1,6}$/', $amount)) {
            throw new ApplicationException('Escribe el monto en bolivianos, sin centavos.');
        }
        $key = 'viral-buy:' . $user->id;
        if (RateLimiter::tooManyAttempts($key, 6)) {
            throw new ApplicationException('Demasiados intentos. Prueba de nuevo en unos minutos.');
        }
        RateLimiter::hit($key, 600);

        return ['purchase' => $this->attempt(fn () => Topup::start((int) $user->id, (int) $amount))];
    }

    public function onCheckTopup(): array
    {
        $user = $this->user();
        $purchase = Topup::find((int) $user->id, (int) post('id'));

        return ['status' => $purchase?->status ?? 'not_found']
            + ($purchase?->status === 'paid' ? ['balance' => Topup::balance((int) $user->id, $purchase->lines[0]['code'])] : []);
    }

    /** Descarta el QR para elegir otro monto. Si igual llegara a pagarse, las monedas se acreditan. */
    public function onCancelTopup(): array
    {
        if ($purchase = Topup::find((int) $this->user()->id, (int) post('id'))) {
            Recharges::cancel($purchase);
        }

        return ['ok' => true];
    }

    public function onUseChange(): array
    {
        return ['coins' => $this->attempt(fn () => Topup::useChange((int) $this->user()->id))];
    }

    protected function attempt(callable $run): mixed
    {
        try {
            return $run();
        } catch (\InvalidArgumentException $e) {
            throw new ApplicationException($e->getMessage());
        } catch (ApplicationException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            // El detalle puede venir del banco: al registro, no a la pantalla.
            \Log::error('Viral: no se pudo iniciar una recarga: ' . $e->getMessage());
            throw new ApplicationException('No pudimos generar el QR. Intenta de nuevo en unos minutos.');
        }
    }

    protected function user()
    {
        return Auth::user() ?? throw new ApplicationException('Entra a tu cuenta.');
    }
}
