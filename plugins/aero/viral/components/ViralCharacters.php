<?php namespace Aero\Viral\Components;

use Aero\Viral\Models\Character;
use Cms\Classes\ComponentBase;
use Markdown;

/** Página /personajes de viral.: catálogo público de los personajes IA activos. */
class ViralCharacters extends ComponentBase
{
    public function componentDetails(): array
    {
        return ['name' => 'Viral · personajes IA', 'description' => 'Catálogo de los personajes IA activos.'];
    }

    public function onRun(): void
    {
        $this->page['characters'] = self::catalog();
    }

    public static function catalog(): array
    {
        return Character::active()->with(['photo', 'outfit_collage', 'demo_video'])->inRandomOrder()->get()
            ->map(fn (Character $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'description' => Markdown::parseSafe((string) $c->description),
                'photo' => self::local($c->photo?->getThumb(640, 800, ['mode' => 'crop'])),
                'collage' => self::local($c->outfit_collage?->getThumb(1600, 1600, ['mode' => 'fit', 'extension' => 'jpg', 'quality' => 85])),
                'outfits' => (int) $c->outfit_count,
                'video' => self::local($c->demo_video?->getPath()),
            ])->all();
    }

    /** Ruta sin dominio: el sitio público no debe enlazar al host del panel. */
    protected static function local(?string $url): ?string
    {
        return $url ? (parse_url($url, PHP_URL_PATH) ?: $url) : null;
    }
}
