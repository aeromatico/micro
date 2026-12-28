<?php namespace Aero\Viral\Components;

use Aero\Viral\Classes\Video\VideoBilling;
use Aero\Viral\Classes\Video\VideoFactory;
use Aero\Viral\Classes\Video\VideoPresets;
use Aero\Viral\Classes\VideoStudio;
use Aero\Viral\Models\AiVideo;
use Aero\Viral\Models\VideoPreset;
use ApplicationException;
use Auth;
use BackendAuth;
use Cms\Classes\ComponentBase;

/**
 * Página /videos-ia: el formulario es público; la cuenta (usuario del sitio) se pide al generar.
 * Las cuentas pagan cada video con créditos. El administrador del panel no paga y es el único que ve completas las plantillas
 * (guion, marca y capturas pueden ser de un cliente) y puede guardar nuevas.
 */
class ViralVideos extends ComponentBase
{
    public function componentDetails(): array
    {
        return ['name' => 'Viral · videos IA', 'description' => 'Crear videos con voz, subtítulos y animación.'];
    }

    public function onRun(): void
    {
        $admin = (bool) self::admin();
        $user = Auth::user();

        $this->page['isAdmin'] = $admin;
        $this->page['account'] = $admin ? 'Administrador' : $user?->email;
        $this->page['price'] = VideoBilling::price();
        $this->page['left'] = !$admin && $user && VideoBilling::price() ? intdiv(VideoBilling::balance((int) $user->id), VideoBilling::price()['coins']) : null;
        $this->page['presets'] = VideoPreset::orderBy('id')->get()->map(function ($p) use ($admin) {
            $keys = $admin ? ['brand', 'voice_id', 'voice_name', 'music', 'instructions', 'script', 'example'] : ['voice_id', 'voice_name', 'music', 'instructions', 'example'];
            $data = array_intersect_key((array) $p->config, array_flip($keys));
            if (!$admin) {
                $data['brand'] = ['accent' => $p->config['brand']['accent'] ?? '#6ee7b7'];
                $data['instructions'] = str_replace($p->config['brand']['name'] ?? "\0", 'tu marca', $data['instructions'] ?? '');
            }
            $parts = explode(' · ', $p->name);

            return ['id' => $p->id, 'name' => $admin ? $p->name : \Str::ucfirst(end($parts)), 'data' => $data,
                'images' => $admin ? count((array) ($p->config['images'] ?? [])) : 0];
        })->all();
        $this->page['voices'] = self::voices($admin);
        $this->page['music'] = VideoFactory::music();
        $this->page['videos'] = $this->mine()?->latest('id')->limit(20)->get()->map(fn ($v) => VideoFactory::present($v))->all() ?? [];
        $this->page['maxScript'] = VideoFactory::MAX_SCRIPT;
    }

    public function onCreate(): array
    {
        $admin = self::admin();
        $user = $admin ? null : Auth::user();
        if (!$admin && !$user) {
            return ['needsAccount' => true];
        }
        if ($user && !VideoBilling::canPay((int) $user->id)) {
            return ['needsCredits' => VideoBilling::price() ? 'Te falta saldo para este video.' : 'Las recargas todavía no están disponibles.'];
        }

        $voice = (string) post('voice');
        if (!$admin && !in_array($voice, array_column(self::voices(false), 'id'), true) && !VideoPreset::all()->contains(fn ($p) => ($p->config['voice_id'] ?? null) === $voice)) {
            throw new ApplicationException('Elige una voz de la lista.');
        }
        $files = [
            'resources' => (array) request()->file('resources'),
            'logo'      => request()->file('logo'),
            'audio'     => request()->file('audio'),
        ];

        return ['video' => VideoFactory::present(VideoFactory::request(
            (int) ($admin ?: $user)->id, post(), $files, (bool) $admin
        ))];
    }

    public function onStatus(): array
    {
        return ['video' => VideoFactory::present($this->video())];
    }

    public function onSavePreset(): array
    {
        self::admin() ?? throw new ApplicationException('Solo el administrador puede guardar plantillas.');
        $preset = VideoPresets::fromVideo($this->video(), (string) post('name'));

        return ['preset' => ['id' => $preset->id, 'name' => $preset->name]];
    }

    /** Videos que puede ver quien está navegando: el admin todos, cada cuenta los suyos. */
    protected function mine()
    {
        if (self::admin()) {
            return AiVideo::query();
        }
        $user = Auth::user();

        return $user ? AiVideo::where('requester_type', 'user')->where('requested_by', $user->id) : null;
    }

    protected function video(): AiVideo
    {
        return $this->mine()?->where('id', (int) post('video_id'))->first() ?? throw new ApplicationException('Ese video no existe.');
    }

    /** El público no ve las voces clonadas. */
    protected static function voices(bool $admin): array
    {
        return array_values(array_filter(VideoStudio::voices(), static fn ($v) => $admin || ($v['category'] ?? null) !== 'cloned'));
    }

    protected static function admin()
    {
        $user = BackendAuth::getUser();

        return $user && $user->hasAccess('aero.viral.superadmin') ? $user : null;
    }
}
