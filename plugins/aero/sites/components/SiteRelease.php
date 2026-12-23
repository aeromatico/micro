<?php namespace Aero\Sites\Components;

use Aero\Sites\Classes\Releases\ReleaseRenderer;
use Aero\Sites\Models\Release;
use Aero\Sites\Models\Tenant;
use Cms\Classes\ComponentBase;

/**
 * Portada propia (versión publicada, o una en vista previa con ?vista=&k=).
 * Si `html` queda vacío, el tema sigue con la portada del editor.
 */
class SiteRelease extends ComponentBase
{
    public ?string $html = null;

    public function componentDetails(): array
    {
        return [
            'name'        => 'Sites Portada propia',
            'description' => 'Muestra la versión publicada de la portada (generada o subida).',
        ];
    }

    public function onRun(): void
    {
        $tenant = Tenant::resolveFromDomain(request()->getHost());
        if (!$tenant) {
            return;
        }

        $release = null;
        if ($preview = (int) request()->query('vista')) {
            $candidate = Release::where('tenant_id', $tenant->id)->find($preview);
            if ($candidate && hash_equals($candidate->key, (string) request()->query('k'))) {
                $release = $candidate;
                header('X-Robots-Tag: noindex, nofollow');
                header('Cache-Control: no-store, private');
            }
        }
        $release ??= Release::publishedFor($tenant->id);

        if ($release) {
            $this->html = ReleaseRenderer::html($release, $tenant) ?: null;
        }
    }
}
