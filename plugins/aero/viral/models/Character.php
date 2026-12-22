<?php namespace Aero\Viral\Models;

use Illuminate\Support\Str;
use Model;

/** Personaje IA (no es una persona: sin usuario, KYC ni tarifa). Solo plataforma. */
class Character extends Model
{
    use \October\Rain\Database\Traits\Validation;

    public $table = 'aero_viral_characters';

    public $fillable = ['name', 'description', 'outfit_count', 'is_active'];

    public $rules = [
        'name' => 'required|max:120',
        'outfit_count' => 'required|integer|min:1|max:50',
    ];

    public $attributeNames = [
        'name' => 'nombre',
        'outfit_count' => 'cantidad de outfits',
    ];

    public $attachOne = [
        'photo' => \System\Models\File::class,
        'outfit_collage' => \System\Models\File::class,
        'demo_video' => \System\Models\File::class,
    ];

    public function beforeCreate(): void
    {
        $this->uuid = $this->uuid ?: (string) Str::uuid();
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }
}
