<?php namespace Aero\TwoFactor;

use Aero\TwoFactor\Classes\RequireSecondFactor;
use Backend;
use System\Classes\PluginBase;
use System\Classes\SettingsManager;

/**
 * Verificación en dos pasos (TOTP, compatible con Google Authenticator) para el backend.
 *
 * Quien la activa debe dar un código después de CUALQUIER vía de ingreso (contraseña,
 * Google, «mantener sesión», contraseña recuperada): el control está en un middleware,
 * no en la pantalla de acceso. Salida de emergencia, desde el servidor:
 *   php artisan twofactor:reset <usuario>
 */
class Plugin extends PluginBase
{
    public function pluginDetails(): array
    {
        return [
            'name'        => 'Verificación en dos pasos',
            'description' => 'Código de Google Authenticator para entrar al panel.',
            'author'      => 'Aero',
            'icon'        => 'icon-lock',
        ];
    }

    public function register(): void
    {
        $this->registerConsoleCommand('twofactor:reset', Console\Reset::class);
    }

    public function boot(): void
    {
        // Grupo `web`: ahí ya existe la sesión, y todo lo que usa la sesión del backend pasa por él.
        // Se añade en el kernel (no en el router) para que no se pierda si el kernel se crea después.
        $this->app->make(\Illuminate\Contracts\Http\Kernel::class)->appendMiddlewareToGroup('web', RequireSecondFactor::class);
    }

    public function registerPermissions(): array
    {
        return [
            'aero.twofactor.manage' => [
                'tab'   => 'Verificación en dos pasos',
                'label' => 'Activar la verificación en dos pasos en su propia cuenta',
            ],
        ];
    }

    public function registerSettings(): array
    {
        return [
            'twofactor' => [
                'label'       => 'Verificación en dos pasos',
                'description' => 'Pide un código de Google Authenticator al entrar con tu cuenta.',
                'category'    => SettingsManager::CATEGORY_MYSETTINGS,
                'icon'        => 'icon-lock',
                'url'         => Backend::url('aero/twofactor/setup'),
                'permissions' => ['aero.twofactor.manage'],
                'order'       => 605,
                'context'     => 'mysettings',
                'keywords'    => '2fa seguridad google authenticator código',
            ],
        ];
    }
}
