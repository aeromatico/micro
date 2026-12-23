<?php namespace Aero\Services\Classes;

use Aero\Docs\Models\Category as DocsCategory;
use Aero\Services\Models\Service;
use Illuminate\Support\Str;

/**
 * Ficha de un servicio para mostrarla en el panel de otro sitio (p. ej. el
 * dashboard de boliviahost.com) con su propio diseño: contenido comercial,
 * endpoints de su API y enlaces a su documentación. Solo datos que ya son públicos.
 */
class ServicePanel
{
    /** Categoría de docs con lo común a toda la API (autenticación, webhooks). */
    protected const GENERAL_DOCS = 'api';

    public static function data(Service $service, string $base): array
    {
        $base = rtrim($base, '/');
        $code = self::pluginCode($service);

        return [
            'name'      => $service->name,
            'slug'      => $service->slug,
            'summary'   => $service->summary,
            'icon'      => $service->icon ?: null,
            'url'       => $base . '/plugin/' . $service->slug,
            'videos'    => self::videos($service, $base),
            'plans'     => collect((array) $service->plans)->map(fn ($p) => [
                'name'  => $p['name'] ?? '',
                'lines' => array_column($service->planPriceLines($p), 'text'),
            ])->values()->all(),
            'subscriptions' => self::subscriptions($service, $base),
            'requirements' => collect((array) $service->requirements)->pluck('text')->filter()->values()->all(),
            'content'   => OfferSections::parse((string) $service->code),
            'guides'    => collect($service->published_guides)->map(fn ($g) => [
                'title' => $g->title,
                'url'   => $base . '/guias/' . $g->slug,
                // &f=1: la copia anterior en caché no permitía incrustar en paneles de socios.
                'embed' => $base . '/guias/' . $g->slug . '/embed?v=' . substr((string) $g->html_hash, 0, 12) . '&f=1',
            ])->values()->all(),
            'endpoints' => self::endpoints($code),
            // Referencia pública con probador, abierta en el área de este plugin.
            'reference_url' => self::endpoints($code) ? $base . '/api?area=' . $code : null,
            // La documentación general de la API solo acompaña a los plugins que tienen endpoints.
            'docs'      => array_merge(self::docs($code, $base), self::endpoints($code) ? self::docs(self::GENERAL_DOCS, $base) : []),
            // Sin oferta redactada (rubros, etc.) el panel muestra la lista de funciones y la descripción.
            'features'    => collect((array) $service->features)->pluck('text')->filter()->values()->all(),
            'description' => trim(preg_replace('~[*_`#>]+|\[([^\]]*)\]\([^)]*\)~', '$1', (string) $service->description)),
            'demo_url'    => $base . '/demo',
            'contact'     => [
                'whatsapp' => (string) config('aero.services.advice_whatsapp', '59157755871'),
                'title'    => 'Market tiene soporte y equipo de desarrollo propios',
                'text'     => 'Tus consultas, la puesta en marcha y las integraciones que necesites las atiende directamente el equipo que construye Market.',
            ],
        ];
    }

    /**
     * Suscripciones a la venta que incluyen el plugin del servicio, con su precio
     * y todas las características del plan.
     */
    protected static function subscriptions(Service $service, string $base): array
    {
        $link = collect((array) $service->plugin_links)->firstWhere('relation', 'built_with');

        if (!$link || !class_exists(\Aero\Sites\Models\Plan::class)) {
            return [];
        }

        return \Aero\Sites\Models\Plan::where('is_active', true)->where('price', '>', 0)->orderBy('sort_order')->get()
            ->filter(fn ($p) => in_array($link['plugin'], self::decoded($p->plugins), true))
            ->map(fn ($p) => [
                'name'     => $p->name,
                'price'    => (float) $p->price,
                'annual'   => (float) $p->price_annual,
                'featured' => (bool) $p->is_featured,
                'url'      => $base . '/comprar/' . $p->code,
                'features' => collect(self::decoded($p->features))->pluck('text')->filter()->values()->all(),
            ])->values()->all();
    }

    protected static function decoded($value): array
    {
        return is_array($value) ? $value : (array) json_decode((string) $value, true);
    }

    /** Videos propios y de YouTube, con URL absoluta. */
    protected static function videos(Service $service, string $base): array
    {
        $abs = fn (?string $path) => $path && str_starts_with($path, '/') ? $base . $path : $path;
        $source = fn (?array $s) => !$s ? null
            : (isset($s['youtube']) ? ['youtube' => $s['youtube']] : ['src' => $abs($s['src'])]);

        return array_map(fn (array $v) => [
            'title'    => $v['title'],
            'h'        => $source($v['h']),
            'v'        => $source($v['v']),
            'poster_h' => $abs($v['poster_h']),
            'poster_v' => $abs($v['poster_v']),
        ], $service->video_items);
    }

    /** «Aero.Pay» (relación built_with) → «pay»: llave del grupo de API y de la categoría de docs. */
    protected static function pluginCode(Service $service): ?string
    {
        $link = collect((array) $service->plugin_links)->firstWhere('relation', 'built_with');

        return $link ? strtolower(Str::after($link['plugin'] ?? '', '.')) : null;
    }

    protected static function endpoints(?string $code): array
    {
        if (!$code || !class_exists(\Aero\Api\Classes\EndpointRegistry::class)) {
            return [];
        }

        $endpoints = \Aero\Api\Classes\EndpointRegistry::groups()[$code]['endpoints'] ?? [];

        return array_map(fn (array $e) => [
            'method'  => $e['method'],
            'path'    => $e['path'],
            'summary' => $e['summary'] ?? '',
        ], array_values($endpoints));
    }

    /** La categoría raíz y sus hijas, solo con artículos publicados de la plataforma. */
    protected static function docs(?string $slug, string $base): array
    {
        if (!$slug || !class_exists(DocsCategory::class)) {
            return [];
        }

        $root = DocsCategory::active()->whereNull('tenant_id')->where('slug', $slug)->first();

        if (!$root) {
            return [];
        }

        $categories = DocsCategory::active()->where('parent_id', $root->id)->orderBy('nest_left')->get()->prepend($root);
        $groups = [];

        foreach ($categories as $category) {
            $articles = $category->articles()->platform()->published()->orderBy('sort_order')->orderBy('title')->get();

            if ($articles->isEmpty()) {
                continue;
            }

            $groups[] = [
                'name'     => $category->id === $root->id ? $root->name : $root->name . ' · ' . $category->name,
                'url'      => $base . '/docs/categoria/' . $category->slug,
                'articles' => $articles->map(fn ($a) => [
                    'title' => $a->title,
                    'url'   => $base . '/docs/' . $a->slug,
                ])->all(),
            ];
        }

        return $groups;
    }
}
