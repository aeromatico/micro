<?php namespace Aero\Workspaces\Classes;

use Aero\Workspaces\Jobs\RunAgentTurnJob;
use Aero\Workspaces\Models\ChatSession;
use Aero\Workspaces\Models\Message;
use Aero\Workspaces\Models\Settings;
use Aero\Workspaces\Models\Staff;

/**
 * La conversación del tenant con un agente real. Enviar un mensaje es rápido
 * (guarda y encola); la respuesta llega cuando el job termina, y la pantalla la
 * consulta con `history`.
 */
class AgentChat
{
    public const MAX_MESSAGE = 4000;

    /** `$session`: id de una conversación, 'new' para abrir otra, null para seguir en la última. */
    public const NEW_SESSION = 'new';

    /**
     * `$screen`: la pantalla del panel donde está la persona (MiaDesk::screen), si se sabe.
     *
     * @throws \DomainException
     */
    public static function send(int $tenantId, ?int $userId, string $slug, string $text, bool $dispatch = true, int|string|null $session = null, ?array $screen = null): array
    {
        $staff = static::liveAgent($tenantId, $slug);
        $text = trim($text);

        if ($text === '') {
            throw new \DomainException('Escribe tu mensaje.');
        }

        if (mb_strlen($text) > static::MAX_MESSAGE) {
            throw new \DomainException('El mensaje es demasiado largo (máximo ' . static::MAX_MESSAGE . ' caracteres).');
        }

        static::expireStale($tenantId, $staff->id);
        Billing::assertCanAffordTurn($tenantId, $staff);

        if (Message::thread($tenantId, $staff->id)->whereIn('status', ['pending', 'running'])->exists()) {
            throw new \DomainException("{$staff->name} todavía está trabajando en tu mensaje anterior.");
        }

        $key = "workspaces.agent.{$tenantId}." . now()->format('YmdH');
        \Cache::add($key, 0, 3700);

        if (\Cache::increment($key) > Settings::agentTurnsPerHour()) {
            throw new \DomainException('Llegaste al límite de mensajes por hora con los agentes. Inténtalo más tarde.');
        }

        $chat = static::session($tenantId, $staff->id, $session) ?: ChatSession::start($tenantId, $staff->id, $userId, $text);
        $chat->touch();

        Message::create(['tenant_id' => $tenantId, 'staff_id' => $staff->id, 'session_id' => $chat->id, 'user_id' => $userId, 'role' => 'user', 'content' => $text, 'status' => 'done', 'meta' => $screen ? ['screen' => $screen] : null]);
        $reply = Message::create(['tenant_id' => $tenantId, 'staff_id' => $staff->id, 'session_id' => $chat->id, 'role' => 'assistant', 'status' => 'pending']);

        if ($dispatch) {
            RunAgentTurnJob::dispatch($reply->id);
        }

        return static::history($tenantId, $slug, session: $chat->id);
    }

    /** Mensajes recientes (más viejos primero) y si hay una respuesta en camino. */
    public static function history(int $tenantId, string $slug, int $limit = 40, int|string|null $session = null): array
    {
        $staff = static::liveAgent($tenantId, $slug);
        static::expireStale($tenantId, $staff->id);

        $chat = static::session($tenantId, $staff->id, $session);
        $rows = $session === static::NEW_SESSION ? collect()
            : Message::thread($tenantId, $staff->id)->where('session_id', $chat?->id)->orderByDesc('id')->limit(max(1, min(100, $limit)))->get()->reverse()->values();

        $cards = static::suggested($tenantId, $rows);
        $running = $rows->first(fn ($m) => in_array($m->status, ['pending', 'running'], true));

        return [
            'agent'    => ['slug' => $staff->slug, 'name' => $staff->name],
            'balance'  => static::balance($tenantId),
            'session'  => $chat?->id,
            'sessions' => ChatSession::thread($tenantId, $staff->id)->orderByDesc('updated_at')->orderByDesc('id')->limit(30)->get()
                ->map(fn (ChatSession $s) => ['id' => (int) $s->id, 'title' => (string) $s->title ?: 'Conversación', 'at' => $s->updated_at?->toIso8601String()])->all(),
            'plan'     => $chat?->plan ?: null,
            'pending'  => (bool) $running,
            'step'     => (string) ($running?->meta['step'] ?? ''),
            // Agentes que están trabajando por encargo de este (p. ej. Link mientras Katy le delega).
            'working'  => array_values(array_unique(array_filter((array) ($running?->meta['working'] ?? [])))),
            'messages' => $rows->map(fn (Message $m) => [
                'id'        => (int) $m->id,
                'role'      => $m->role,
                'status'    => $m->status === 'running' ? 'pending' : $m->status,
                'content'   => static::local($tenantId, (string) $m->content),
                'error'     => $m->error,
                'charges'   => static::charges($staff, $m),
                'workflows' => array_map(fn ($w) => ['url' => isset($w['url']) ? static::local($tenantId, (string) $w['url']) : null] + $w, (array) ($m->meta['workflows'] ?? [])),
                'tools'     => array_values(array_unique(array_column((array) ($m->meta['tools'] ?? []), 'name'))),
                'options'   => array_values((array) ($m->meta['options'] ?? [])),
                'agents'    => array_values(array_filter(array_map(
                    fn ($a) => isset($cards[$a['slug']]) ? $cards[$a['slug']] + ['reason' => $a['reason']] : null,
                    (array) ($m->meta['agents'] ?? [])
                ))),
            ])->all(),
        ];
    }

