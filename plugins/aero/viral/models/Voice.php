<?php namespace Aero\Viral\Models;

use Model;

/** Voz de Fish Audio elegida por el administrador para el catálogo. */
class Voice extends Model
{
    public const KINDS = ['native' => 'Nativa', 'character' => 'Personaje'];

    public $table = 'aero_viral_voices';

    public $fillable = ['external_id', 'name', 'kind', 'gender', 'description', 'preview_path'];
}
