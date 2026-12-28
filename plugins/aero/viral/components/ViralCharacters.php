<?php namespace Aero\Viral\Components;

use Aero\Viral\Classes\VideoStudio;
use Aero\Viral\Models\Character;
use Aero\Viral\Models\CharacterVideo;
use ApplicationException;
use BackendAuth;
use Cms\Classes\ComponentBase;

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
            $videos = CharacterVideo::whereIn('character_id', array_column($characters, 'id'))->latest('id')->limit(100)->get()->groupBy('character_id');

            foreach ($characters as &$c) {
                $name = mb_strtolower($c['name']);
                // Primero las voces que llevan el nombre del personaje.
                $c['voices'] = collect($voices)->sortByDesc(fn ($v) => preg_match('/\b' . preg_quote($name, '/') . '\b/u', mb_strtolower($v['name'])))->values()->all();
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
            return ['audio' => VideoStudio::sample($this->character(), trim((string) post('voice')) ?: null, (string) post('script'), trim((string) post('look_id')) ?: null)];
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

        $input = post();
        $input['background_image'] = request()->file('background_image');
        return ['video' => VideoStudio::present(VideoStudio::request($this->character(), $admin->id, $input))];
    }

    public function onVideoStatus(): array
    {
        $this->requireAdmin();

        return ['video' => VideoStudio::present(CharacterVideo::findOrFail((int) post('video_id')))];
    }

    /** Todo sale de HeyGen salvo el video demo. Sin looks listos el personaje no se muestra. */
    public static function catalog(): array
    {
        $looks = VideoStudio::looks();

        return Character::active()->whereNotNull('heygen_group_id')->with(['demo_video', 'photo'])->inRandomOrder()->get()
            ->map(function (Character $c) use ($looks) {
                $avatar = VideoStudio::avatar($c->heygen_group_id);
                $own = array_map(static fn ($look) => [
                    'id' => $look['id'],
                    'name' => $look['name'] ?? 'Look',
                    'image' => self::remoteImage($look['preview_image_url'] ?? null),
                    'motion' => ($look['avatar_type'] ?? '') === 'photo_avatar',
                ], VideoStudio::characterLooks($c, $looks));

                return !$avatar || !$own ? null : [
                    'id' => $c->id,
                    'name' => $c->name ?: ($avatar['name'] ?? ''),
                    'description' => (string) $c->description,
                    'photo' => self::local($c->photo?->getThumb(640, 800, ['mode' => 'crop'])) ?: (self::remoteImage($avatar['preview_image_url'] ?? null) ?: $own[0]['image']),
                    'looks' => $own,
                    'video' => self::local($c->demo_video?->getPath()),
                ];
            })->filter()->values()->all();
    }

    protected static function remoteImage(?string $url): ?string
    {
        return $url && parse_url($url, PHP_URL_SCHEME) === 'https' ? $url : null;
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
