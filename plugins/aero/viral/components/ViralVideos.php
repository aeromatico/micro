<?php namespace Aero\Viral\Components;

use Aero\Viral\Classes\Video\VideoFactory;
use Aero\Viral\Classes\Video\VideoPresets;
use Aero\Viral\Classes\VideoStudio;
use Aero\Viral\Models\AiVideo;
use Aero\Viral\Models\VideoPreset;
use ApplicationException;
use Auth;
use BackendAuth;
use Cms\Classes\ComponentBase;
use Illuminate\Support\Facades\RateLimiter;
use RainLab\User\Models\User;
use ValidationException;
use Validator;

/**
 * Página /videos-ia: el formulario es público; la cuenta (usuario del sitio) se pide al generar.
 * El administrador del panel no tiene límite y es el único que ve completas las plantillas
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
        $this->page['canLogout'] = !$admin && $user;
        $this->page['presets'] = VideoPreset::orderBy('id')->get()->map(function ($p) use ($admin) {
            $keys = $admin ? ['brand', 'voice_id', 'voice_name', 'music', 'instructions', 'script'] : ['voice_id', 'voice_name', 'music', 'instructions'];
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
        $this->page['csrf'] = csrf_token();
    }

    public function onCreate(): array
    {
        $admin = self::admin();
        $user = $admin ? null : Auth::user();
        if (!$admin && !$user) {
            return ['needsAccount' => true];
        }
        if ($user && !in_array((int) $user->id, (array) config('aero.viral::videos.unlimited_users'), true)) {
            $used = AiVideo::where('requester_type', 'user')->where('requested_by', $user->id)->where('status', '!=', 'failed')->count();
            if ($used >= (int) config('aero.viral::videos.free_per_account')) {
                throw new ApplicationException('Tu cuenta está lista, pero todavía no tiene videos disponibles. Escríbenos para activarla.');
            }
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

    /** Crea la cuenta o entra a una existente, sin salir del formulario. */
    public function onAccount(): array
    {
        $key = 'viral-account:' . request()->ip();
        if (RateLimiter::tooManyAttempts($key, 8)) {
            throw new ApplicationException('Demasiados intentos. Prueba de nuevo en unos minutos.');
        }
        RateLimiter::hit($key, 600);

        $new = post('mode') === 'register';
        $data = ['name' => trim((string) post('name')), 'email' => mb_strtolower(trim((string) post('email'))), 'password' => (string) post('password')];
        $rules = ['email' => 'required|email|max:255', 'password' => 'required|string|min:8|max:200'];
        $validation = Validator::make($data, $new ? $rules + ['name' => 'required|string|min:2|max:120'] : $rules, [
            'required' => 'Completa todos los campos.', 'email' => 'Escribe un correo válido.', 'password.min' => 'La contraseña tiene mínimo 8 caracteres.',
        ]);
        if ($validation->fails()) {
            throw new ApplicationException($validation->errors()->first());
        }

        if (!$new) {
            if (!Auth::attempt(['email' => $data['email'], 'password' => $data['password']], true)) {
                throw new ApplicationException('El correo o la contraseña no coinciden.');
            }
        } else {
            if (User::where('email', $data['email'])->where('is_guest', false)->exists()) {
                throw new ApplicationException('Ese correo ya tiene una cuenta. Usa «Ya tengo cuenta».');
            }
            $parts = preg_split('/\s+/', $data['name'], 2);
            $user = new User();
            $user->first_name = $parts[0];
            $user->last_name = $parts[1] ?? null;
            $user->email = $data['email'];
            $user->username = $data['email'];
            $user->password = $data['password'];
            $user->password_confirmation = $data['password'];
            $user->activated_at = now();
            $user->save();
            Auth::login($user, true);
        }

        // Al entrar cambia la sesión: la página necesita el token nuevo.
        return ['email' => Auth::user()->email, 'csrf' => csrf_token()];
    }

    public function onLogout(): array
    {
        Auth::logout();

        return ['ok' => true];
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
