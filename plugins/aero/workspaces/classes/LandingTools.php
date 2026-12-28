<?php namespace Aero\Workspaces\Classes;

/**
 * Herramientas para que un agente siga trabajando la portada propia del sitio
 * (aero/sites releases). Nunca toca la versión publicada: edita una copia en
 * borrador que la persona ve en vista previa y decide publicar.
 */
class LandingTools
{
    public const CATEGORY = 'web_builder';
    public const NAMES = ['site_landing_status', 'site_landing_search', 'site_landing_read', 'site_landing_update', 'site_landing_publish', 'site_landing_generate'];
    protected const TEXT = ['html', 'htm', 'css', 'js', 'svg', 'json', 'txt'];
    protected const CHUNK = 11000;
    protected const DRAFT = 'Edición del agente';

    /** Las pruebas simulan aquí la visita: fn (string $url): int (código HTTP). */
    public static ?\Closure $visitor = null;

    public static function tools(): array
    {
        if (!class_exists(\Aero\Sites\Models\Release::class)) {
            return [];
        }

        $tool = fn (string $description, array $properties, array $required, string $method) => [
            'description' => $description,
            'category'    => static::CATEGORY,
            'parameters'  => ['type' => 'object', 'properties' => $properties ?: new \stdClass(), 'required' => $required],
            'handler'     => [static::class, $method],
        ];
        $version = ['version_id' => ['type' => 'integer', 'description' => 'Versión (ver site_landing_status). Sin ella: tu borrador o la publicada.']];
        $file = ['file' => ['type' => 'string', 'description' => 'Archivo del sitio, p. ej. index.html o estilos.css.']];

        return [
            'site_landing_status' => $tool('PRIMERO, siempre. Versiones de la portada del cliente, cuál está publicada y qué archivos tiene la versión sobre la que se trabaja.', $version, [], 'status'),
            'site_landing_search' => $tool('Busca un texto en los archivos de la portada y muestra dónde está, con su contexto.', $version + ['text' => ['type' => 'string']], ['text'], 'search'),
            'site_landing_read'   => $tool('Lee un tramo de un archivo de la portada.', $version + $file + ['offset' => ['type' => 'integer', 'description' => 'Carácter desde el que leer (0 al inicio).']], ['file'], 'read'),
            'site_landing_update' => $tool('Cambia un tramo EXACTO y único de un archivo. Se aplica a un borrador (la publicada no se toca) y devuelve la vista previa.', $version + $file + [
                'find'    => ['type' => 'string', 'description' => 'Texto actual, tal cual está en el archivo, lo bastante largo para ser único.'],
                'replace' => ['type' => 'string', 'description' => 'Texto nuevo.'],
            ], ['file', 'find', 'replace'], 'update'),
            'site_landing_publish' => $tool('Publica una versión como portada. Sin confirm:true solo muestra qué pasaría; envía true únicamente tras el «sí» explícito.', [
                'version_id' => ['type' => 'integer'], 'confirm' => ['type' => 'boolean'],
                'keep_notes' => ['type' => 'boolean', 'description' => 'true solo si la persona, avisada, quiere publicar con las notas internas.'],
            ], ['version_id'], 'publish'),
            'site_landing_generate' => $tool('Crea una portada NUEVA con IA (tarda minutos, en segundo plano; queda como borrador). Sin confirm:true solo devuelve costo y disponibilidad de cada modo; envía true únicamente tras el «sí» explícito a ese modo y costo.', [
                'about'   => ['type' => 'string', 'description' => 'Qué hace el negocio y qué lo distingue (20 a 1500 caracteres), con lo que dijo la persona.'],
                'facts'   => ['type' => 'string', 'description' => 'Precios, horario, dirección y contacto reales. Sin él se usan los datos de contacto del sitio.'],
                'style'   => ['type' => 'string', 'description' => 'Estilo que le gusta (opcional).'],
                'goal'    => ['type' => 'string', 'enum' => array_keys(\Aero\Sites\Classes\Releases\LandingArea::GOALS), 'description' => 'Qué debe hacer el visitante.'],
                'mode'    => ['type' => 'string', 'enum' => array_keys(\Aero\Sites\Classes\Releases\LandingArea::MODES)],
                'confirm' => ['type' => 'boolean'],
            ], ['about', 'goal', 'mode'], 'generate'),
        ];
    }

