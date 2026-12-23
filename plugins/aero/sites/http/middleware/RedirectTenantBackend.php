<?php namespace Aero\Sites\Http\Middleware;

use Aero\Sites\Models\Domain;
use Aero\Sites\Models\Tenant;
use Closure;

/**
 * El panel no se sirve en los dominios de los tenants: sus sitios ejecutan JS
 * propio (plantillas, código, sitios subidos o generados) y compartir origen con
 * el backend permitiría usar la sesión de quien lo visite.
 *
 * Solo el tenant `master` (plataforma) conserva /backend en su dominio; por eso
 * allí no se publican sitios subidos por terceros.
 */
class RedirectTenantBackend
{
    public const EXEMPT_HANDLE = 'master';

    public function handle($request, Closure $next)
    {
        $prefix = trim((string) \Backend::uri(), '/');

        if ($prefix === '' || !($request->is($prefix) || $request->is($prefix . '/*'))) {
            return $next($request);
        }

        $panel = (string) parse_url((string) config('app.url'), PHP_URL_HOST);
        $tenant = $panel !== '' && $request->getHost() !== $panel ? $this->tenantOf($request->getHost()) : null;

        if (!$tenant || $tenant->handle === self::EXEMPT_HANDLE) {
            return $next($request);
        }

        // Un formulario o AJAX del panel no se reenvía: se rechaza.
        if (!$request->isMethod('GET') && !$request->isMethod('HEAD')) {
            return response('El panel está en https://' . $panel, 403);
        }

        $query = $request->query();
        $query['tenant'] = $tenant->handle;

        return redirect()->away(
            'https://' . $panel . '/' . ltrim($request->path(), '/') . '?' . http_build_query($query)
        );
    }

    /** Tenant dueño del host, cualquiera sea su estado (un sitio pendiente tampoco sirve el panel). */
    protected function tenantOf(string $host): ?Tenant
    {
        return Domain::where('domain', $host)->first()?->tenant
            ?? Tenant::resolveFromSubdomain($host);
    }
}
