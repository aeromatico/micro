<?php namespace Aero\Workspaces\Classes;

use Aero\Workspaces\Models\ChatSession;
use Aero\Workspaces\Models\Message;
use Aero\Workspaces\Models\Staff;

/**
 * El chat con Mia y su equipo, igual en todas partes: el globo del panel (Aero.Help) y
 * la app de mensajes (Aero.Chat) piden lo mismo aquí, sobre las mismas conversaciones,
 * el mismo saldo y los mismos cobros. Quien llama ya resolvió el tenant y la persona.
 */
class MiaDesk
{
    public const MAX_STARTERS = 4;

    /** La orquestadora, si esta persona puede usar el equipo de agentes. */
    public static function boss($user): ?Staff
    {
        return $user && $user->hasAnyAccess(['aero.workspaces.use', 'aero.workspaces.superadmin']) ? Staff::orchestrator() : null;
    }

    /** `$session` tal como llega de la pantalla: 'new', un número o vacío (la última). */
    public static function sessionArg($value): int|string|null
    {
        $value = (string) $value;

        return $value === AgentChat::NEW_SESSION ? AgentChat::NEW_SESSION : (ctype_digit($value) ? (int) $value : null);
    }

    /** @throws \DomainException */
    public static function open(int $tenantId, $user, Staff $boss, string $slug = '', int|string|null $session = null, ?array $screen = null): array
    {
        return static::dress($tenantId, $user, $boss, AgentChat::history($tenantId, $slug ?: $boss->slug, session: $session), $screen);
    }

    /** @throws \DomainException */
    public static function send(int $tenantId, $user, Staff $boss, string $slug, string $text, int|string|null $session = null, ?array $screen = null): array
    {
        return static::dress($tenantId, $user, $boss, AgentChat::send($tenantId, (int) $user->id, $slug ?: $boss->slug, $text, true, $session, $screen), $screen);
    }

    /** Los perfiles para elegir, contratar o despedir (nunca el prompt ni el modelo). */
    public static function market(int $tenantId, Staff $boss): array
    {
        $boss->load(['skills', 'rate', 'taskRateRows']);

        return [
            'agents'   => array_map(
                fn ($a) => static::card($tenantId, $a) + ['skills' => array_map(fn ($s) => ['name' => $s['name'], 'description' => $s['description']], $a['skills'])],
                array_merge([Workspace::agent($boss, true)], Workspace::market($tenantId))
            ),
            // Con el cobro apagado las tarifas no se cobran: no se anuncian precios.
            'charging' => Billing::active(),
            'avatars'  => static::avatars(),
        ];
    }

    /** Ficha corta de un agente, con el enlace a su perfil en el Mercado. */
    public static function card(int $tenantId, array $a): array
    {
        return [
            'slug' => $a['slug'], 'name' => $a['name'], 'role' => $a['role'], 'bio' => $a['bio'], 'avatar' => $a['avatar'],
            'orchestrator' => $a['orchestrator'], 'hired' => $a['hired'], 'live' => $a['live'], 'training' => $a['status'] === 'training',
            'plan_ok' => $a['plan_ok'], 'plans' => implode(' o ', array_column($a['plans'], 'name')),
            'hire_fee' => $a['hire_fee'], 'chat_fee' => $a['chat_fee'], 'credit' => $a['fee']['credit_label'], 'color' => $a['fee']['credit_color'],
            'url' => $a['orchestrator'] ? null : AgentChat::local($tenantId, \Backend::url('aero/workspaces/market') . '#' . $a['slug']),
        ];
    }

    /** Pantalla del panel donde está la persona, a partir de la dirección que manda el navegador. */
    public static function screen(string $url): ?array
    {
        if ($url === '' || !class_exists(\Aero\Help\Classes\ScreenContext::class)) {
            return null;
        }

        $at = \Aero\Help\Classes\ScreenContext::parse($url);

        if ($at['plugin'] === '' || !preg_match('/^[a-z0-9]+$/', $at['plugin']) || !PanelMap::controller($at['plugin'], $at['controller'])) {
            return null;
        }

        return [
            'path'   => $at['plugin'] . '/' . $at['controller'],
            'action' => preg_match('/^[a-z]+$/', $at['action']) ? $at['action'] : 'index',
        ];
    }

    /**
     * Por dónde empezar: lo de esta pantalla, lo que quedó a medias y lo que a este negocio
     * le falta de verdad (solo módulos que tiene encendidos). Sin IA: sale al instante.
     *
     * @return array<int, array{label: string, session?: int}>
     */
    public static function starters(int $tenantId, $user, Staff $agent, ?array $screen = null): array
    {
        $out = [];

        if ($screen && ($name = PanelMap::label($tenantId, (int) $user->id, $screen['path']))) {
            $out[] = in_array($screen['action'], ['create', 'update'], true)
                ? ['label' => 'Ayúdame a llenar este formulario']
                : ['label' => "¿Qué puedo hacer en {$name}?"];
        }

        if (!$agent->is_orchestrator) {
            return array_merge($out, [['label' => '¿En qué me puedes ayudar?'], ['label' => 'Proponme 3 ideas para mi negocio']]);
        }

        if ($open = static::openPlan($tenantId, $agent)) {
            $out[] = ['label' => 'Seguir con: ' . mb_substr($open->plan['title'], 0, 50), 'session' => (int) $open->id];
        }

        return array_slice(array_merge($out, static::gaps($tenantId), [['label' => '¿Qué puede hacer mi equipo por mí?']]), 0, static::MAX_STARTERS);
    }

