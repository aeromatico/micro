<?php namespace Aero\Sites\Controllers;

use Aero\Sites\Classes\Releases\LandingArea;
use Aero\Sites\Classes\Releases\ReleaseStore;
use Aero\Sites\Models\ContactConfig;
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
        $this->vars['ai'] = $this->aiState($tenant);
    }

    /** Estado de «crear con IA»; null si no está instalado Workspaces. */
    protected function aiState(?Tenant $tenant): ?array
    {
        if (!$tenant || !class_exists(\Aero\Workspaces\Classes\Runs::class)) {
            return null;
        }

        $modes = [];
        foreach (LandingArea::MODES as $key => $mode) {
            $cost = class_exists(\Aero\Credits\Classes\Credits::class) ? \Aero\Credits\Classes\Credits::cost($mode['action']) : null;
            $modes[$key] = $mode + [
                'available' => \Aero\Workspaces\Classes\Runs::available($mode['model']),
                'cost'      => $cost ? number_format($cost['amount']) . ' ' . mb_strtolower($cost['type']->label) : null,
            ];
        }
        $contact = ContactConfig::where('tenant_id', $tenant->id)->first();
        $facts = array_filter([
            $contact?->address ? 'Dirección: ' . $contact->address : null,
            $contact?->city_region_label ? 'Ciudad: ' . $contact->city_region_label : null,
            $contact?->whatsapp ? 'WhatsApp: ' . $contact->whatsapp : null,
            $contact && $contact->hours_lines ? 'Horario: ' . collect($contact->hours_lines)->map(fn ($l) => $l['label'] . ' ' . $l['value'])->implode('; ') : null,
        ]);

        return [
            'available' => \Aero\Workspaces\Classes\Runs::available(),
            'free'      => \Aero\Workspaces\Classes\Runs::freeLeft($tenant->id, LandingArea::KEY),
            'modes'     => $modes,
            'facts'     => implode("\n", $facts),
            'run'       => \Aero\Workspaces\Models\Run::where('tenant_id', $tenant->id)->where('area', LandingArea::KEY)->orderByDesc('id')->first(),
        ];
    }

    public function index_onGenerate()
    {
        $tenant = $this->requireTenant();
        if (!class_exists(\Aero\Workspaces\Classes\Runs::class) || !\Aero\Workspaces\Classes\Runs::available()) {
            throw new ApplicationException('La creación con IA no está disponible en este momento.');
        }

        $data = \Validator::make(post(), [
            'about' => 'required|min:20|max:1500',
            'facts' => 'nullable|max:2500',
            'style' => 'nullable|max:300',
            'goal'  => 'required|in:' . implode(',', array_keys(LandingArea::GOALS)),
            'mode'  => 'required|in:' . implode(',', array_keys(LandingArea::MODES)),
        ], [
            'about.required' => 'Cuéntanos qué hace tu negocio.',
            'about.min'      => 'Cuéntanos un poco más: con una o dos frases el diseño sale mucho mejor.',
        ])->validate();

        if (!\Aero\Workspaces\Classes\Runs::available(LandingArea::MODES[$data['mode']]['model'])) {
            throw new ApplicationException('Ese modo no está disponible en este momento. Prueba con el otro.');
        }

        $photos = array_filter((array) request()->file('photos'));
        if (count($photos) > 6) {
            throw new ApplicationException('Sube como máximo 6 fotos.');
        }
        foreach ($photos as $photo) {
            if (!$photo->isValid() || $photo->getSize() > 3 * 1024 * 1024 || !in_array($photo->getMimeType(), ['image/jpeg', 'image/png', 'image/webp'], true)) {
                throw new ApplicationException('Las fotos deben ser JPG, PNG o WebP de hasta 3 MB.');
            }
        }

        $folder = null;
        if ($photos) {
            $folder = \Str::random(24);
            \File::makeDirectory(LandingArea::photoDir($folder), 0755, true, true);
            foreach (array_values($photos) as $i => $photo) {
                $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$photo->getMimeType()];
                copy($photo->getRealPath(), LandingArea::photoDir($folder) . '/foto-' . ($i + 1) . '.' . $extension . Release::SUFFIX);
            }
        }

        \Aero\Workspaces\Classes\Runs::enqueue($tenant->id, LandingArea::KEY, [
            'name'   => $tenant->name,
            'about'  => $data['about'],
            'facts'  => $data['facts'] ?? '',
            'style'  => $data['style'] ?? '',
            'goal'   => $data['goal'],
            'mode'   => $data['mode'],
            'photos' => $folder,
        ], BackendAuth::getUser()->id);

        Flash::success('Listo: estamos creando tu portada. En modo Normal tarda unos 20 minutos y en Turbo unos 5.');

        return \Redirect::refresh();
    }

    public function index_onRefresh()
    {
        $this->prepareVars();
        $run = $this->vars['ai']['run'] ?? null;

        if ($run && !in_array($run->status, ['pending', 'running'], true)) {
            return \Redirect::refresh();
        }

        return ['#releaseList' => $this->makePartial('list')];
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
