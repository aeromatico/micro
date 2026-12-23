<?php namespace Aero\Viral\Components;

use Aero\Viral\Classes\VideoStudio;
use Aero\Viral\Models\Character;
use Aero\Viral\Models\CharacterVideo;
use ApplicationException;
use BackendAuth;
use Cms\Classes\ComponentBase;
use Markdown;

/**
 * Página /personajes de viral.: catálogo público de los personajes IA activos.
 * Generar videos y probar voces cuesta dinero real: solo el administrador de la
 * plataforma (sesión del panel abierta en este mismo dominio).
 */
class ViralCharacters extends ComponentBase
{
    public function componentDetails(): array
    {
        return ['name' => 'Viral · personajes IA', 'description' => 'Catálogo de los personajes IA activos.'];
    }

    public function onRun(): void
    {
        $characters = self::catalog();
        $canGenerate = (bool) self::admin();
        $voices = $canGenerate ? VideoStudio::voices() : [];

        if ($canGenerate) {
            $models = Character::active()->get()->keyBy('id');
            $videos = CharacterVideo::whereIn('character_id', $models->keys())->latest('id')->limit(100)->get()->groupBy('character_id');

            foreach ($characters as &$c) {
                $name = mb_strtolower($c['name']);
                // Primero las voces que llevan el nombre del personaje.
                $c['voices'] = collect($voices)->sortByDesc(fn ($v) => preg_match('/\b' . preg_quote($name, '/') . '\b/u', mb_strtolower($v['name'])))->values()->all();
                $c['linked'] = (bool) $models[$c['id']]->heygen_avatar_id;
                $c['motion'] = $models[$c['id']]->heygen_avatar_type === 'photo_avatar';
                $c['videos'] = ($videos[$c['id']] ?? collect())->take(5)->map(fn ($v) => VideoStudio::present($v))->all();
            }
            unset($c);
        }

        $this->page['characters'] = $characters;
        $this->page['canGenerate'] = $canGenerate;
        $this->page['hasHeygen'] = $canGenerate && VideoStudio::heygen() !== null;
        $this->page['maxScript'] = VideoStudio::MAX_SCRIPT;
        $this->page['csrf'] = $canGenerate ? csrf_token() : null;
    }

    public function onVoiceSample(): array
    {
        $this->requireAdmin();
        $this->throttle('sample', 20);

        try {
            return ['audio' => VideoStudio::sample($this->character(), trim((string) post('voice')) ?: null, (string) post('script'))];
        } catch (ApplicationException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            throw new ApplicationException($e->getMessage());
        }
    }

    public function onGenerate(): array
    {
        $admin = $this->requireAdmin();
        $this->throttle('generate', 10);

        return ['video' => VideoStudio::present(VideoStudio::request($this->character(), $admin->id, post()))];
    }

    public function onVideoStatus(): array
    {
        $this->requireAdmin();

        return ['video' => VideoStudio::present(CharacterVideo::findOrFail((int) post('video_id')))];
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

    protected static function admin()
    {
        $user = BackendAuth::getUser();

        return $user && $user->hasAccess('aero.viral.superadmin') ? $user : null;
    }

    protected function requireAdmin()
    {
        return self::admin() ?? throw new ApplicationException('La generación solo está disponible para el equipo de viral.');
    }

    protected function character(): Character
    {
        return Character::active()->findOrFail((int) post('character_id'));
    }

    protected function throttle(string $key, int $perTenMinutes): void
    {
        $key = "viral.{$key}:" . self::admin()->id;
        if (\RateLimiter::tooManyAttempts($key, $perTenMinutes)) {
            throw new ApplicationException('Demasiados intentos seguidos. Espera unos minutos.');
        }
        \RateLimiter::hit($key, 600);
    }

    /** Ruta sin dominio: el sitio público no debe enlazar al host del panel. */
    protected static function local(?string $url): ?string
    {
        return $url ? (parse_url($url, PHP_URL_PATH) ?: $url) : null;
    }
}
