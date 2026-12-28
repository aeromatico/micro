<?php namespace Aero\Viral\Components;

use ApplicationException;
use Auth;
use Cms\Classes\ComponentBase;
use Illuminate\Support\Facades\RateLimiter;
use RainLab\User\Models\User;
use Validator;

/** Entrar, crear cuenta y salir sin abandonar la página (usuarios del sitio). */
class ViralAccount extends ComponentBase
{
    public function componentDetails(): array
    {
        return ['name' => 'Viral · cuenta', 'description' => 'Ventana para entrar o crear una cuenta.'];
    }

    public function onRun(): void
    {
        $this->page['siteUser'] = Auth::user()?->email;
        $this->page['csrf'] = csrf_token();
    }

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
}
