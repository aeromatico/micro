<?php

use Aero\Services\Http\Controllers\MenuController;
use Aero\Services\Http\Controllers\PanelController;
use Illuminate\Support\Facades\Route;

// Público y de solo lectura (mismos datos que el megamenú); throttle por IP.
Route::get('api/v1/services/menu', [MenuController::class, 'index'])->middleware('throttle:60,1');

Route::get('api/v1/services/panels', [PanelController::class, 'index'])->middleware('throttle:60,1');
Route::get('api/v1/services/{slug}/panel', [PanelController::class, 'show'])
    ->where('slug', '[A-Za-z0-9_-]+')->middleware('throttle:60,1');

// Botón «Comprar» de /store. La sesión del panel vive en el host del panel (los dominios
// de tenant redirigen /backend hacia él), así que se revisa la del actual y, si no hay,
// la del panel antes de mandar a los planes.
Route::get('store/comprar', function () {
    $panel = (string) parse_url((string) config('app.url'), PHP_URL_HOST);

    if (\BackendAuth::check()) {
        $to = url(\Backend::uri() . '/aero/services/myservices');
    }
    elseif (request()->getHost() !== $panel) {
        $to = 'https://' . $panel . '/store/comprar';
    }
    else {
        $to = 'https://market.com.bo/#precios';
    }

    return redirect()->away($to)->header('Cache-Control', 'no-store, private');
})->middleware(['web', 'throttle:60,1']);
