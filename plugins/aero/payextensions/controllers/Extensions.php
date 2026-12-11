<?php namespace Aero\PayExtensions\Controllers;

use Aero\PayExtensions\Classes\Catalog;
use Backend\Classes\Controller;
use BackendMenu;

class Extensions extends Controller
{
    public $requiredPermissions = ['aero.payextensions.use'];

    public function __construct()
    {
        parent::__construct();
        BackendMenu::setContext('Aero.Pay', 'pay', 'extensions');
    }

    public function index()
    {
        $this->pageTitle = 'Plugins para tu tienda';
        $this->vars['extensions'] = Catalog::all();
    }

    public function download($key = null)
    {
        $item = Catalog::find((string) $key);

        if (!$item || !Catalog::isAvailable($item)) {
            abort(404);
        }

        return response()
            ->download(Catalog::buildZip($item), Catalog::filename($item), ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }
}
