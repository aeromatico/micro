<?php namespace Aero\Viral\Controllers;

use Aero\Viral\Models\Opportunity;
use Backend\Classes\Controller;
use BackendAuth;
use BackendMenu;
use Flash;

/** Moderación de oportunidades publicadas por marcas (solo plataforma). */
class Opportunities extends Controller
{
    public $implement = [\Backend\Behaviors\ListController::class, \Backend\Behaviors\FormController::class];

    public $listConfig = 'config_list.yaml';
    public $formConfig = 'config_form.yaml';

    public $requiredPermissions = ['aero.viral.superadmin'];

    public function __construct()
    {
        parent::__construct();
        BackendMenu::setContext('Aero.Viral', 'viral', 'opportunities');
    }

    public function update_onApprove($id)
    {
        $this->find($id)->approve(BackendAuth::user()?->id, post('review_notes'));
        Flash::success('Oportunidad aprobada.');
        return \Backend::redirect('aero/viral/opportunities');
    }

    public function update_onReject($id)
    {
        if (trim((string) post('review_notes')) === '') {
            Flash::error('Escribe el motivo del rechazo.');
            return;
        }
        $this->find($id)->reject(BackendAuth::user()?->id, post('review_notes'));
        Flash::success('Oportunidad rechazada.');
        return \Backend::redirect('aero/viral/opportunities');
    }

    public function update_onClose($id)
    {
        $this->find($id)->close(BackendAuth::user()?->id, post('review_notes'));
        Flash::success('Oportunidad cerrada.');
        return \Backend::redirect('aero/viral/opportunities');
    }

    protected function find($id): Opportunity
    {
        return Opportunity::findOrFail((int) $id);
    }
}
