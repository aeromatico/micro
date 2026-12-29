<?php namespace Aero\Viral\Components;

use Aero\Viral\Classes\Kyc\KycException;
use Aero\Viral\Classes\Kyc\KycService;
use Aero\Viral\Classes\PayoutQr;
use Aero\Viral\Classes\Video\VideoBilling;
use Aero\Viral\Classes\Video\VideoFactory;
use Aero\Viral\Classes\Account;
use Aero\Viral\Classes\Generations;
use Aero\Viral\Classes\Video\VideoPresets;
use Aero\Viral\Models\AiVideo;
use Aero\Viral\Models\VideoPreset;
use Aero\Viral\Models\Application;
use ApplicationException;
use Auth;
use Cms\Classes\ComponentBase;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Panel de la cuenta: todo lo generado (videos, logos, anuncios), sus recursos y, para las cuentas del sitio, el saldo.
 * El administrador ve aquí la cuenta del tenant master.
 */
class ViralPanel extends ComponentBase
{
    public function componentDetails(): array
    {
        return ['name' => 'Viral · panel', 'description' => 'Generaciones, recursos, saldo y recargas de la cuenta.'];
    }

    public function onRun(): void
    {
        $account = Account::current();
        $user = $account && !$account->isMaster() ? Auth::user() : null;
        $price = VideoBilling::price();
        $this->page['logged'] = (bool) $account;
        $this->page['isAdmin'] = (bool) $account?->isMaster();
        $this->page['account'] = $account?->isMaster() ? 'Administrador' : $user?->email;
        $this->page['siteAccount'] = (bool) $user;
        $this->page['payout'] = $user ? $this->payout() : null;
        $this->page['price'] = $price;
        if (!$account) {
            return;
        }

        $this->page['items'] = Generations::all($account);
        $this->page['music'] = VideoFactory::music();
        $this->page['presets'] = $account->isMaster() ? VideoPreset::where('account', $account->key())->orderBy('id')->get()
            ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'voice' => $p->config['voice_name'] ?? null, 'example' => $p->config['example'] ?? null])->all() : [];
        if (!$user) {
            return;
        }

        $balance = VideoBilling::balance((int) $user->id);
        $this->page['balance'] = $balance;
        $this->page['left'] = $price ? intdiv($balance, $price['coins']) : 0;
        $this->page['packs'] = $price ? $this->packs() : [];
        $this->page['movements'] = VideoBilling::available()
            ? \Aero\Credits\Models\CreditTransaction::where('tenant_id', VideoBilling::walletId((int) $user->id))->latest('id')->limit(15)->get()
                ->map(fn ($t) => [
                    'date'   => $t->created_at?->timezone('America/La_Paz')->format('d/m H:i'),
                    'what'   => ['charge' => 'Consumo', 'refund' => 'Devolución', 'purchase' => 'Recarga', 'gift' => 'Regalo'][$t->kind] ?? 'Ajuste',
                    'amount' => $t->delta,
                ])->all()
            : [];
    }

    public function onItems(): array
    {
        return ['items' => Generations::all($this->account())];
    }

    public function onDelete(): array
    {
        $account = $this->account();
        Generations::delete($account, (string) post('type'), (int) post('id'));

        return ['items' => Generations::all($account)];
    }

    /** Versión corregida de un video con la misma voz. */
    public function onRevise(): array
    {
        $account = $this->admin();
        $video = $account->scope(AiVideo::query())->where('id', (int) post('id'))->first() ?? throw new ApplicationException('Ese video no existe.');
        $config = (array) $video->config;
        $now = ($config['brand'] ?? []) + ['say' => '', 'url' => '', 'accent' => ''];
        $current = [
            'instructions' => $config['instructions'] ?? '', 'music' => $config['music'] ?? '', 'mode' => $config['mode'] ?? 'normal',
            'accent' => $now['accent'], 'brand_say' => $now['say'], 'brand_url' => $now['url'],
        ];
        $changes = [];
        foreach ($current as $key => $value) {
            // Solo lo que de verdad cambió: tocar indicaciones o modo rediseña las escenas.
            $new = post($key);
            if ($new !== null && trim(str_replace("\r", '', (string) $new)) !== trim((string) $value)) {
                $changes[$key] = mb_substr(trim((string) $new), 0, $key === 'instructions' ? 1000 : 40);
            }
        }
        if (isset($changes['accent']) && !preg_match('/^#[0-9a-f]{6}$/i', $changes['accent'])) {
            unset($changes['accent']);
        }
        if (isset($changes['mode'])) {
            $changes['mode'] = \Aero\Viral\Classes\ViralAi::mode($changes['mode']);
        }
        VideoFactory::revise($video, $changes, $account->userId);

        return ['items' => Generations::all($account)];
    }

    public function onSavePreset(): array
    {
        $account = $this->admin();
        $video = $account->scope(AiVideo::query())->where('id', (int) post('id'))->first() ?? throw new ApplicationException('Ese video no existe.');
        VideoPresets::fromVideo($video, (string) post('name'));

        return ['saved' => true];
    }

    public function onDeletePreset(): array
    {
        $preset = VideoPreset::where('account', $this->admin()->key())->find((int) post('id')) ?? throw new ApplicationException('Ese estilo no existe.');
        \Illuminate\Support\Facades\File::deleteDirectory(VideoPresets::path($preset));
        $preset->delete();

        return ['deleted' => true];
    }

    protected function account(): Account
    {
        return Account::current() ?? throw new ApplicationException('Entra a tu cuenta.');
    }

    protected function admin(): Account
    {
        $account = $this->account();

        return $account->isMaster() ? $account : throw new ApplicationException('Solo el administrador puede hacer eso.');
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
