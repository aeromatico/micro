<?php namespace Aero\Viral\Components;

use Aero\Viral\Classes\Ads\AdBilling;
use Aero\Viral\Classes\Ads\AdFactory;
use Aero\Viral\Classes\Ads\Formats;
use Aero\Viral\Classes\Logo\Palette;
use Aero\Viral\Classes\ViralAi;
use Aero\Viral\Components\Concerns\SiteAccount;
use Aero\Viral\Models\Ad;
use ApplicationException;
use Auth;
use Cms\Classes\ComponentBase;

/** Página /ads-ia: el formulario es público; la cuenta se pide al generar y cada pedido se paga con monedas. */
class ViralAds extends ComponentBase
{
    use SiteAccount;

    public function componentDetails(): array
    {
        return ['name' => 'Viral · ads IA', 'description' => 'Anuncios desde una descripción, la foto del producto y el logo.'];
    }

    public function onRun(): void
    {
        $admin = (bool) self::admin();
        $user = Auth::user();
        $this->page['account'] = $admin ? 'Administrador' : $user?->email;
        $this->page['canLogout'] = !$admin && $user;
        $this->page['adjust'] = $this->adjusting();
        $this->page['prices'] = ['normal' => AdBilling::price('normal'), 'turbo' => AdBilling::price('turbo')];
        $this->page['balance'] = !$admin && $user ? AdBilling::balance((int) $user->id) : null;
        $this->page['formats'] = Formats::ALL;
        $this->page['ratios'] = Formats::RATIOS;
        $this->page['palettes'] = Palette::ALL;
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
        if ($charge && !AdBilling::price(ViralAi::mode(post('mode')))) {
            throw new ApplicationException('Los anuncios todavía no están disponibles para las cuentas.');
        }
        $parent = post('parent_id') ? $this->ad((int) post('parent_id')) : null;

        return ['ad' => AdFactory::present(AdFactory::request(
            (int) ($admin ?: $user)->id, $admin ? 'admin' : 'user', post(), request()->file('photo'), request()->file('logo'), $parent, (bool) $charge
        ))];
    }

    /** Diseño que se va a corregir (llega desde el panel). */
    protected function adjusting(): ?array
    {
        $item = $this->mine()?->where('id', (int) get('ajustar'))->where('status', 'ready')->first();
        if (!$item) {
            return null;
        }
        $data = AdFactory::present($item);
        $concept = $data['concepts'][(int) get('concepto')] ?? null;

        return $concept ? ['item' => $data, 'concept' => $concept] : null;
    }

    protected function mine()
    {
        if (self::admin()) {
            return Ad::query();
        }
        $user = Auth::user();

        return $user ? Ad::where('requester_type', 'user')->where('requested_by', $user->id) : null;
    }

    protected function ad(int $id): Ad
    {
        return $this->mine()?->where('id', $id)->first() ?? throw new ApplicationException('Ese anuncio no existe.');
    }
}
