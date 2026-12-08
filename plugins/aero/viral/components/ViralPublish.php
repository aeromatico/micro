<?php namespace Aero\Viral\Components;

use Aero\Viral\Classes\Catalog;
use Aero\Viral\Classes\OpportunityService;
use Aero\Viral\Models\Opportunity;
use Cms\Classes\ComponentBase;

/** Página /publicar de viral.: las marcas publican una oportunidad para que el equipo la modere. */
class ViralPublish extends ComponentBase
{
    public function componentDetails(): array
    {
        return ['name' => 'Viral · publicar', 'description' => 'Formulario para que una marca publique una oportunidad.'];
    }

    public function onRun(): void
    {
        $this->page['publishBoot'] = [
            'csrf' => csrf_token(),
            'departments' => array_keys(Catalog::DEPARTMENTS),
            'fee' => Opportunity::FEE_PERCENT,
            'min_shorts' => Catalog::SHORTS_FIXED,
            'models' => [
                'shorts' => [['k' => 'per_second', 'label' => 'Por segundo de video (Bs)']],
                'live' => [['k' => 'per_hour', 'label' => 'Por hora (Bs)'], ['k' => 'commission_fixed', 'label' => 'Comisión fija por venta (Bs)'], ['k' => 'commission_percent', 'label' => 'Comisión % por venta']],
            ],
        ];
    }

    public function onSubmit(): array
    {
        return ['opportunity' => OpportunityService::summary((new OpportunityService)->submit(post(), request()->ip()))];
    }
}
