<?php namespace Aero\Viral\Controllers;

use Aero\Viral\Classes\VideoStudio;
use ApplicationException;
use Backend\Classes\Controller;
use BackendMenu;
use Flash;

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

    public function index_onLinkAvatars()
    {
        try {
            $avatars = VideoStudio::avatars(true);
            VideoStudio::looks(true);
        } catch (\Throwable $e) {
            throw new ApplicationException('HeyGen: ' . $e->getMessage());
        }
        if (!$avatars) {
            throw new ApplicationException('No hay avatares propios que leer. Revisa la llave de HeyGen en Productor → Llaves de proveedores.');
        }

        $result = VideoStudio::linkByName($avatars);
        Flash::success('Vinculados: ' . (implode(', ', $result['linked']) ?: 'ninguno')
            . ($result['pending'] ? '. Elegir a mano: ' . implode(', ', $result['pending']) : '.'));

        return $this->listRefresh();
    }
}
