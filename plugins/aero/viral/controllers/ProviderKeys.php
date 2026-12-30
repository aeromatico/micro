<?php namespace Aero\Viral\Controllers;

use Aero\Viral\Classes\Providers\ElevenLabs;
use Aero\Viral\Classes\Providers\HeyGen;
use Aero\Viral\Models\ProviderKey;
use Backend\Classes\Controller;
use BackendMenu;
use Flash;

class ProviderKeys extends Controller
{
    public $implement = [\Backend\Behaviors\ListController::class, \Backend\Behaviors\FormController::class];

    public $listConfig = 'config_list.yaml';
    public $formConfig = 'config_form.yaml';

    public $requiredPermissions = ['aero.viral.superadmin'];

    public function __construct()
    {
        parent::__construct();
        BackendMenu::setContext('Aero.Viral', 'viral', 'providerkeys');
    }

    public function formBeforeCreate($model): void
    {
        $model->provider = $model->provider ?: 'elevenlabs';
    }

    /** Gasta 1 unidad de cuota y guarda el resultado en la llave. */
    public function update_onTest($recordId = null)
    {
        $record = ProviderKey::findOrFail($recordId);

        try {
            $key = $record->plainKey();
            if (!$key) {
                throw new \RuntimeException('La llave está vacía.');
            }
            if ($record->provider === 'heygen') {
                $balance = (new HeyGen($key))->balance();
                $message = 'La llave funciona (HeyGen responde). Saldo: US$' . number_format($balance, 2) . '.';
            } elseif ($record->provider === 'fish') {
                $reply = \Http::timeout(25)->withToken($key)->get('https://api.fish.audio/model', ['self' => 'true', 'page_size' => 1]);
                if ($reply->failed()) {
                    throw new \RuntimeException('Fish Audio rechazó la llave (' . $reply->status() . ').');
                }
                $message = 'La llave funciona (Fish Audio responde).';
            } else {
                (new ElevenLabs($key))->test();
                $message = 'La llave funciona (ElevenLabs responde).';
            }
            $record->forceFill(['last_status' => 'ok', 'last_message' => $message, 'last_checked_at' => now()])->save();
            Flash::success('La llave funciona.');
        } catch (\Throwable $e) {
            $record->forceFill(['last_status' => 'error', 'last_message' => mb_substr($e->getMessage(), 0, 400), 'last_checked_at' => now()])->save();
            Flash::error($e->getMessage());
        }

        return \Backend::redirect('aero/viral/providerkeys/update/' . $record->id);
    }
}
