<?php namespace Aero\Viral\Components;

use Aero\Viral\Classes\Account;
use Aero\Viral\Classes\Library\Library;
use Cms\Classes\ComponentBase;
use Illuminate\Support\Facades\RateLimiter;
use ApplicationException;

/** Selector de recursos (partials/library), el mismo en todas las áreas. */
class ViralLibrary extends ComponentBase
{
    public function componentDetails(): array
    {
        return ['name' => 'Viral · biblioteca', 'description' => 'Carpetas de recursos de la cuenta.'];
    }

    public function onRun(): void
    {
        $account = Account::current();
        $this->page['library'] = [
            'folders' => $account ? Library::folders($account) : [],
            'logged'  => (bool) $account,
            'roles'   => array_map(fn ($r) => ['label' => $r[0], 'kind' => $r[1]], Library::ROLES),
            'limits'  => Library::LIMITS,
            'chunk'   => Library::CHUNK,
        ];
        $this->page['csrf'] = csrf_token();
    }

    public function onFolders(): array
    {
        return ['folders' => Library::folders($this->account())];
    }

    public function onCreateFolder(): array
    {
        $account = $this->account();
        $folder = Library::createFolder($account, (string) post('name'));

        return ['folder' => $folder->id, 'folders' => Library::folders($account)];
    }

    public function onDeleteFolder(): array
    {
        $account = $this->account();
        Library::deleteFolder($account, post('folder_id'));

        return ['folders' => Library::folders($account)];
    }

    public function onAssets(): array
    {
        return ['assets' => Library::assets($this->account(), post('folder_id'))];
    }

    public function onUpload(): array
    {
        $account = $this->account();
        $key = 'viral-upload:' . $account->key();
        if (RateLimiter::tooManyAttempts($key, 600)) {
            throw new ApplicationException('Demasiadas subidas seguidas. Espera unos minutos.');
        }
        RateLimiter::hit($key, 600);
        $asset = Library::chunk($account, post('folder_id'), post(), request()->file('chunk'));

        return ['asset' => $asset ? Library::present($asset) : null];
    }

    public function onUpdateAsset(): array
    {
        return ['asset' => Library::present(Library::update($this->account(), (string) post('asset'), post()))];
    }

    public function onRemoveAsset(): array
    {
        Library::remove($this->account(), (string) post('asset'));

        return ['ok' => true];
    }

    protected function account(): Account
    {
        return Account::current() ?? throw new ApplicationException('Entra a tu cuenta para guardar recursos.');
    }
}
