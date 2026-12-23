<?php namespace Aero\Services\Http\Controllers;

use Aero\Services\Classes\ServicePanel;
use Aero\Services\Models\Service;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;

/** GET /api/v1/services/{slug}/panel — ficha pública de un servicio para paneles de otros sitios. */
class PanelController extends Controller
{
    public function show(string $slug)
    {
        $service = Service::active()->where('slug', $slug)->first();

        abort_unless($service, 404);

        $data = Cache::remember('aero.services.panel.' . $service->id, 600,
            fn () => ServicePanel::data($service, MenuController::publicBase()));

        return response()->json(['data' => $data])->header('Cache-Control', 'public, max-age=300');
    }
}
