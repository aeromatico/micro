<?php namespace Aero\Chat\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * El chat con la orquestadora de Aero.Workspaces (acoplamiento blando). Es la misma
 * conversación que se ve en la Oficina del panel: una por tenant, y exige el mismo permiso.
 */
class MiaController extends Controller
{
    use \Aero\Chat\Classes\ValidatesJson;

    /** GET mia */
    public function show(Request $request)
    {
        return $this->withOrchestrator($request, fn ($tenantId, $staff) => \Aero\Workspaces\Classes\AgentChat::history($tenantId, $staff->slug));
    }

    /** POST mia (message) — guarda y encola; la respuesta se consulta con GET. */
    public function send(Request $request)
    {
        $data = $this->check($request, ['message' => 'required|string|max:4000']);

        return $this->withOrchestrator($request, fn ($tenantId, $staff) => \Aero\Workspaces\Classes\AgentChat::send(
            $tenantId, $request->attributes->get('chat_user')->id, $staff->slug, $data['message']
        ));
    }

    protected function withOrchestrator(Request $request, \Closure $callback)
    {
        $staff = class_exists(\Aero\Workspaces\Classes\AgentChat::class) ? \Aero\Workspaces\Models\Staff::orchestrator() : null;

        if (!$staff || !$request->attributes->get('chat_user')->hasAnyAccess(['aero.workspaces.use', 'aero.workspaces.superadmin'])) {
            return response()->json(['error' => 'mia_unavailable', 'message' => 'La orquestadora no está disponible para tu usuario.'], 404);
        }

        try {
            $data = $callback((int) $request->attributes->get('tenant_id'), $staff);
        }
        catch (\DomainException $e) {
            return response()->json(['error' => 'mia_rejected', 'message' => $e->getMessage()], 422);
        }

        // Los agentes que trabajan por encargo llegan como slug: se muestran por su nombre.
        $data['working'] = $data['working'] ? \Aero\Workspaces\Models\Staff::whereIn('slug', $data['working'])->pluck('name')->all() : [];

        return response()->json(['data' => $data]);
    }
}
