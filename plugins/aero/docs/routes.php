<?php

use Aero\Docs\Classes\DocsScope;
use Aero\Docs\Models\Guide;
use Illuminate\Support\Facades\Route;

/**
 * HTML crudo de una guía publicada, pensado para incrustarse en un iframe
 * `sandbox="allow-scripts"` desde /guias/{slug}. La CSP es la red de seguridad
 * por si el HTML (generado por IA) intenta cargar algo que no debe: solo se
 * permiten los scripts de cdnjs y las fuentes de Google. La URL lleva ?v=<hash>
 * y por eso la respuesta se puede cachear sin riesgo de servir una versión vieja.
 *
 * frame-ancestors: además de este sitio, solo los paneles de socios que muestran
 * las guías en sus fichas (config aero.docs.frame_ancestors).
 */
Route::get('guias/{slug}/embed', function (string $slug) {
    if (!\Aero\Docs\Models\TenantSetting::enabledFor(DocsScope::currentTenantId())) {
        abort(404);
    }

    $guide = Guide::published()->visibleIn(DocsScope::currentTenantId())
        ->where('slug', $slug)->first();

    abort_unless($guide, 404);

    return response($guide->html, 200, [
        'Content-Type'            => 'text/html; charset=utf-8',
        'Content-Security-Policy' => "default-src 'none'; script-src 'unsafe-inline' https://cdnjs.cloudflare.com; "
            . "style-src 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; "
            . "img-src data: blob:; frame-ancestors 'self' " . implode(' ', (array) config('aero.docs.frame_ancestors', [
                'https://dashboard.boliviahost.com', 'https://dashboard.llajwa.club',
            ])) . '; sandbox allow-scripts',
        'X-Content-Type-Options'  => 'nosniff',
        'Cache-Control'           => 'public, max-age=31536000, immutable',
        'ETag'                    => '"' . $guide->html_hash . '"',
    ]);
})->where('slug', '[A-Za-z0-9_-]+')->middleware('web');

/** /documentacion se mudó a /docs: se conservan los enlaces viejos. */
Route::get('documentacion/{path?}', function (?string $path = null) {
    return redirect('/docs' . ($path ? '/' . $path : ''), 301);
})->where('path', '.*')->middleware('web');
