<?php namespace Aero\Workspaces\Classes;

/**
 * Herramientas para que un agente siga trabajando la portada propia del sitio
 * (aero/sites releases). Nunca toca la versión publicada: edita una copia en
 * borrador que la persona ve en vista previa y decide publicar.
 */
class LandingTools
{
    public const CATEGORY = 'web_builder';
    public const NAMES = ['site_landing_status', 'site_landing_search', 'site_landing_read', 'site_landing_update', 'site_landing_publish'];
    protected const TEXT = ['html', 'htm', 'css', 'js', 'svg', 'json', 'txt'];
    protected const CHUNK = 11000;
    protected const DRAFT = 'Edición del agente';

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
            ], ['version_id'], 'publish'),
        ];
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
            return ['versions' => [], 'note' => 'El sitio aún no tiene portada propia. Se crea en el panel: Mi sitio → Diseño de portada.'];
        }

        return [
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

        return ['saved' => true, 'version_id' => $release->id, 'preview' => $release->previewUrl(), 'note' => 'Es un borrador: el sitio real no cambió.'];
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
        if (empty($args['confirm'])) {
            return ['published' => false, 'warning' => 'La versión #' . $release->id . ' pasaría a ser la portada real.', 'preview' => $release->previewUrl()];
        }

        $release->publish();

        return ['published' => true, 'url' => 'https://' . $release->tenant->primary_domain . '/'];
    }
}
