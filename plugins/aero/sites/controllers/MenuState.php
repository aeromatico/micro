<?php namespace Aero\Sites\Controllers;

use Aero\Sites\Classes\MenuGrouping;
use Backend\Classes\Controller;

/**
 * Recuerda qué grupos del menú dejó abiertos cada usuario del panel. Abierto a
 * cualquier sesión del panel: solo escribe las preferencias propias.
 */
class MenuState extends Controller
{
    public $requiredPermissions = [];

    public function save()
    {
        if (request()->method() !== 'POST') {
            return response('', 405);
        }

        MenuGrouping::saveOpenState(json_decode((string) post('state'), true));

        return response()->noContent();
    }
}