    /** La conversación pedida (null con 'new' o si no hay ninguna). Nunca la de otro tenant o agente. */
    protected static function session(int $tenantId, int $staffId, int|string|null $session): ?ChatSession
    {
        if ($session === static::NEW_SESSION) {
            return null;
        }

        if ($session === null) {
            return ChatSession::latestFor($tenantId, $staffId);
        }

        $chat = ChatSession::thread($tenantId, $staffId)->find((int) $session);

        if (!$chat) {
            throw new \DomainException('Esa conversación no existe.');
        }

        return $chat;
    }

    /** Créditos que consumió una respuesta: la del propio agente más la de quienes trabajaron por su encargo. */
    protected static function charges(Staff $staff, Message $m): array
    {
        $charges = (array) ($m->meta['charges'] ?? []);

        if ($m->charged_points > 0) {
            array_unshift($charges, ['agent' => $staff->name, 'points' => (int) $m->charged_points, 'type' => Billing::creditType($staff)]);
        }

        return array_map(fn ($c) => [
            'agent'  => (string) ($c['agent'] ?? ''),
            'points' => (int) ($c['points'] ?? 0),
            'label'  => Workspace::creditTypes()[$c['type'] ?? '']['label'] ?? 'créditos',
            'color'  => Workspace::creditTypes()[$c['type'] ?? '']['color'] ?? '',
        ], $charges);
    }

    /** Saldo del tipo de crédito por defecto; null con el cobro apagado. */
    protected static function balance(int $tenantId): ?array
    {
        if (!Billing::active()) {
            return null;
        }

        try {
            $code = Settings::creditTypeCode();
            $type = Workspace::creditTypes()[$code] ?? [];

            return ['points' => Billing::ledger()->balance($tenantId, $code), 'label' => $type['label'] ?? 'créditos', 'color' => $type['color'] ?? ''];
        }
        catch (\Throwable) {
            return null;
        }
    }

    /** Solo cómo va la respuesta en camino: es lo que la pantalla pregunta cada segundo mientras espera. */
    public static function pulse(int $tenantId, string $slug, int|string|null $session = null): array
    {
        $staffId = (int) Staff::active()->where('slug', $slug)->value('id');
        $rows = Message::thread($tenantId, $staffId)->whereIn('status', ['pending', 'running']);

        if (is_int($session)) {
            $rows->where('session_id', $session);
        }

        $running = $rows->orderByDesc('id')->first();
        $working = array_values(array_filter((array) ($running?->meta['working'] ?? [])));

        return [
            // Uno vencido cuenta como terminado: la consulta completa lo marca como error.
            'pending' => $running && $running->created_at->gte(now()->subMinutes(AgentRunner::STALE_MINUTES)),
            'step'    => (string) ($running?->meta['step'] ?? ''),
            'text'    => $running ? (string) \Cache::get(AgentRunner::liveKey((int) $running->id), '') : '',
            'working' => $working ? Staff::whereIn('slug', $working)->pluck('name')->all() : [],
        ];
    }

    /** Fichas (al día: precio, si ya está contratado…) de los agentes que se sugirieron en estos mensajes. */
    protected static function suggested(int $tenantId, $rows): array
    {
        $slugs = $rows->flatMap(fn ($m) => array_column((array) ($m->meta['agents'] ?? []), 'slug'))->unique();

        return $slugs->isEmpty() ? [] : collect(Workspace::market($tenantId))->whereIn('slug', $slugs)
            ->mapWithKeys(fn ($a) => [$a['slug'] => MiaDesk::card($tenantId, $a)])->all();
    }

    /** Los enlaces al backend siempre apuntan al panel del propio tenant (master.…), aun en mensajes viejos. */
    public static function local(int $tenantId, string $text): string
    {
        try {
            return class_exists(\Aero\Sites\Models\Tenant::class) ? \Aero\Sites\Models\Tenant::localizeBackendUrls($tenantId, $text) : $text;
        }
        catch (\Throwable) {
            return $text;
        }
    }

    /** El agente debe estar en el equipo del tenant (el orquestador siempre) y tener herramientas reales. */
    protected static function liveAgent(int $tenantId, string $slug): Staff
    {
        $staff = Staff::active()->with('skills')->where('slug', $slug)->first();

        if (!$staff || (!$staff->is_orchestrator && !in_array((int) $staff->id, Workspace::hiredIds($tenantId), true))) {
            throw new \DomainException('Ese agente no está en tu equipo. Contrátalo primero en el Mercado.');
        }

        if (!AgentRunner::isLive($staff)) {
            throw new \DomainException("{$staff->name} todavía no puede trabajar de verdad: sus encargos son una simulación.");
        }

        return $staff;
    }

    /** Un job caído no debe dejar la conversación «pendiente» para siempre. */
    protected static function expireStale(int $tenantId, int $staffId): void
    {
        Message::thread($tenantId, $staffId)->whereIn('status', ['pending', 'running'])
            ->where('created_at', '<', now()->subMinutes(AgentRunner::STALE_MINUTES))
            ->update(['status' => 'error', 'error' => 'La respuesta tardó demasiado. Vuelve a intentarlo.', 'meta' => null]);
    }
}
