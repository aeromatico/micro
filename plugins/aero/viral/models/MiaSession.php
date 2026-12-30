<?php namespace Aero\Viral\Models;

use Model;

/** Un proyecto conversado con Mia. `owner`: «user:7», «tenant:25» (administradores) o «guest:…» (sin cuenta). */
class MiaSession extends Model
{
    public $table = 'aero_viral_mia_sessions';

    protected $jsonable = ['messages', 'form'];
}
