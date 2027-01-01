<?php namespace Aero\TwoFactor\Classes;

use Backend;
use BackendAuth;
use Closure;
use Illuminate\Http\Request;
use Session;

/**
 * Con la verificación activa, una sesión del backend no sirve para nada hasta dar el código.
 * Solo quedan abiertas la pantalla del código, el cierre de sesión y los estilos combinados.
 */
class RequireSecondFactor
{
    public function handle(Request $request, Closure $next)
    {
        // Visitantes sin sesión del backend: ni una consulta de más.
        if (!Session::has('admin_auth') && !$request->cookies->has('admin_auth')) {
            return $next($request);
        }

        // Quien suplanta a un cliente se verifica con SU cuenta, no con la del cliente.
        $user = BackendAuth::check() ? BackendAuth::getRealUser() : null;
        $row = $user ? TwoFactor::secretFor((int) $user->id) : null;

        if (!$row || TwoFactor::isVerified($row) || $this->isOpen($request)) {
            return $next($request);
        }

        if ($request->ajax() || $request->expectsJson() || !$request->isMethod('GET')) {
            return response('Falta el código de verificación en dos pasos. Recarga la página.', 403);
        }

        Session::put(TwoFactor::SESSION_BACK, $request->getRequestUri());

        return redirect(Backend::url('aero/twofactor/challenge'));
    }

    protected function isOpen(Request $request): bool
    {
        $base = trim(Backend::uri(), '/');

        return $request->is($base . '/aero/twofactor/challenge', $base . '/backend/auth/signout', 'combine/*');
    }
}
