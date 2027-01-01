<?php namespace Aero\TwoFactor\Controllers;

use Aero\TwoFactor\Classes\TwoFactor;
use ApplicationException;
use Backend;
use Backend\Classes\Controller;
use BackendAuth;
use Flash;
use Request;
use Session;

/** Pide el código después del ingreso. Es pública para el núcleo; aquí se exige sesión a mano. */
class Challenge extends Controller
{
    protected $publicActions = ['index'];

    public function __construct()
    {
        parent::__construct();
        $this->layout = 'auth';
        $this->bodyClass = 'signin';
        $this->pageTitle = 'Verificación en dos pasos';
    }

    public function index()
    {
        $this->setResponseHeader('Cache-Control', 'no-cache, no-store, must-revalidate');

        if (!BackendAuth::check()) {
            return Backend::redirect('backend/auth/signin');
        }

        $row = TwoFactor::secretFor((int) BackendAuth::getRealUser()->id);
        if (!$row || TwoFactor::isVerified($row)) {
            return Backend::redirect('backend');
        }

        if (Request::isMethod('POST') && post('postback')) {
            try {
                if (TwoFactor::consume($row, (string) post('code'))) {
                    TwoFactor::markVerified($row);

                    return redirect($this->backUrl());
                }
                Flash::error('El código no es correcto o ya se usó. Espera el siguiente y vuelve a probar.');
            } catch (ApplicationException $e) {
                Flash::error($e->getMessage());
            }
        }
    }

    /** Solo rutas de este mismo sitio. */
    protected function backUrl(): string
    {
        $back = (string) Session::pull(TwoFactor::SESSION_BACK);

        return preg_match('#^/(?![/\\\\])#', $back) ? $back : Backend::url('backend');
    }
}
