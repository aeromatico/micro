<?php namespace Aero\Sites\Controllers;

use Aero\Sites\Classes\MenuGrouping;
use Aero\Sites\Models\MenuGroups as Model;
use Backend\Classes\Controller;
use BackendMenu;
use Flash;

/** Editor de grupos del menú de los negocios (arrastrar y soltar). */
class MenuGroups extends Controller
{
    public $requiredPermissions = ['aero.sites.superadmin'];

    public function __construct()
    {
        parent::__construct();
        BackendMenu::setContext('Aero.Sites', 'sites', 'menugroups');
    }

    public function index()
    {
        $this->pageTitle = 'Grupos del menú';
        $this->addCss('/plugins/aero/sites/assets/css/menu-editor.css', ['v' => filemtime(plugins_path('aero/sites/assets/css/menu-editor.css'))]);

        $items = MenuGrouping::editorItems();
        $this->vars['items'] = $items;
        $this->vars['layout'] = (array) Model::get('layout', []);
        $this->vars['suggestion'] = MenuGrouping::suggestion($items);
        $this->vars['applyToPlatform'] = (bool) Model::get('apply_to_platform', true);
    }

    public function onSave()
    {
        $layout = MenuGrouping::sanitize(json_decode((string) post('layout'), true));
        $hasGroups = collect($layout)->contains('type', 'group');

        Model::set([
            // Sin ningún grupo no hay nada que agrupar: vuelve el menú original.
            'layout' => $hasGroups ? $layout : [],
            'apply_to_platform' => (bool) post('apply_to_platform'),
        ]);

        Flash::success($hasGroups ? (post('apply_to_platform') ? 'Menú guardado. Recarga para verlo.' : 'Menú guardado para los negocios. En tu menú no se agrupa.') : 'Sin grupos: el menú queda como el original.');
    }

    public function onReset()
    {
        Model::set(['layout' => [], 'apply_to_platform' => true]);
        Flash::success('Se restauró el menú original.');

        return redirect()->refresh();
    }
}
