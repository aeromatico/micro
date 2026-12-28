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

    /** GET mia?agent=slug&session=id|new — sin agente, la orquestadora. */
    public function show(Request $request)
    {
        $data = $this->check($request, ['agent' => 'nullable|string|max:80', 'session' => 'nullable|string|max:20']);

        return $this->withAgent($request, $data, fn ($tenantId, $slug, $session) => \Aero\Workspaces\Classes\AgentChat::history($tenantId, $slug, session: $session));
    }

    /** POST mia (message, agent?, session?) — guarda y encola; la respuesta se consulta con GET. */
    public function send(Request $request)
    {
        $data = $this->check($request, ['message' => 'required|string|max:4000', 'agent' => 'nullable|string|max:80', 'session' => 'nullable|max:20']);

        return $this->withAgent($request, $data, fn ($tenantId, $slug, $session) => \Aero\Workspaces\Classes\AgentChat::send(
            $tenantId, $request->attributes->get('chat_user')->id, $slug, $data['message'], true, $session
        ));
    }

    /** GET mia/market — los perfiles para elegir, contratar o despedir (nunca el prompt ni el modelo). */
    public function market(Request $request)
    {
        if (!$boss = $this->boss($request)) {
            return $this->unavailable();
        }

        $tenantId = (int) $request->attributes->get('tenant_id');
        $boss->load(['skills', 'rate', 'taskRateRows']);
        $agents = array_merge([\Aero\Workspaces\Classes\Workspace::agent($boss, true)], \Aero\Workspaces\Classes\Workspace::market($tenantId));

        return response()->json(['data' => [
            'agents' => array_map(fn ($a) => [
                'slug' => $a['slug'], 'name' => $a['name'], 'role' => $a['role'], 'bio' => $a['bio'], 'avatar' => $a['avatar'],
                'orchestrator' => $a['orchestrator'], 'hired' => $a['hired'], 'live' => $a['live'], 'training' => $a['status'] === 'training',
                'plan_ok' => $a['plan_ok'], 'plans' => implode(' o ', array_column($a['plans'], 'name')),
                'hire_fee' => $a['hire_fee'], 'chat_fee' => $a['chat_fee'], 'credit' => $a['fee']['credit_label'], 'color' => $a['fee']['credit_color'],
                'skills' => array_map(fn ($s) => ['name' => $s['name'], 'description' => $s['description']], $a['skills']),
            ], $agents),
            // Con el cobro apagado las tarifas no se cobran: no se anuncian precios.
            'charging' => \Aero\Workspaces\Classes\Billing::active(),
            'avatars'  => \Url::asset('plugins/aero/workspaces/assets/img/avatars.png'),
        ]]);
    }

    /** POST mia/hire (agent) */
    public function hire(Request $request)
    {
        return $this->staffing($request, fn ($tenantId, $slug) => \Aero\Workspaces\Classes\Hiring::hire($tenantId, $slug, $request->attributes->get('chat_user')->id));
    }

    /** POST mia/dismiss (agent) — no reembolsa la contratación. */
    public function dismiss(Request $request)
    {
        return $this->staffing($request, fn ($tenantId, $slug) => \Aero\Workspaces\Classes\Hiring::dismiss($tenantId, $slug));
    }

    protected function staffing(Request $request, \Closure $action)
    {
        $data = $this->check($request, ['agent' => 'required|string|max:80']);

        if (!$this->boss($request)) {
            return $this->unavailable();
        }

        try {
            $action((int) $request->attributes->get('tenant_id'), $data['agent']);
        }
        catch (\DomainException $e) {
            return response()->json(['error' => 'mia_rejected', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => ['ok' => true]]);
    }

    /** La orquestadora, si Workspaces existe y este usuario puede usar la Oficina. */
    protected function boss(Request $request)
    {
        if (!class_exists(\Aero\Workspaces\Classes\AgentChat::class)
            || !$request->attributes->get('chat_user')->hasAnyAccess(['aero.workspaces.use', 'aero.workspaces.superadmin'])) {
            return null;
        }

        return \Aero\Workspaces\Models\Staff::orchestrator();
    }

    protected function unavailable()
    {
        return response()->json(['error' => 'mia_unavailable', 'message' => 'La orquestadora no está disponible para tu usuario.'], 404);
    }

    protected function withAgent(Request $request, array $input, \Closure $callback)
    {
        if (!$boss = $this->boss($request)) {
            return $this->unavailable();
        }

        $tenantId = (int) $request->attributes->get('tenant_id');
        $session = (string) ($input['session'] ?? '');
        $session = $session === 'new' ? 'new' : (ctype_digit($session) ? (int) $session : null);

        try {
            $data = $callback($tenantId, (string) ($input['agent'] ?? '') ?: $boss->slug, $session);
        }
        catch (\DomainException $e) {
            return response()->json(['error' => 'mia_rejected', 'message' => $e->getMessage()], 422);
        }

        // Orquestadora + contratados, con su avatar (índice en la hoja de avatares).
        $data['agents'] = array_map(fn ($a) => [
            'slug' => $a['slug'], 'name' => $a['name'], 'role' => $a['role'], 'avatar' => $a['avatar'],
            'orchestrator' => $a['orchestrator'], 'live' => $a['live'],
        ], \Aero\Workspaces\Classes\Workspace::team($tenantId));
        $data['agent'] = collect($data['agents'])->firstWhere('slug', $data['agent']['slug']) ?: $data['agent'];

        // La fila fija de la lista siempre es la de la orquestadora, se esté hablando con quien sea.
        $last = \Aero\Workspaces\Models\Message::thread($tenantId, $boss->id)->orderByDesc('id')->first();
        $data['orchestrator'] = [
            'slug'    => $boss->slug,
            'name'    => $boss->name,
            'preview' => $last ? ($last->role === 'user' ? 'Tú: ' : '') . mb_substr((string) ($last->content ?: $last->error), 0, 120) : '',
        ];

        $data['avatars'] = \Url::asset('plugins/aero/workspaces/assets/img/avatars.png');

        // Los agentes que trabajan por encargo llegan como slug: se muestran por su nombre.
        $data['working'] = $data['working'] ? \Aero\Workspaces\Models\Staff::whereIn('slug', $data['working'])->pluck('name')->all() : [];

        return response()->json(['data' => $data]);
    }
}
