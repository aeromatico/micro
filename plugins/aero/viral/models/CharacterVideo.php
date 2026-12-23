<?php namespace Aero\Viral\Models;

use Illuminate\Support\Str;
use Model;

/** Video generado con un personaje IA. Solo plataforma; cada uno cuesta dinero real en el proveedor. */
class CharacterVideo extends Model
{
    public $table = 'aero_viral_videos';

    protected $fillable = ['character_id', 'requested_by', 'script', 'voice_id', 'options'];

    public $jsonable = ['options'];

    public $attributes = ['status' => 'queued'];

    public $belongsTo = ['character' => [Character::class]];

    public function beforeCreate(): void
    {
        $this->uuid = $this->uuid ?: (string) Str::uuid();
    }
}
