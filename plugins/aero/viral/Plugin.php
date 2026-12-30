<?php namespace Aero\Viral;

use Backend;
use System\Classes\PluginBase;

/**
 * Viral: postulaciones de creadores de video vertical (shorts, videos largos, lives y edición).
 * Solo de la plataforma (sin tenants). Los postulantes son usuarios de RainLab.User;
 * la identidad se verifica (KYC) solo para agregar el QR de cobro.
 */
class Plugin extends PluginBase
{
    public $require = ['RainLab.User'];

    public function pluginDetails(): array
    {
        return [
            'name'        => 'Viral',
            'description' => 'Postulaciones de creadores de shorts, videos largos, lives y edición, con revisión de muestra y verificación de identidad.',
            'author'      => 'Aero',
            'icon'        => 'icon-star',
        ];
    }

    public function register(): void
    {
        $this->registerConsoleCommand('viral.s3check', \Aero\Viral\Console\S3Check::class);
        $this->registerConsoleCommand('viral.designlogos', \Aero\Viral\Console\DesignLogos::class);
        $this->registerConsoleCommand('viral.designads', \Aero\Viral\Console\DesignAds::class);
        $this->registerConsoleCommand('viral.rendervideos', \Aero\Viral\Console\RenderVideos::class);
        $this->registerConsoleCommand('viral.video', \Aero\Viral\Console\VideoCli::class);
    }

    public function boot(): void
    {
        \Aero\Viral\Classes\Notifier::subscribe();
        \Aero\Viral\Classes\MetaEvents::subscribe();
    }

    public function registerSchedule($schedule): void
    {
        $schedule->command('viral:design-logos')->everyMinute()->withoutOverlapping(20)->runInBackground();
        $schedule->command('viral:design-ads')->everyMinute()->withoutOverlapping(20)->runInBackground();
        $schedule->command('viral:render-videos')->everyMinute()->withoutOverlapping(60)->runInBackground();
        $schedule->call(static fn () => \Aero\Viral\Classes\Mia\Mia::purge())->daily()->name('viral-mia-purge');
    }

    public function registerComponents(): array
    {
        return [
            \Aero\Viral\Components\ViralApply::class => 'viralApply',
            \Aero\Viral\Components\ViralPublish::class => 'viralPublish',
            \Aero\Viral\Components\ViralCharacters::class => 'viralCharacters',
            \Aero\Viral\Components\ViralVideos::class => 'viralVideos',
            \Aero\Viral\Components\ViralLogos::class => 'viralLogos',
            \Aero\Viral\Components\ViralAds::class => 'viralAds',
            \Aero\Viral\Components\ViralVoices::class => 'viralVoices',
            \Aero\Viral\Components\ViralAccount::class => 'viralAccount',
            \Aero\Viral\Components\ViralPanel::class => 'viralPanel',
            \Aero\Viral\Components\ViralCredits::class => 'viralCredits',
            \Aero\Viral\Components\ViralLibrary::class => 'viralLibrary',
            \Aero\Viral\Components\ViralMia::class => 'viralMia',
        ];
    }

    public function registerPermissions(): array
    {
        return [
            'aero.viral.superadmin' => [
                'tab'   => 'Viral',
                'label' => 'Administrar Viral: revisar postulaciones, muestras y verificaciones de identidad',
            ],
        ];
    }

    public function registerNavigation(): array
    {
        return [
            'viral' => [
                'label'       => 'Viral',
                'url'         => Backend::url('aero/viral/applications'),
                'icon'        => 'icon-star',
                'iconSvg'     => null,
                'permissions' => ['aero.viral.superadmin'],
                'order'       => 517,
                'sideMenu'    => [
                    'applications' => [
                        'label' => 'Postulaciones', 'icon' => 'icon-users',
                        'url' => Backend::url('aero/viral/applications'),
                        'permissions' => ['aero.viral.superadmin'],
                    ],
                    'opportunities' => [
                        'label' => 'Oportunidades', 'icon' => 'icon-bullhorn',
                        'url' => Backend::url('aero/viral/opportunities'),
                        'permissions' => ['aero.viral.superadmin'],
                    ],
                    'providerkeys' => [
                        'label' => 'Llaves de proveedores', 'icon' => 'icon-key',
                        'url' => Backend::url('aero/viral/providerkeys'),
                        'permissions' => ['aero.viral.superadmin'],
                    ],
                    'characters' => [
                        'label' => 'Personajes IA', 'icon' => 'icon-android',
                        'url' => Backend::url('aero/viral/characters'),
                        'permissions' => ['aero.viral.superadmin'],
                    ],
                ],
            ],
        ];
    }
}