    public static function generate(array $args, int $tenantId, array $context = []): array
    {
        $area = \Aero\Sites\Classes\Releases\LandingArea::class;
        $tenant = class_exists($area) ? \Aero\Sites\Models\Tenant::find($tenantId) : null;
        if (!$tenant) {
            return ['error' => 'No se pudo determinar el cliente.'];
        }

        $brief = [];
        foreach (['about' => 1500, 'facts' => 2500, 'style' => 300] as $key => $max) {
            $brief[$key] = trim((string) ($args[$key] ?? ''));
            if (mb_strlen($brief[$key]) > $max) {
                return ['error' => "`{$key}` admite hasta {$max} caracteres."];
            }
        }
        if (mb_strlen($brief['about']) < 20) {
            return ['error' => 'Falta contar qué hace el negocio (al menos una o dos frases).'];
        }
        $goal = (string) ($args['goal'] ?? '');
        $mode = (string) ($args['mode'] ?? '');
        if (!isset($area::GOALS[$goal], $area::MODES[$mode])) {
            return ['error' => 'Objetivo o modo no válido.'];
        }
        if (!Runs::available($area::MODES[$mode]['model'])) {
            $others = array_keys(array_filter($area::MODES, fn ($m) => Runs::available($m['model'])));

            return ['error' => $others ? 'Ese modo no está disponible ahora. Disponible: ' . implode(', ', $others) . '.' : 'La creación con IA no está disponible en este momento.'];
        }

        $free = $area::MODES[$mode]['free'] ? Runs::freeLeft($tenantId, $area::KEY) : 0;
        if (($args['confirm'] ?? false) !== true) {
            return [
                'started' => false,
                'mode'    => $area::MODES[$mode]['label'],
                'cost'    => $free > 0 ? "crear la portada es gratis (le quedan {$free} creaciones gratis); tu respuesta se cobra aparte, con tu tarifa de siempre: no digas que todo salió gratis" : ($area::cost($mode) ?? 'se cobra en créditos'),
                'note'    => 'Di el modo y el costo, y espera el «sí» antes de llamar con confirm:true. Las fotos y el logo solo se pueden subir desde el panel (Mi sitio → Diseño de portada).',
            ];
        }

        try {
            Runs::enqueue($tenantId, $area::KEY, [
                'name'   => $tenant->name,
                'facts'  => $brief['facts'] !== '' ? $brief['facts'] : $area::facts($tenantId),
                'goal'   => $goal,
                'mode'   => $mode,
                'photos' => null,
            ] + $brief, $context['user_id'] ?? null);
        }
        catch (\October\Rain\Exception\ApplicationException $e) {
            return ['error' => $e->getMessage()];
        }

        return ['started' => true, 'note' => ($mode === 'turbo' ? 'Tarda unos 5 minutos.' : 'Tarda unos 20 minutos.')
            . ' No esperes: avisa que puede preguntarte luego y que aparecerá en Mi sitio → Diseño de portada.'];
    }

    /** Estado del último pedido de portada con IA del cliente. */
    protected static function lastRun(int $tenantId): ?array
    {
        if (!class_exists(\Aero\Sites\Classes\Releases\LandingArea::class) || !\Schema::hasTable('aero_workspaces_runs')) {
            return null;
        }

        $run = \Aero\Workspaces\Models\Run::where('tenant_id', $tenantId)->where('area', \Aero\Sites\Classes\Releases\LandingArea::KEY)->orderByDesc('id')->first();

        return $run ? array_filter([
            'status'     => $run->status,
            'error'      => $run->error,
            'version_id' => $run->result['release_id'] ?? null,
        ]) : null;
    }

