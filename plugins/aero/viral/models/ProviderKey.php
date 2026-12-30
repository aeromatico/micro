<?php namespace Aero\Viral\Models;

use Crypt;
use Model;

/**
 * Llave de un proveedor (ElevenLabs, HeyGen, Fish Audio). Son de la plataforma:
 * se guardan cifradas y nunca se vuelven a mostrar completas.
 */
class ProviderKey extends Model
{
    use \October\Rain\Database\Traits\Validation;

    public $table = 'aero_viral_provider_keys';

    public $fillable = ['provider', 'label', 'api_key', 'is_active'];

    public $hidden = ['api_key_enc'];

    public $rules = [
        'label' => 'required|max:120',
    ];

    protected $casts = ['is_active' => 'boolean', 'last_checked_at' => 'datetime'];

    public $dates = ['last_checked_at'];

    /** La llave en claro del proveedor, o null si no hay ninguna activa. */
    public static function active(string $provider): ?string
    {
        return static::where('provider', $provider)->where('is_active', true)->orderByDesc('id')->first()?->plainKey();
    }

    /** Vacío = conservar la actual. */
    public function setApiKeyAttribute($value): void
    {
        $value = trim((string) $value);
        if ($value !== '') {
            $this->attributes['api_key_enc'] = Crypt::encryptString($value);
            $this->attributes['last_status'] = null;
        }
    }

    public function getApiKeyAttribute(): string
    {
        return '';
    }

    public function plainKey(): ?string
    {
        if (!$this->api_key_enc) {
            return null;
        }

        try {
            return Crypt::decryptString($this->api_key_enc);
        } catch (\Throwable) {
            return null;
        }
    }

    public function getMaskedKeyAttribute(): string
    {
        $key = $this->plainKey();

        return $key ? substr($key, 0, 4) . '…' . substr($key, -3) : '—';
    }

    public function getProviderOptions(): array
    {
        return ['elevenlabs' => 'ElevenLabs (voz)', 'heygen' => 'HeyGen (presentador)', 'fish' => 'Fish Audio (voz)'];
    }

    public function beforeValidate(): void
    {
        if (!$this->exists && !$this->api_key_enc) {
            $this->rules['api_key'] = 'required';
        }
    }
}
