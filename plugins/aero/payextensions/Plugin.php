<?php namespace Aero\PayExtensions;

use Backend;
use Event;
use System\Classes\PluginBase;

class Plugin extends PluginBase
{
    public $require = ['Aero.Pay'];

    public function pluginDetails(): array
    {
        return [
            'name'        => 'Plugins para tu tienda',
            'description' => 'Descarga los plugins de pago para cobrar con Aero Pay desde tiendas externas.',
            'author'      => 'Aero',
            'icon'        => 'icon-puzzle-piece',
            'homepage'    => 'https://market.com.bo',
        ];
    }

    public function registerPermissions(): array
    {
        return [
            'aero.payextensions.use' => [
                'tab'   => 'Pagos',
                'label' => 'Descargar plugins de pago para su tienda',
            ],
        ];
    }

    public function boot(): void
    {
        // Entrada dentro del menú «Pagos», que pertenece a Aero.Pay.
        Event::listen('backend.menu.extendItems', function ($manager) {
            $manager->addSideMenuItems('Aero.Pay', 'pay', [
                'extensions' => [
                    'label'       => 'Plugins para tu tienda',
                    'icon'        => 'icon-puzzle-piece',
                    'url'         => Backend::url('aero/payextensions/extensions'),
                    'permissions' => ['aero.payextensions.use'],
                    'order'       => 450,
                ],
            ]);
        });
    }
}
