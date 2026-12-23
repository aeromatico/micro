<?php namespace Aero\Sites\Controllers;

use Aero\Sites\Classes\Releases\ReleaseStore;
use Aero\Sites\Models\Release;
use Aero\Sites\Models\Tenant;
use Aero\Sites\Traits\ResolvesCurrentTenant;
use Backend\Classes\Controller;
use BackendAuth;
use Flash;
use October\Rain\Exception\ApplicationException;

/** «Diseño de portada»: las versiones del sitio, con vista previa, publicar y volver atrás. */
class Releases extends Controller
{
    use ResolvesCurrentTenant;

    public $requiredPermissions = ['aero.sites.manage_pages'];

    public function __construct()
    {
        parent::__construct();
        \BackendMenu::setContext('Aero.Sites', 'sitio-web', 'diseno');
    }

    public function index()
    {
        $this->pageTitle = 'Diseño de portada';
        $this->prepareVars();
    }

    protected function prepareVars(): void
    {
        $tenant = $this->getCurrentTenant();
        $this->vars['tenant'] = $tenant;
        $this->vars['releases'] = $tenant
            ? Release::with('tenant')->where('tenant_id', $tenant->id)->orderByDesc('id')->get()
            : collect();
        $this->vars['uploadBlocked'] = $tenant && $this->uploadBlocked($tenant);
    }

    /** En el dominio de master sigue el panel: ahí no se publica trabajo de terceros. */
    protected function uploadBlocked(Tenant $tenant): bool
    {
        return $tenant->handle === \Aero\Sites\Http\Middleware\RedirectTenantBackend::EXEMPT_HANDLE
            && !BackendAuth::getUser()?->is_superuser;
    }

    protected function requireTenant(): Tenant
    {
        return $this->getCurrentTenant() ?? throw new ApplicationException('Elige primero el sitio.');
    }

    protected function ownRelease(): Release
    {
        $release = Release::where('tenant_id', $this->requireTenant()->id)->find((int) post('id'));

        return $release ?? throw new ApplicationException('Esa versión no existe.');
    }

    protected function refreshList(): array
    {
        $this->prepareVars();

        return ['#releaseList' => $this->makePartial('list')];
    }

    public function index_onUpload()
    {
        $tenant = $this->requireTenant();
        if ($this->uploadBlocked($tenant)) {
            throw new ApplicationException('En este sitio no se pueden subir diseños.');
        }

        $file = request()->file('sitio');
        if (!$file || !$file->isValid()) {
            throw new ApplicationException('Elige un archivo .zip o .html de hasta 15 MB.');
        }

        ReleaseStore::fromUpload($tenant, $file->getRealPath(), $file->getClientOriginalName(), BackendAuth::getUser()->id);
        Flash::success('Subido. Míralo en vista previa antes de publicarlo.');

        return $this->refreshList();
    }

    public function index_onPublish()
    {
        $release = $this->ownRelease();
        if ($release->source === 'upload' && $this->uploadBlocked($release->tenant)) {
            throw new ApplicationException('En este sitio no se pueden publicar diseños subidos.');
        }

        $release->publish();
        Flash::success('Publicada: ya es la portada de tu sitio.');

        return $this->refreshList();
    }

    public function index_onUnpublish()
    {
        $this->ownRelease()->unpublish();
        Flash::success('Tu sitio volvió a la portada del editor.');

        return $this->refreshList();
    }

    public function index_onDelete()
    {
        $release = $this->ownRelease();
        if ($release->status === 'published') {
            throw new ApplicationException('Quítala de tu sitio antes de borrarla.');
        }

        $release->delete();

        return $this->refreshList();
    }
}
