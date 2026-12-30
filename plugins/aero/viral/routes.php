<?php

use Aero\Viral\Classes\Account;
use Aero\Viral\Classes\Library\Library;
use Aero\Viral\Classes\Kyc\DiditWebhook;
use Aero\Viral\Classes\Kyc\KycService;
use Aero\Viral\Classes\Mia\Mia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Webhook de Didit. Responde rápido (Didit corta a los 5 s): firma → aplicar → 200.
 * Dominio habilitado en Cloudflare para la IP de entrega de Didit (18.203.201.92).
 */
Route::post('viral/webhooks/didit', function (Request $request) {
    $headers = [];
    foreach (['x-signature', 'x-signature-v2', 'x-signature-previous', 'x-signature-v2-previous', 'x-timestamp'] as $h) {
        $headers[$h] = $request->header($h);
    }

    if (!DiditWebhook::verify($request->getContent(), $headers, (string) config('services.didit.webhook_secret'))) {
        return response()->json(['ok' => false], 401);
    }

    $applied = (new KycService)->handleWebhook((array) json_decode($request->getContent(), true));

    return response()->json(['ok' => true, 'applied' => $applied]);
})->middleware(['web', 'throttle:120,1'])->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class]);

/** Archivos de la biblioteca: privados, solo para su cuenta. */
Route::get('viral/asset/{uuid}', function (string $uuid) {
    $account = Account::current();
    abort_unless($account, 404);
    try {
        $asset = Library::asset($account, $uuid);
    } catch (\ApplicationException $e) {
        abort(404);
    }
    abort_unless(is_file($asset->path()), 404);

    return response()->file($asset->path(), ['Content-Type' => $asset->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=3600']);
})->middleware('web');

/** Mia responde en vivo: el texto llega por partes y al final los datos (campos y respuestas rápidas). */
Route::post('viral/mia', function (Request $request) {
    abort_unless(hash_equals((string) csrf_token(), (string) $request->header('X-CSRF-TOKEN')), 419);
    $input = (array) $request->json()->all();
    // La cuenta y el dueño del proyecto se fijan antes de responder: después la sesión ya no se guarda.
    Mia::owner();

    return response()->stream(function () use ($input) {
        // Si la persona cierra la página, la respuesta igual se guarda en su proyecto.
        ignore_user_abort(true);
        set_time_limit(150);
        $emit = static function (array $data) {
            echo 'data: ' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n\n";
            ob_get_level() && @ob_flush();
            flush();
        };
        try {
            $sent = '';
            $emit(['done' => Mia::reply($input, static function (string $text) use ($emit, &$sent) {
                if ($text !== $sent) {
                    $emit(str_starts_with($text, $sent) ? ['add' => substr($text, strlen($sent))] : ['text' => $text]);
                    $sent = $text;
                }
            })]);
        } catch (\ApplicationException $e) {
            $emit(['error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            \Log::error('Viral: Mia: ' . $e->getMessage());
            $emit(['error' => 'No pude responder. Inténtalo de nuevo.']);
        }
    }, 200, ['Content-Type' => 'text/event-stream; charset=utf-8', 'Cache-Control' => 'no-cache, no-transform', 'X-Accel-Buffering' => 'no']);
})->middleware(['web', 'throttle:60,1']);