    protected static function release(array $args, int $tenantId): ?\Aero\Sites\Models\Release
    {
        $query = fn () => \Aero\Sites\Models\Release::with('tenant')->where('tenant_id', $tenantId);

        if (!empty($args['version_id'])) {
            return $query()->find((int) $args['version_id']);
        }

        $published = $query()->where('status', 'published')->first();
        $draft = $query()->where('status', 'draft')->where('label', self::DRAFT)->orderByDesc('id')->first();

        return $draft && (!$published || $draft->updated_at >= $published->published_at) ? $draft : ($published ?? $query()->orderByDesc('id')->first());
    }

    protected static function draftOf($release): ?\Aero\Sites\Models\Release
    {
        return \Aero\Sites\Models\Release::with('tenant')->where('tenant_id', $release->tenant_id)->where('status', 'draft')
            ->where('label', self::DRAFT)->orderByDesc('id')->get()
            ->first(fn ($draft) => (int) ($draft->report['copied_from'] ?? 0) === (int) $release->id);
    }

    /** Ruta en disco de un archivo de texto de la versión, sin salir de su carpeta. */
    protected static function path($release, string $file): ?string
    {
        if (!\Aero\Sites\Classes\Releases\ReleaseStore::accepts($file) || !in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), self::TEXT, true)) {
            return null;
        }

        $path = $release->file($file);

        return is_file($path) ? $path : null;
    }

    protected static function files($release): array
    {
        $files = [];
        foreach (\File::allFiles($release->directory()) as $file) {
            $files[] = substr(str_replace('\\', '/', $file->getRelativePathname()), 0, -strlen(\Aero\Sites\Models\Release::SUFFIX));
        }
        sort($files);

        return $files;
    }

    public static function status(array $args, int $tenantId): array
    {
        $release = static::release($args, $tenantId);
        if (!$release) {
            return array_filter(['versions' => [], 'last_generation' => static::lastRun($tenantId)]) + ['versions' => [], 'note' => 'El sitio aún no tiene portada propia. Puedes crearla con site_landing_generate.'];
        }

        $published = \Aero\Sites\Models\Release::with('tenant')->where('tenant_id', $tenantId)->where('status', 'published')->first();
        $url = $published ? 'https://' . $published->tenant->primary_domain . '/' : null;

        return array_filter(['last_generation' => static::lastRun($tenantId), 'live' => $url ? ['url' => $url] + static::visit($url) : null]) + [
            'versions' => \Aero\Sites\Models\Release::where('tenant_id', $tenantId)->orderByDesc('id')->limit(10)->get()
                ->map(fn ($r) => ['version_id' => $r->id, 'published' => $r->status === 'published', 'label' => $r->label])->all(),
            'working_on' => ['version_id' => $release->id, 'files' => static::files($release), 'preview' => $release->previewUrl()],
        ];
    }

    public static function search(array $args, int $tenantId): array
    {
        $release = static::release($args, $tenantId);
        $needle = (string) ($args['text'] ?? '');
        if (!$release || mb_strlen($needle) < 2) {
            return ['error' => 'Falta una versión o el texto a buscar.'];
        }

        $matches = [];
        foreach (static::files($release) as $file) {
            if (!($path = static::path($release, $file))) {
                continue;
            }
            $content = file_get_contents($path);
            $offset = 0;
            while (count($matches) < 12 && ($position = mb_stripos($content, $needle, $offset)) !== false) {
                $matches[] = ['file' => $file, 'offset' => $position, 'context' => mb_substr($content, max(0, $position - 150), mb_strlen($needle) + 300)];
                $offset = $position + mb_strlen($needle);
            }
        }

        return ['version_id' => $release->id, 'matches' => $matches];
    }

    public static function read(array $args, int $tenantId): array
    {
        $release = static::release($args, $tenantId);
        $path = $release ? static::path($release, (string) ($args['file'] ?? '')) : null;
        if (!$path) {
            return ['error' => 'Ese archivo de texto no existe en la versión.'];
        }

        $content = file_get_contents($path);
        $offset = max(0, (int) ($args['offset'] ?? 0));

        return ['version_id' => $release->id, 'content' => mb_substr($content, $offset, self::CHUNK), 'offset' => $offset, 'total' => mb_strlen($content)];
    }

    public static function update(array $args, int $tenantId): array
    {
        $release = static::release($args, $tenantId);
        // Si ya hay un borrador salido de esa versión, los cambios se acumulan ahí.
        $release = $release ? (static::draftOf($release) ?? $release) : null;
        $file = (string) ($args['file'] ?? '');
        $find = (string) ($args['find'] ?? '');
        $replace = (string) ($args['replace'] ?? '');
        $path = $release ? static::path($release, $file) : null;

        if (!$path) {
            return ['error' => 'Ese archivo de texto no existe en la versión.'];
        }
        $count = $find === '' ? 0 : substr_count(file_get_contents($path), $find);
        if ($count !== 1) {
            return ['error' => $count ? "Ese texto aparece {$count} veces: incluye más contexto." : 'Ese texto no está en el archivo: búscalo primero.'];
        }

        // Se trabaja siempre sobre el borrador del agente; si no lo es, se copia.
        $created = false;
        if ($release->status === 'published' || $release->label !== self::DRAFT) {
            $release = \Aero\Sites\Classes\Releases\ReleaseStore::copy($release, self::DRAFT);
            $path = static::path($release, $file);
            $created = true;
        }

        $before = file_get_contents($path);
        file_put_contents($path, str_replace($find, $replace, $before));

        $report = \Aero\Sites\Classes\Releases\ReleaseValidator::inspect($release->directory(), $release->source, \Aero\Sites\Models\Release::SUFFIX);
        if ($report['errors']) {
            file_put_contents($path, $before);
            if ($created) {
                $release->delete();
            }
            return ['error' => 'No se aplicó: ' . implode(' ', $report['errors'])];
        }

        // Clave nueva: el navegador y el CDN guardan los archivos como inmutables.
        $release->update(['report' => $report + (array) $release->report, 'key' => \Str::random(32)]);

        return ['saved' => true, 'version_id' => $release->id, 'preview' => $release->previewUrl()] + static::visit($release->previewUrl())
            + ['note' => 'Es un borrador: el sitio real no cambió.'];
    }

    public static function publish(array $args, int $tenantId): array
    {
        $release = static::release($args, $tenantId);
        if (!$release || empty($args['version_id'])) {
            return ['error' => 'Esa versión no existe.'];
        }
        if ($release->source === 'upload' && $release->tenant->handle === 'master') {
            return ['error' => 'En este sitio no se publican diseños subidos.'];
        }
        $index = $release->file('index.html');
        $notes = is_file($index) ? \Aero\Sites\Classes\Releases\ReleaseValidator::ownerNotes((string) file_get_contents($index)) : [];
        if ($notes && empty($args['keep_notes'])) {
            return ['published' => false, 'version_id' => $release->id, 'owner_notes' => $notes,
                'error' => 'No se publicó: los visitantes leerían notas pensadas para el dueño. Quítalas o reescríbelas para el visitante con site_landing_update (es parte del encargo, no hace falta preguntar), enseña la vista previa y publica esa versión.'];
        }
        if (empty($args['confirm'])) {
            return ['published' => false, 'warning' => 'La versión #' . $release->id . ' pasaría a ser la portada real.', 'preview' => $release->previewUrl()];
        }

        $release->publish();

        $url = 'https://' . $release->tenant->primary_domain . '/';

        return ['published' => true, 'url' => $url] + static::visit($url);
    }

    /** Abre la página como un visitante: «publicado» no basta para decir que se ve. */
    protected static function visit(string $url): array
    {
        try {
            $code = static::$visitor ? (int) (static::$visitor)($url) : \Http::connectTimeout(4)->timeout(10)->get($url)->status();
        }
        catch (\Throwable) {
            $code = 0;
        }

        return $code === 200 ? ['opens' => true] : [
            'opens'   => false,
            'warning' => 'Al abrir ' . $url . ' ' . ($code ? "responde {$code}" : 'no hubo respuesta') . ': NO digas que ya se ve. Dile a la persona qué pasó y que es un fallo de la plataforma, no de su navegador.',
        ];
    }
}
