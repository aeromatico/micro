<?php namespace Aero\Chat\Http\Controllers;

use Aero\Workspaces\Classes\AgentChat;
use Aero\Workspaces\Classes\MiaDesk;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * El chat con la orquestadora de Aero.Workspaces (acoplamiento blando). Es la misma
 * conversación que se ve en la Oficina del panel: una por tenant, y exige el mismo permiso.
 */
class MiaController extends Controller
{
    use \Aero\Chat\Classes\ValidatesJson;

    /** GET mia?agent=slug&session=id|new — sin agente, la orquestadora. Con pulse=1, solo si ya respondió. */
    public function show(Request $request)
    {
        $data = $this->check($request, ['agent' => 'nullable|string|max:80', 'session' => 'nullable|string|max:20', 'pulse' => 'nullable|boolean']);

        if (!empty($data['pulse'])) {
            return $this->attend($request, fn ($boss, $tenantId) => AgentChat::pulse($tenantId, (string) ($data['agent'] ?? '') ?: $boss->slug, MiaDesk::sessionArg($data['session'] ?? '')));
        }

        return $this->attend($request, fn ($boss, $tenantId, $user) => MiaDesk::open($tenantId, $user, $boss, (string) ($data['agent'] ?? ''), MiaDesk::sessionArg($data['session'] ?? '')));
    }

    /** POST mia (message, agent?, session?) — guarda y encola; la respuesta se consulta con GET. */
    public function send(Request $request)
    {
        $data = $this->check($request, ['message' => 'required|string|max:4000', 'agent' => 'nullable|string|max:80', 'session' => 'nullable|max:20']);

        return $this->attend($request, fn ($boss, $tenantId, $user) => MiaDesk::send($tenantId, $user, $boss, (string) ($data['agent'] ?? ''), $data['message'], MiaDesk::sessionArg($data['session'] ?? '')));
    }

    /** GET mia/market — los perfiles para elegir, contratar o despedir. */
    public function market(Request $request)
    {
        return $this->attend($request, fn ($boss, $tenantId) => MiaDesk::market($tenantId, $boss));
    }

    /** POST mia/hire (agent) */
    public function hire(Request $request)
    {
        $data = $this->check($request, ['agent' => 'required|string|max:80']);

        return $this->attend($request, function ($boss, $tenantId, $user) use ($data) {
            \Aero\Workspaces\Classes\Hiring::hire($tenantId, $data['agent'], $user->id);

            return ['ok' => true];
        });
    }

    /** POST mia/dismiss (agent) — no reembolsa la contratación. */
    public function dismiss(Request $request)
    {
        $data = $this->check($request, ['agent' => 'required|string|max:80']);

        return $this->attend($request, function ($boss, $tenantId) use ($data) {
            \Aero\Workspaces\Classes\Hiring::dismiss($tenantId, $data['agent']);

            return ['ok' => true];
        });
    }

    /** Comprueba que Workspaces exista y que este usuario pueda usar el equipo; los rechazos llegan como 422. */
    protected function attend(Request $request, \Closure $action)
    {
        $user = $request->attributes->get('chat_user');
        $boss = class_exists(MiaDesk::class) ? MiaDesk::boss($user) : null;

        if (!$boss) {
            return response()->json(['error' => 'mia_unavailable', 'message' => 'La orquestadora no está disponible para tu usuario.'], 404);
        }

        try {
            return response()->json(['data' => $action($boss, (int) $request->attributes->get('tenant_id'), $user)]);
        }
        catch (\DomainException $e) {
            return response()->json(['error' => 'mia_rejected', 'message' => $e->getMessage()], 422);
        }
    }
}
