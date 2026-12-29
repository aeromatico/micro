<?php namespace Aero\Viral\Components;

use Aero\Viral\Classes\Kyc\KycException;
use Aero\Viral\Classes\Kyc\KycService;
use Aero\Viral\Classes\PayoutQr;
use Aero\Viral\Classes\Video\VideoBilling;
use Aero\Viral\Classes\Video\VideoFactory;
use Aero\Viral\Models\AiVideo;
use Aero\Viral\Models\Application;
use ApplicationException;
use Auth;
use Cms\Classes\ComponentBase;
use Illuminate\Support\Facades\RateLimiter;

/** Panel de la cuenta: saldo, recarga por QR, sus videos y sus movimientos. */
class ViralPanel extends ComponentBase
{
    public function componentDetails(): array
    {
        return ['name' => 'Viral · panel', 'description' => 'Saldo, recargas y videos de la cuenta.'];
    }

    public function onRun(): void
    {
        $user = Auth::user();
        $price = VideoBilling::price();
        $this->page['logged'] = (bool) $user;
        $this->page['payout'] = $user ? $this->payout() : null;
        $this->page['price'] = $price;
        if (!$user) {
            return;
        }

        $balance = VideoBilling::balance((int) $user->id);
        $this->page['balance'] = $balance;
        $this->page['left'] = $price ? intdiv($balance, $price['coins']) : 0;
        $this->page['packs'] = $price ? $this->packs() : [];
        $this->page['videos'] = AiVideo::where('requester_type', 'user')->where('requested_by', $user->id)->latest('id')->limit(30)->get()
            ->map(fn ($v) => VideoFactory::present($v))->all();
        $this->page['movements'] = VideoBilling::available()
            ? \Aero\Credits\Models\CreditTransaction::where('tenant_id', VideoBilling::walletId((int) $user->id))->latest('id')->limit(15)->get()
                ->map(fn ($t) => [
                    'date'   => $t->created_at?->timezone('America/La_Paz')->format('d/m H:i'),
                    'what'   => ['charge' => 'Video', 'refund' => 'Devolución', 'purchase' => 'Recarga', 'gift' => 'Regalo'][$t->kind] ?? 'Ajuste',
                    'amount' => $t->delta,
                ])->all()
            : [];
    }

    public function onBuy(): array
    {
        $user = $this->user();
        $price = VideoBilling::price() ?? throw new ApplicationException('Las recargas no están disponibles.');
        $count = (int) post('videos');
        if (!in_array($count, config('aero.viral::videos.packs'), true)) {
            throw new ApplicationException('Elige uno de los paquetes.');
        }
        $key = 'viral-buy:' . $user->id;
        if (RateLimiter::tooManyAttempts($key, 6)) {
            throw new ApplicationException('Demasiados intentos. Prueba de nuevo en unos minutos.');
        }
        RateLimiter::hit($key, 600);

        try {
            $purchase = \Aero\Credits\Classes\Recharges::createExact(VideoBilling::walletId((int) $user->id), $price['code'], $count * $price['coins']);
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            throw new ApplicationException($e->getMessage());
        }
        $qr = \Aero\Pay\Models\QrCode::find($purchase->qr_code_id);

        return [
            'id'     => $purchase->id,
            'amount' => number_format($purchase->amount_bob, 2, ',', '.'),
            'qr'     => $qr?->qr_image ? 'data:image/png;base64,' . $qr->qr_image : null,
        ];
    }

    public function onCheckPurchase(): array
    {
        $purchase = \Aero\Credits\Models\CreditPurchase::where('tenant_id', VideoBilling::walletId((int) $this->user()->id))->find((int) post('id'));

        return ['status' => $purchase?->status ?? 'not_found'];
    }

    /** Inicia o continúa la verificación de identidad (requisito para cargar el QR) y devuelve la URL de Didit. */
    public function onStartKyc(): array
    {
        $app = $this->application();
        $key = 'viral-kyc:' . $app->id;
        if (RateLimiter::tooManyAttempts($key, 6)) {
            throw new ApplicationException('Demasiados intentos. Prueba de nuevo en unos minutos.');
        }
        RateLimiter::hit($key, 600);

        try {
            return ['url' => (new KycService)->start($app, url('/panel') . '?kyc=1')];
        } catch (KycException $e) {
            throw new ApplicationException($e->getMessage());
        }
    }

    public function onPayoutQr(): array
    {
        $app = $this->application();
        $key = 'viral-payout-qr:' . $app->id;
        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw new ApplicationException('Demasiados intentos. Prueba de nuevo en unos minutos.');
        }
        RateLimiter::hit($key, 600);
        PayoutQr::store($app, request()->file('qr'));

        return ['saved' => true];
    }

    protected function payout(): ?array
    {
        $app = Application::where('user_id', $this->user()->id)->latest('id')->first();
        if (!$app) {
            return null;
        }
        $png = PayoutQr::contents($app);

        return [
            'kyc'       => $app->kyc_status,
            'available' => KycService::isAvailable(),
            'qr'        => $png === null ? null : 'data:image/png;base64,' . base64_encode($png),
        ];
    }

    protected function application(): Application
    {
        return Application::where('user_id', $this->user()->id)->latest('id')->first()
            ?? throw new ApplicationException('Primero envía tu postulación.');
    }

    protected function packs(): array
    {
        $packs = [];
        foreach (config('aero.viral::videos.packs') as $videos) {
            try {
                $quote = \Aero\Credits\Classes\Recharges::quoteExact(VideoBilling::price()['code'], $videos * VideoBilling::price()['coins']);
            } catch (\InvalidArgumentException) {
                continue; // fuera del mínimo o máximo de recarga
            }
            $packs[] = ['videos' => $videos, 'amount' => number_format($quote['amount'], 2, ',', '.')];
        }

        return $packs;
    }

    protected function user()
    {
        return Auth::user() ?? throw new ApplicationException('Entra a tu cuenta.');
    }
}
