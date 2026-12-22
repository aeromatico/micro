<?php namespace Aero\Viral\Controllers;

use Backend\Classes\Controller;
use BackendMenu;

/** Personajes IA (solo plataforma). */
class Characters extends Controller
{
    public $implement = [\Backend\Behaviors\ListController::class, \Backend\Behaviors\FormController::class];

    public $listConfig = 'config_list.yaml';
    public $formConfig = 'config_form.yaml';

    public $requiredPermissions = ['aero.viral.superadmin'];

    public function __construct()
    {
        parent::__construct();
        BackendMenu::setContext('Aero.Viral', 'viral', 'characters');
    }
}