    /** Se movió a otra pantalla en plena conversación: una opción más, sobre donde está ahora. */
    protected static function here(int $tenantId, $user, array $data, ?array $screen): ?string
    {
        if (!$screen || !$data['messages'] || !$data['session']) {
            return null;
        }

        $asked = Message::where('tenant_id', $tenantId)->where('session_id', $data['session'])->where('role', 'user')->orderByDesc('id')->first();

        if (($asked?->meta['screen']['path'] ?? null) === $screen['path'] || !($name = PanelMap::label($tenantId, (int) $user->id, $screen['path']))) {
            return null;
        }

        return in_array($screen['action'], ['create', 'update'], true) ? 'Ayúdame con este formulario' : "¿Qué hago aquí, en {$name}?";
    }

    /** La última conversación con un plan sin terminar. */
    protected static function openPlan(int $tenantId, Staff $boss): ?ChatSession
    {
        return ChatSession::thread($tenantId, $boss->id)->whereNotNull('plan')->where('updated_at', '>', now()->subDays(30))->orderByDesc('updated_at')->limit(5)->get()
            ->first(fn ($s) => !empty($s->plan['title']) && collect($s->plan['steps'] ?? [])->contains(fn ($p) => $p['status'] !== 'done'));
    }

    /** Lo que al negocio le falta, en el orden en que conviene hacerlo. */
    protected static function gaps(int $tenantId): array
    {
        $tenant = class_exists(\Aero\Sites\Models\Tenant::class) ? \Aero\Sites\Models\Tenant::find($tenantId) : null;

        if (!$tenant) {
            return [];
        }

        $on = fn (string $plugin) => \System\Classes\PluginManager::instance()->hasPlugin($plugin) && $tenant->pluginEnabled($plugin);
        $has = function (string $table, array $where = []) use ($tenantId) {
            try {
                return \DB::table($table)->where('tenant_id', $tenantId)->where($where)->exists();
            }
            catch (\Throwable) {
                return true; // sin poder comprobarlo no se sugiere
            }
        };
        $whatsapp = $on('Aero.Hello') && $has('aero_hello_accounts', ['status' => 'connected']);

        $ideas = [
            'Crear la portada de mi sitio con IA'       => $on('Aero.Sites') && !$has('aero_sites_releases'),
            'Conectar mi WhatsApp'                      => $on('Aero.Hello') && !$whatsapp,
            'Cargar mis primeros productos'             => $on('Aero.Shop') && !$has('aero_shop_products'),
            'Cobrar con QR: conectar mi banco'          => $on('Aero.Pay') && !$has('aero_pay_bank_accounts'),
            'Dar la bienvenida automática en WhatsApp'  => $whatsapp && $on('Aero.Workflows') && !$has('aero_workflows_workflows'),
            'Crear un chatbot que responda por mí'      => $whatsapp && $on('Aero.Chatbots') && !$has('aero_chatbots_bots'),
            'Conseguir más clientes para mi negocio'    => true,
        ];

        return array_map(fn ($label) => ['label' => $label], array_keys(array_filter($ideas)));
    }

    /** Lo que las dos pantallas necesitan alrededor de la conversación. */
    protected static function dress(int $tenantId, $user, Staff $boss, array $data, ?array $screen): array
    {
        // Orquestadora + contratados, con su avatar (índice en la hoja de avatares).
        $data['agents'] = array_map(fn ($a) => [
            'slug' => $a['slug'], 'name' => $a['name'], 'role' => $a['role'], 'avatar' => $a['avatar'],
            'orchestrator' => $a['orchestrator'], 'live' => $a['live'],
        ], Workspace::team($tenantId));
        $data['agent'] = collect($data['agents'])->firstWhere('slug', $data['agent']['slug']) ?: $data['agent'];

        // La fila fija de la lista siempre es la de la orquestadora, se esté hablando con quien sea.
        $last = Message::thread($tenantId, $boss->id)->orderByDesc('id')->first();
        $data['orchestrator'] = [
            'slug'    => $boss->slug,
            'name'    => $boss->name,
            'preview' => $last ? ($last->role === 'user' ? 'Tú: ' : '') . mb_substr((string) ($last->content ?: $last->error), 0, 120) : '',
        ];
        $data['avatars'] = static::avatars();

        // Los agentes que trabajan por encargo llegan como slug: se muestran por su nombre.
        $data['working'] = $data['working'] ? Staff::whereIn('slug', $data['working'])->pluck('name')->all() : [];

        $agent = $data['agent']['slug'] === $boss->slug ? $boss : Staff::where('slug', $data['agent']['slug'])->first();
        $data['starters'] = $data['messages'] || !$agent ? [] : static::starters($tenantId, $user, $agent, $screen);
        $data['charging'] = Billing::active();
        $data['me'] = trim((string) $user->first_name);
        $data['here'] = static::here($tenantId, $user, $data, $screen);

        return $data;
    }

    protected static function avatars(): string
    {
        return \Url::asset('plugins/aero/workspaces/assets/img/avatars.png');
    }
}
