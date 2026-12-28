<?php namespace Aero\Workspaces\Classes;

/**
 * Lo que sabe la «Ayuda guiada» del panel (Aero.Help), como herramientas de agente:
 * temas, flujos, documentación, guías, videos y el paso a una persona. Aero.Help es
 * dependencia blanda. Corren en la cola: el negocio y la persona llegan por
 * parámetro, nunca se deducen de la sesión.
 */
class HelpTools
{
    public const NAMES = ['help_search', 'help_read', 'help_report', 'panel_screens', 'panel_form'];
    protected const CHUNK = 9000;

    public static function tools(): array
    {
        if (!class_exists(\Aero\Help\Classes\Search::class)) {
            return [];
        }

        $tool = fn (string $description, array $properties, array $required, string $method) => [
            'description' => $description,
            'category'    => 'help',
            'parameters'  => ['type' => 'object', 'properties' => $properties ?: new \stdClass(), 'required' => $required],
            'handler'     => [static::class, $method],
        ];

        return [
            'help_search' => $tool('Busca en la ayuda oficial de Market (temas, documentación y guías). Sin `query` lista los temas de ayuda.', ['query' => ['type' => 'string']], [], 'search'),
            'help_read'   => $tool('Abre un resultado de help_search: pasos, texto, guía interactiva y video.', ['ref' => ['type' => 'string', 'description' => 'El `ref` del resultado, p. ej. doc:12.']], ['ref'], 'read'),
            'panel_screens' => $tool('Menú real del panel de esta persona: qué pantallas tiene y su ruta. Con `query` filtra por palabra.', ['query' => ['type' => 'string']], [], 'screens'),
            'panel_form'  => $tool('Campos reales de un formulario del panel: nombre exacto, si es obligatorio, qué significa, ejemplo y opciones.', [
                'screen' => ['type' => 'string', 'description' => 'Ruta de la pantalla, p. ej. shop/products.'],
            ], ['screen'], 'form'),
            'help_report' => $tool('Pasa el caso al equipo de Market: `report` (reporte de un problema) o `ticket` (mesa de ayuda). Sin confirm:true solo muestra lo que se enviaría; envía true únicamente tras el «sí» explícito.', [
                'via'     => ['type' => 'string', 'enum' => ['report', 'ticket']],
                'message' => ['type' => 'string', 'description' => 'Qué pasa, con lo que contó la persona.'],
                'confirm' => ['type' => 'boolean'],
            ], ['via', 'message'], 'report'),
        ];
    }

    public static function search(array $args, int $tenantId): array
    {
        $query = trim((string) ($args['query'] ?? ''));

        if ($query === '') {
            return ['topics' => \Aero\Help\Models\Topic::published()->orderBy('sort_order')->limit(40)->get()
                ->map(fn ($t) => ['ref' => 'topic:' . $t->id, 'title' => $t->title, 'summary' => $t->summary])->all()];
        }

        $results = \Aero\Help\Classes\Search::run($query);

        // Igual que en el panel: lo que no se encuentra es el pendiente de documentar.
        try {
            \Aero\Help\Models\SearchLog::create(['tenant_id' => $tenantId, 'query' => mb_substr($query, 0, 255), 'area' => 'oficina', 'results' => count($results), 'created_at' => now()]);
        }
        catch (\Throwable $e) {
            \Log::warning('Aero.Workspaces: no se pudo registrar la búsqueda de ayuda: ' . $e->getMessage());
        }

        return ['results' => array_map(fn ($r) => ['ref' => $r['kind'] . ':' . $r['id'], 'title' => $r['title'], 'summary' => $r['summary'] ? mb_substr(strip_tags((string) $r['summary']), 0, 160) : null], $results)];
    }

    public static function read(array $args, int $tenantId): array
    {
        [$kind, $id] = array_pad(explode(':', (string) ($args['ref'] ?? ''), 2), 2, '');
        $id = (int) $id;

        $out = match ($kind) {
            'topic' => static::topic($id),
            'doc'   => static::doc($id),
            'guide' => \Aero\Help\Classes\Cards::guide($id),
            default => null,
        };

        return $out ?: ['error' => 'Ese contenido ya no está disponible.'];
    }

    public static function screens(array $args, int $tenantId, array $context = []): array
    {
        $menu = PanelMap::text($tenantId, $context['user_id'] ?? null);

        if ($menu === '') {
            return ['error' => 'El menú de esta persona todavía no se conoce. Guíate por la documentación.'];
        }

        $words = \Aero\Help\Classes\Search::tokens((string) ($args['query'] ?? ''));
        $lines = explode("\n", $menu);
        $found = $words ? array_values(array_filter($lines, fn ($l) => \Str::contains(\Str::lower(\Str::ascii($l)), $words))) : $lines;

        return ['menu' => implode("\n", $found ?: $lines), 'note' => 'Para enlazar una pantalla escribe [Nombre](panel:ruta), p. ej. [Nuevo producto](panel:shop/products/create). Lo que no está aquí no lo tiene activado.'];
    }

