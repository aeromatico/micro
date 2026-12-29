<?php namespace Aero\Viral\Components;

use Aero\Viral\Classes\Logo\LogoBilling;
use Aero\Viral\Classes\Logo\LogoFactory;
use Aero\Viral\Classes\ViralAi;
use Aero\Viral\Components\Concerns\SiteAccount;
use Aero\Viral\Models\Logo;
use ApplicationException;
use Auth;
use Cms\Classes\ComponentBase;

/** Página /logos-ia: el formulario es público; la cuenta se pide al generar y cada pedido se paga con monedas. */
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
        $this->page['adjust'] = $this->adjusting();
        $this->page['prices'] = ['normal' => LogoBilling::price('normal'), 'turbo' => LogoBilling::price('turbo')];
        $this->page['balance'] = !$admin && $user ? LogoBilling::balance((int) $user->id) : null;
        $this->page['fonts'] = \Aero\Viral\Classes\Logo\Fonts::GOOGLE;
        $this->page['palettes'] = \Aero\Viral\Classes\Logo\Palette::ALL;
        $this->page['csrf'] = csrf_token();
    }

    public function onCreate(): array
    {
        $admin = self::admin();
        $user = $admin ? null : Auth::user();
        if (!$admin && !$user) {
            return ['needsAccount' => true];
        }
        // Las cuentas pagan con sus monedas; el administrador y las exentas no.
        $charge = $user && !in_array((int) $user->id, (array) config('aero.viral::videos.unlimited_users'), true);
        if ($charge && !LogoBilling::price(ViralAi::mode(post('mode')))) {
            throw new ApplicationException('Los logos todavía no están disponibles para las cuentas.');
        }
        $parent = post('parent_id') ? $this->logo((int) post('parent_id')) : null;

        return ['logo' => LogoFactory::present(LogoFactory::request(
            (int) ($admin ?: $user)->id, $admin ? 'admin' : 'user', post(), request()->file('image'), $parent, (bool) $charge, request()->file('font_file')
        ))];
    }

    /** Diseño que se va a corregir (llega desde el panel). */
    protected function adjusting(): ?array
    {
        $item = $this->mine()?->where('id', (int) get('ajustar'))->where('status', 'ready')->first();
        if (!$item) {
            return null;
        }
        $data = LogoFactory::present($item);
        $concept = $data['concepts'][(int) get('concepto')] ?? null;

        return $concept ? ['item' => $data, 'concept' => $concept] : null;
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
