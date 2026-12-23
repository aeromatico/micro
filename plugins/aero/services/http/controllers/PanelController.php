<?php namespace Aero\Services\Http\Controllers;

use Aero\Services\Classes\LucideIcon;
use Aero\Services\Classes\ServicePanel;
use Aero\Services\Models\Service;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;

/**
 * Fichas públicas para paneles de otros sitios:
 * GET /api/v1/services/panels — qué servicios mostrar (interruptor «Mostrar en paneles de socios»).
 * GET /api/v1/services/{slug}/panel — la ficha de uno.
 */
class PanelController extends Controller
{
    public const LIST_KEY = 'aero.services.panels';

    public function index()
    {
        $list = Cache::remember(self::LIST_KEY, 600, fn () => Service::active()->where('in_partner_panel', true)
            ->orderBy('partner_order')->orderBy('name')->get()
            ->map(fn (Service $s) => [
                'slug'     => $s->slug,
                'name'     => $s->name,
                'icon_svg' => LucideIcon::svg(LucideIcon::exists($s->icon) ? $s->icon : 'puzzle', 'lucide'),
            ])->all());

        return response()->json(['data' => $list])->header('Cache-Control', 'public, max-age=300');
    }

    public function show(string $slug)
    {
        $service = Service::active()->where('slug', $slug)->first();

        abort_unless($service, 404);

        $data = Cache::remember('aero.services.panel.' . $service->id, 600,
            fn () => ServicePanel::data($service, MenuController::publicBase()));

        return response()->json(['data' => $data])->header('Cache-Control', 'public, max-age=300');
    }
}
