<?php namespace Aero\Sites\Http\Controllers;

use Aero\Sites\Jobs\DispatchContactNotification;
use Aero\Sites\Models\ContactConfig;
use Aero\Sites\Models\ContactSubmission;
use Aero\Sites\Models\Release;
use Aero\Sites\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\RateLimiter;

/** Archivos y formulario de las portadas propias. Solo responden en el dominio de su tenant. */
class ReleaseController extends Controller
{
    protected const TYPES = [
        'html' => 'text/html; charset=utf-8', 'htm' => 'text/html; charset=utf-8', 'css' => 'text/css; charset=utf-8',
        'js' => 'text/javascript; charset=utf-8', 'json' => 'application/json', 'svg' => 'image/svg+xml',
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'gif' => 'image/gif',
        'avif' => 'image/avif', 'ico' => 'image/x-icon', 'woff' => 'font/woff', 'woff2' => 'font/woff2',
        'txt' => 'text/plain; charset=utf-8', 'mp4' => 'video/mp4', 'webm' => 'video/webm',
    ];

    public function asset(Request $request, int $id, string $key, string $path)
    {
        $tenant = Tenant::resolveFromDomain($request->getHost());
        $release = $tenant ? Release::where('tenant_id', $tenant->id)->find($id) : null;

        abort_unless($release && hash_equals($release->key, $key), 404);

        $root = realpath($release->directory());
        $file = $root ? realpath($release->file($path)) : false;
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        abort_unless($file && str_starts_with($file, $root . DIRECTORY_SEPARATOR) && is_file($file) && isset(self::TYPES[$extension]), 404);

        return response()->file($file, [
            'Content-Type'           => self::TYPES[$extension],
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'public, max-age=31536000, immutable',
        ]);
    }

    public function contact(Request $request)
    {
        $tenant = Tenant::resolveFromDomain($request->getHost());
        abort_unless($tenant, 404);

        $config = ContactConfig::where('tenant_id', $tenant->id)->first();
        if ($config && (!$config->contact_enabled || !($config->form_enabled ?? true))) {
            return response()->json(['message' => 'El formulario no está disponible.'], 403);
        }

        $done = $config?->success_message ?: '¡Mensaje recibido! Te responderemos pronto.';

        // Trampa para bots: responde igual que un envío correcto, sin guardar.
        if ($request->input('sitio_web')) {
            return response()->json(['message' => $done]);
        }

        $limit = 'contact:' . $request->ip() . ':' . $tenant->id;
        if (RateLimiter::tooManyAttempts($limit, 3)) {
            return response()->json(['message' => 'Demasiados intentos. Prueba más tarde.'], 429);
        }

        $validator = \Validator::make($request->all(), [
            'nombre'   => 'required|string|min:2|max:100',
            'telefono' => 'required|string|min:6|max:30',
            'mensaje'  => 'required|string|min:5|max:2000',
        ], [
            'nombre.required'   => 'Escribe tu nombre.',
            'telefono.required' => 'Escribe tu teléfono.',
            'telefono.min'      => 'El teléfono es muy corto.',
            'mensaje.required'  => 'Escribe tu mensaje.',
            'mensaje.min'       => 'El mensaje es muy corto.',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }

        RateLimiter::hit($limit, 3600);

        $submission = ContactSubmission::create([
            'tenant_id' => $tenant->id,
            'name'      => $request->input('nombre'),
            'email'     => '',
            'phone'     => $request->input('telefono'),
            'message'   => $request->input('mensaje'),
            'metadata'  => ['ip' => $request->ip(), 'ua' => $request->userAgent(), 'referer' => $request->header('referer')],
            'status'    => 'pending',
        ]);

        DispatchContactNotification::dispatch($submission);

        return response()->json(['message' => $done]);
    }
}
