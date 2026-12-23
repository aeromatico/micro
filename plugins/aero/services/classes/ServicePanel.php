<?php namespace Aero\Services\Classes;

use Aero\Docs\Models\Category as DocsCategory;
use Aero\Services\Models\Service;
use Illuminate\Support\Str;

/**
 * Ficha de un servicio para incrustar en el panel de otro sitio (p. ej. el
 * dashboard de boliviahost.com): página comercial embebible, endpoints de su
 * API y enlaces a su documentación. Solo datos que ya son públicos.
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
            'embed_url' => $base . '/plugin/' . $service->slug . '?embed=1',
            'endpoints' => self::endpoints($code),
            'docs'      => array_merge(self::docs($code, $base), self::docs(self::GENERAL_DOCS, $base)),
        ];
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