    public static function form(array $args, int $tenantId, array $context = []): array
    {
        [$plugin, $controller] = array_pad(explode('/', trim(preg_replace('~^(panel:)?/?(aero/)?~', '', strtolower((string) ($args['screen'] ?? ''))), '/')), 2, '');
        $class = PanelMap::controller(preg_replace('/[^a-z0-9]/', '', $plugin), preg_replace('/[^a-z0-9]/', '', $controller));
        $user = \Backend\Models\User::find($context['user_id'] ?? null);

        if (!$class) {
            return ['error' => 'Esa pantalla no existe. Busca la ruta con panel_screens.'];
        }

        if (!$user || !static::moduleOn($tenantId, $class) || !\Aero\Help\Classes\Forms::canOpen($class, $user)) {
            return ['error' => 'Esta persona no tiene acceso a esa pantalla (por su rol, su plan o porque el módulo está apagado).'];
        }

        return \Aero\Help\Classes\Forms::describe($class, $user) ?? ['error' => 'Esa pantalla no tiene un formulario. Usa help_search.'];
    }

    protected static function moduleOn(int $tenantId, string $class): bool
    {
        if (!class_exists(\Aero\Sites\Models\Tenant::class)) {
            return true;
        }

        [$author, $plugin] = explode('\\', $class);

        return (bool) \Aero\Sites\Models\Tenant::find($tenantId)?->pluginEnabled("{$author}.{$plugin}");
    }

    protected static function doc(int $id): ?array
    {
        if (!($card = \Aero\Help\Classes\Cards::doc($id))) {
            return null;
        }

        $text = trim(html_entity_decode(strip_tags((string) \Aero\Docs\Models\Article::platform()->published()->find($id)?->content)));

        return $card + ['text' => mb_substr($text, 0, static::CHUNK)];
    }

    protected static function topic(int $id): ?array
    {
        if (!($topic = \Aero\Help\Models\Topic::published()->find($id))) {
            return null;
        }

        $flow = $topic->flow_id ? \Aero\Help\Models\Flow::published()->find($topic->flow_id) : null;

        return array_filter([
            'title'   => $topic->title,
            'summary' => $topic->summary,
            // El flujo entero: el agente lo sigue conversando, paso a paso.
            'flow'    => $flow ? ['intro' => $flow->intro, 'steps' => $flow->steps] : null,
            'article' => $topic->article_id ? static::doc((int) $topic->article_id) : null,
            'guide'   => $topic->guide_id ? \Aero\Help\Classes\Cards::guide((int) $topic->guide_id) : null,
            'video'   => \Aero\Help\Classes\Cards::video($topic->plugin),
        ]);
    }

    public static function report(array $args, int $tenantId, array $context = []): array
    {
        $via = (string) ($args['via'] ?? '');
        $message = trim((string) ($args['message'] ?? ''));

        if (!in_array($via, array_column(\Aero\Help\Classes\Escalation::available(), 'via'), true)) {
            return ['error' => 'Ese canal no está disponible.'];
        }
        if (mb_strlen($message) < 10) {
            return ['error' => 'Falta describir el problema.'];
        }
        if (($args['confirm'] ?? false) !== true) {
            return ['sent' => false, 'via' => $via, 'message' => $message, 'note' => 'Muéstraselo y espera su «sí» antes de llamar con confirm:true.'];
        }

        $user = \Backend\Models\User::find($context['user_id'] ?? null);
        if (!$user) {
            return ['error' => 'No se pudo identificar quién lo pide.'];
        }

        $subject = mb_substr('Ayuda: ' . preg_replace('/\s+/', ' ', $message), 0, 120);
        $body = $message . "\n\n— Enviado desde el chat con Mia —";

        try {
            if ($via === 'report') {
                $post = \Aero\Community\Classes\Reporter::create(['type' => 'help', 'message' => $body, 'area' => 'Oficina'], $user, $tenantId);

                return ['sent' => true, 'label' => 'Reporte #' . $post->id, 'url' => \Backend::url('aero/community/posts/update/' . $post->id)];
            }

            $ticket = \Aero\Community\Classes\TicketBridge::create([
                'subject'       => $subject,
                'description'   => $body,
                'department_id' => \Aero\Community\Classes\TicketBridge::departments()[0]['id'] ?? null,
                'area'          => 'Oficina',
            ], $user, $tenantId);

            return ['sent' => true, 'label' => 'Ticket #' . ltrim((string) ($ticket->number ?? $ticket->id), '#'), 'url' => \Backend::url('aero/crm/support/view/' . $ticket->id)];
        }
        catch (\October\Rain\Exception\ApplicationException|\ApplicationException $e) {
            return ['error' => $e->getMessage()];
        }
    }
}
