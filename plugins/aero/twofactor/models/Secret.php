<?php namespace Aero\TwoFactor\Models;

use Model;

/** Secreto TOTP de un usuario del backend. Que exista la fila = verificación activa. */
class Secret extends Model
{
    use \October\Rain\Database\Traits\Encryptable;

    public $table = 'aero_twofactor_secrets';

    protected $fillable = ['backend_user_id', 'secret', 'recovery_codes', 'last_step'];

    protected $encryptable = ['secret'];

    protected $jsonable = ['recovery_codes'];

    protected $hidden = ['secret', 'recovery_codes'];
}
