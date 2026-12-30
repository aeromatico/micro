<?php namespace Aero\Viral\Components;

use Aero\Viral\Classes\Video\Storyboard;
use Aero\Viral\Classes\Video\VideoBilling;
use Aero\Viral\Classes\Video\VideoFactory;
use Aero\Viral\Classes\Video\VideoPresets;
use Aero\Viral\Classes\VideoStudio;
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
            $keys = $admin ? ['look', 'brand', 'voice_id', 'voice_name', 'voice2_id', 'voice2_name', 'music', 'sfx', 'layout', 'instructions', 'script', 'example'] : ['look', 'voice_id', 'voice_name', 'voice2_id', 'voice2_name', 'music', 'sfx', 'layout', 'instructions', 'example'];
            $data = array_intersect_key((array) $p->config, array_flip($keys));
            if (!$admin) {
                $data['brand'] = ['accent' => $p->config['brand']['accent'] ?? '#6ee7b7'];
                $data['instructions'] = str_replace($p->config['brand']['name'] ?? "\0", 'tu marca', $data['instructions'] ?? '');
            }
            $parts = explode(' · ', $p->name);

            return ['id' => $p->id, 'name' => $admin ? $p->name : \Str::ucfirst(end($parts)), 'data' => $data,
                'images' => $admin ? count((array) ($p->config['images'] ?? [])) : 0];
        })->all();
        // Cada estilo con carpeta propia trae su guía.
        $this->page['guides'] = VideoPreset::orderBy('id')->get()->map(fn ($p) => $p->config['look'] ?? null)
            ->filter(fn ($look) => in_array($look, Storyboard::LOOKS, true))->unique()
            ->map(fn ($look) => file_get_contents(plugins_path("aero/viral/styles/{$look}/GUIDE.md")))->values()->all();
        $this->page['voices'] = self::voices($admin);
        $this->page['music'] = VideoFactory::music();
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
        $voice2 = (string) post('voice2');
        if (!$admin && $voice2 !== '' && !in_array($voice2, array_column(self::voices(false), 'id'), true)
            && !VideoPreset::all()->contains(fn ($p) => ($p->config['voice2_id'] ?? null) === $voice2)) {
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

    /** El público no ve las voces clonadas. */
    protected static function voices(bool $admin): array
    {
        $eleven = array_values(array_filter(VideoStudio::voices(), static fn ($v) => $admin || ($v['category'] ?? null) !== 'cloned'));
        $fish = array_values(array_filter(\Aero\Viral\Classes\Voice\Voices::catalog($admin), static fn ($v) => str_starts_with($v['id'], 'fish:')));

        return array_merge($fish, $eleven);
    }

    protected static function admin()
    {
        $user = BackendAuth::getUser();

        return $user && $user->hasAccess('aero.viral.superadmin') ? $user : null;
    }
}
