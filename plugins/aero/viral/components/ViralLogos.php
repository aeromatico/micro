<?php namespace Aero\Viral\Components;

use Aero\Viral\Classes\Logo\LogoFactory;
use Aero\Viral\Components\Concerns\SiteAccount;
use Aero\Viral\Models\Logo;
use ApplicationException;
use Auth;
use Cms\Classes\ComponentBase;

/** Página /logos-ia: el formulario es público; la cuenta se pide al generar y sin créditos no se genera. */
class ViralLogos extends ComponentBase
{
    use SiteAccount;

    public function componentDetails(): array
    {
        return ['name' => 'Viral · logos IA', 'description' => 'Constructor de logos desde un texto, un boceto o un logo actual.'];
    }

    public function onRun(): void
    {
        $admin = (bool) self::admin();
        $user = Auth::user();
        $this->page['account'] = $admin ? 'Administrador' : $user?->email;
        $this->page['canLogout'] = !$admin && $user;
        $this->page['logos'] = $this->mine()?->latest('id')->limit(10)->get()->map(fn ($l) => LogoFactory::present($l))->all() ?? [];
        $this->page['csrf'] = csrf_token();
    }

    public function onCreate(): array
    {
        $admin = self::admin();
        $user = $admin ? null : Auth::user();
        if (!$admin && !$user) {
            return ['needsAccount' => true];
        }
        if ($user && !in_array((int) $user->id, (array) config('aero.viral::videos.unlimited_users'), true)) {
            $used = Logo::where('requester_type', 'user')->where('requested_by', $user->id)->where('status', '!=', 'failed')->count();
            if ($used >= (int) config('aero.viral::logos.free_per_account')) {
                throw new ApplicationException('Tu cuenta está lista, pero todavía no tiene créditos. Escríbenos para activarla.');
            }
        }
        $parent = post('parent_id') ? $this->logo((int) post('parent_id')) : null;

        return ['logo' => LogoFactory::present(LogoFactory::request(
            (int) ($admin ?: $user)->id, $admin ? 'admin' : 'user', post(), request()->file('image'), $parent
        ))];
    }

    public function onStatus(): array
    {
        return ['logo' => LogoFactory::present($this->logo((int) post('logo_id')))];
    }

    protected function mine()
    {
        if (self::admin()) {
            return Logo::query();
        }
        $user = Auth::user();

        return $user ? Logo::where('requester_type', 'user')->where('requested_by', $user->id) : null;
    }

    protected function logo(int $id): Logo
    {
        return $this->mine()?->where('id', $id)->first() ?? throw new ApplicationException('Ese diseño no existe.');
    }
}
