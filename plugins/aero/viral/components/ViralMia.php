<?php namespace Aero\Viral\Components;

use Aero\Viral\Classes\Mia\Guide;
use Aero\Viral\Classes\Mia\Mia;
use Cms\Classes\ComponentBase;

/** Mia a la cabeza de un formulario (partials/mia). Sus respuestas en vivo salen por la ruta viral/mia. */
class ViralMia extends ComponentBase
{
    public function componentDetails(): array
    {
        return ['name' => 'Viral · Mia', 'description' => 'Asistente que conoce el área, lee el formulario y ayuda a completarlo.'];
    }

    public function defineProperties(): array
    {
        return ['area' => ['title' => 'Área', 'description' => 'Nombre de su manual en plugins/aero/viral/mia', 'type' => 'string', 'required' => true]];
    }

    public function onRun(): void
    {
        $this->page['mia'] = Guide::card((string) $this->property('area'));
        $this->page['miaCsrf'] = csrf_token();
    }

    public function onProjects(): array
    {
        return ['projects' => Mia::recent((string) $this->property('area'))];
    }

    public function onOpen(): array
    {
        return ['project' => Mia::present(Mia::find((string) post('id')))];
    }

    public function onRemove(): array
    {
        Mia::find((string) post('id'))->delete();

        return ['projects' => Mia::recent((string) $this->property('area'))];
    }
}
