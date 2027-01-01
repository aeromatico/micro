<?php namespace Aero\TwoFactor\Console;

use Aero\TwoFactor\Models\Secret;
use Backend\Models\User;
use Illuminate\Console\Command;

/** Salida de emergencia si se pierden el teléfono y los códigos de recuperación. */
class Reset extends Command
{
    protected $signature = 'twofactor:reset {login : Usuario del panel}';

    protected $description = 'Quita la verificación en dos pasos de un usuario del panel';

    public function handle(): int
    {
        $user = User::where('login', $this->argument('login'))->first();
        if (!$user) {
            $this->error('No existe ese usuario.');

            return self::FAILURE;
        }

        $n = Secret::where('backend_user_id', $user->id)->delete();
        \Log::notice('aero.twofactor: verificación quitada desde el servidor', ['user' => $user->id]);
        $this->info($n ? 'Verificación quitada. Ya puede entrar solo con su contraseña.' : 'Ese usuario no la tenía activa.');

        return self::SUCCESS;
    }
}
