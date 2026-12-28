<?php namespace Aero\Viral\Models;

use Aero\Viral\Classes\VideoStudio;
use Illuminate\Support\Str;
use Model;
use ValidationException;

/**
 * Personaje IA (no es una persona: sin usuario, KYC ni tarifa). Solo plataforma.
 * Es un avatar de HeyGen con datos de presentación editables en el panel.
 */
class Character extends Model
{
    use \October\Rain\Database\Traits\Validation;

    public $table = 'aero_viral_characters';

    public $fillable = ['heygen_group_id', 'is_active', 'name', 'description'];

    public $rules = [
        'heygen_group_id' => 'required|unique:aero_viral_characters',
        'name' => 'nullable|max:120',
    ];

    public $attributeNames = ['heygen_group_id' => 'avatar'];

    public $attachOne = [
        'photo' => [\System\Models\File::class, 'delete' => true],
        'demo_video' => [\System\Models\File::class, 'delete' => true],
    ];

    public function beforeCreate(): void
    {
        $this->uuid = $this->uuid ?: (string) Str::uuid();
    }

    /** Avatares propios que ningún otro personaje usa. */
    public function getHeygenGroupIdOptions(): array
    {
        try {
            $avatars = VideoStudio::avatars(true);
        } catch (\Throwable $e) {
            \Log::warning('Viral: avatares de HeyGen: ' . $e->getMessage());
            $avatars = [];
        }

        $used = static::whereNotNull('heygen_group_id')->where('id', '<>', (int) $this->id)->pluck('heygen_group_id')->all();
        $options = [];
        foreach ($avatars as $avatar) {
            if (!in_array($avatar['id'], $used, true)) {
                $options[$avatar['id']] = ($avatar['name'] ?? $avatar['id']) . ' · ' . (int) ($avatar['looks_count'] ?? 0) . ' looks';
            }
        }
        // Sin llave o sin respuesta no se pierde la elección ya guardada.
        if ($this->heygen_group_id && !isset($options[$this->heygen_group_id])) {
            $options[$this->heygen_group_id] = $this->name ?: $this->heygen_group_id;
        }

        return $options;
    }

    /** Al elegir avatar se copia su nombre. */
    public function beforeSave(): void
    {
        if (!$this->isDirty('heygen_group_id') || !$this->heygen_group_id) {
            return;
        }
        $avatar = VideoStudio::avatar($this->heygen_group_id);
        if (!$avatar) {
            throw new ValidationException(['heygen_group_id' => 'No se pudo leer ese avatar en HeyGen. Inténtalo de nuevo.']);
        }
        if (!$this->name) {
            $this->name = mb_substr((string) ($avatar['name'] ?? $this->heygen_group_id), 0, 120);
        }
    }

    public function getPreviewImageAttribute(): ?string
    {
        return VideoStudio::avatar($this->heygen_group_id)['preview_image_url'] ?? null;
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }
}
