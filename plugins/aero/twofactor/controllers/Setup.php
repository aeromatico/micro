<?php namespace Aero\TwoFactor\Controllers;

use Aero\TwoFactor\Classes\TwoFactor;
use ApplicationException;
use Backend\Classes\Controller;
use BackendAuth;
use Log;
use Session;
use System\Classes\SettingsManager;

/** Activar o quitar la verificación en dos pasos de la propia cuenta. */
class Setup extends Controller
{
    const SESSION_NEW = 'aero_twofactor.nuevo';

    public $requiredPermissions = ['aero.twofactor.manage'];

    public function __construct()
    {
        parent::__construct();
        SettingsManager::setContext('Aero.TwoFactor', 'twofactor');
        $this->pageTitle = 'Verificación en dos pasos';
    }

    public function index(): void
    {
        $this->vars['row'] = TwoFactor::secretFor((int) $this->user->id);
        $this->vars['suplantando'] = BackendAuth::isImpersonator();
    }

    public function onStart(): array
    {
        $this->guard();
        if (TwoFactor::secretFor((int) $this->user->id)) {
            throw new ApplicationException('Ya está activa. Recarga la página.');
        }

        $secret = TwoFactor::newSecret();
        Session::put(self::SESSION_NEW, encrypt($secret));

        return ['#twofactor' => $this->makePartial('scan', [
            'svg' => TwoFactor::qrSvg($this->user->login, $secret), 'secret' => $secret,
        ])];
    }

    public function onConfirm(): array
    {
        $this->guard(false);
        $stored = Session::get(self::SESSION_NEW);
        if (!$stored) {
            throw new ApplicationException('La sesión expiró. Empieza otra vez.');
        }

        $secret = decrypt($stored);
        $step = TwoFactor::matchStep($secret, (string) post('code'));
        if ($step === null) {
            throw new ApplicationException('El código no coincide. Comprueba que la hora del teléfono sea automática y prueba con el siguiente.');
        }

        $codes = TwoFactor::enable((int) $this->user->id, $secret, $step);
        Session::forget(self::SESSION_NEW);

        return ['#twofactor' => $this->makePartial('codes', ['codes' => $codes, 'nueva' => true])];
    }

    public function onRenewCodes(): array
    {
        $row = $this->guardWithCode();

        return ['#twofactor' => $this->makePartial('codes', ['codes' => TwoFactor::renewRecoveryCodes($row), 'nueva' => false])];
    }

    public function onDisable()
    {
        $this->guardWithCode()->delete();
        Log::notice('aero.twofactor: verificación desactivada', ['user' => $this->user->id, 'ip' => request()->ip()]);
        \Flash::success('Verificación en dos pasos desactivada.');

        return \Redirect::refresh();
    }

    protected function guard(bool $password = true): void
    {
        if (BackendAuth::isImpersonator()) {
            throw new ApplicationException('Vuelve a tu propia cuenta para cambiar esto.');
        }
        if ($password && !$this->user->checkPassword((string) post('password'))) {
            throw new ApplicationException('La contraseña actual no es correcta.');
        }
    }

    protected function guardWithCode(): \Aero\TwoFactor\Models\Secret
    {
        $this->guard();
        $row = TwoFactor::secretFor((int) $this->user->id);
        if (!$row || !TwoFactor::consume($row, (string) post('code'))) {
            throw new ApplicationException('El código no es correcto o ya se usó. Espera el siguiente.');
        }

        return $row;
    }
}
