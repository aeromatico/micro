<?php namespace Aero\Viral\Models;

use Aero\Viral\Classes\VideoStudio;
use Illuminate\Support\Str;
use Model;

/** Personaje IA (no es una persona: sin usuario, KYC ni tarifa). Solo plataforma. */
class Character extends Model
{
    use \October\Rain\Database\Traits\Validation;

    public $table = 'aero_viral_characters';

    public $fillable = ['name', 'description', 'outfit_count', 'is_active', 'heygen_avatar_id'];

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

    public function getHeygenAvatarIdOptions(): array
    {
        try {
            $looks = VideoStudio::looks();
        } catch (\Throwable $e) {
            \Log::warning('Viral: avatares de HeyGen: ' . $e->getMessage());
            $looks = [];
        }

        $options = [];
        foreach ($looks as $look) {
            $options[$look['id']] = $look['name'] ?? $look['id'];
        }
        // Sin llave o sin respuesta no se pierde el vínculo ya guardado.
        if ($this->heygen_avatar_id && !isset($options[$this->heygen_avatar_id])) {
            $options[$this->heygen_avatar_id] = $this->heygen_avatar_id;
        }

        return $options;
    }

    /** Al cambiar de avatar se copian su tipo y su voz predeterminada. */
    public function beforeSave(): void
    {
        // Si la voz o el tipo ya vienen puestos (vínculo por nombre) no se consulta de nuevo.
        if (!$this->isDirty('heygen_avatar_id') || $this->isDirty(['heygen_voice_id', 'heygen_avatar_type'])) {
            return;
        }
        if (!$this->heygen_avatar_id) {
            $this->heygen_avatar_id = $this->heygen_avatar_type = $this->heygen_voice_id = null;

            return;
        }
        foreach (VideoStudio::looks() as $look) {
            if ($look['id'] === $this->heygen_avatar_id) {
                VideoStudio::applyLook($this, $look);
            }
        }
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }
}
