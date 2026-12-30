<?php namespace Aero\Viral\Components;

use Aero\Viral\Classes\Voice\VoiceoverFactory;
use Aero\Viral\Classes\Voice\Voices;
use Aero\Viral\Components\Concerns\SiteAccount;
use Aero\Viral\Models\Voice;
use ApplicationException;
use Auth;
use Cms\Classes\ComponentBase;
use Illuminate\Support\Facades\RateLimiter;

/** Página /voces-ia: escuchar es público; la cuenta se pide al generar. El administrador elige las voces de Fish Audio. */
class ViralVoices extends ComponentBase
{
    use SiteAccount;

    public function componentDetails(): array
    {
        return ['name' => 'Viral · voces IA', 'description' => 'Texto a voz en español latino, con voces nativas y de personajes.'];
    }

    public function onRun(): void
    {
        $admin = (bool) self::admin();
        $user = Auth::user();
        $this->page['isAdmin'] = $admin;
        $this->page['account'] = $admin ? 'Administrador' : $user?->email;
        $this->page['canLogout'] = !$admin && $user;
        $this->page['price'] = VoiceoverFactory::price();
        $this->page['balance'] = !$admin && $user ? VoiceoverFactory::balance((int) $user->id) : null;
        $this->page['voices'] = Voices::catalog($admin);
        $this->page['picked'] = $admin ? Voice::orderBy('name')->get() : [];
        $this->page['fishProsody'] = Voices::fishHasProsody();
        $this->page['maxText'] = VoiceoverFactory::MAX_TEXT;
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
        if ($charge && !VoiceoverFactory::price()) {
            throw new ApplicationException('Las voces todavía no están disponibles para las cuentas.');
        }
        if ($user) {
            $key = 'viral-voice:' . $user->id;
            if (RateLimiter::tooManyAttempts($key, 30)) {
                throw new ApplicationException('Llegaste al límite por hora. Prueba más tarde.');
            }
            RateLimiter::hit($key, 3600);
        }
        $item = VoiceoverFactory::request(
            (int) ($admin ?: $user)->id, $admin ? 'admin' : 'user', (string) post('voice'), (string) post('text'), (bool) $charge,
            (array) post()
        );

        return ['audio' => VoiceoverFactory::present($item), 'balance' => $user ? VoiceoverFactory::balance((int) $user->id) : null];
    }

    public function onSearchFish(): array
    {
        $this->requireAdmin();

        return Voices::searchFish(mb_substr(trim((string) post('q')), 0, 60), (int) post('page', 1));
    }

    public function onAddFish(): array
    {
        $this->requireAdmin();
        $voice = Voices::addFish((string) post('reference'), (string) post('kind'), (string) post('name'));

        return ['name' => $voice->name, 'kind' => $voice->kind];
    }

    public function onRemoveFish(): array
    {
        $this->requireAdmin();
        Voices::removeFish((string) post('id'));

        return ['removed' => true];
    }

    protected function requireAdmin(): void
    {
        if (!self::admin()) {
            throw new ApplicationException('Solo el administrador puede elegir las voces.');
        }
    }
}
