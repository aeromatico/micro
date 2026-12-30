<?php namespace Aero\Viral\Models;

use Aero\Viral\Classes\Catalog;
use Event;
use Illuminate\Support\Str;
use Model;

/** Oportunidad publicada por una marca (solo plataforma). Se modera antes de mostrarse. */
class Opportunity extends Model
{
    use \October\Rain\Database\Traits\Validation;

    public $table = 'aero_viral_opportunities';

    /** Gestión de la plataforma, en %, que se suma a lo que paga la marca. El creador cobra su monto íntegro. */
    public const FEE_PERCENT = 20.0;

    const TRACKS = ['shorts' => 'Shorts', 'long' => 'Largos (+8 min)', 'live' => 'Live', 'edit' => 'Edición'];
    const STATUSES = ['pending' => 'Pendiente', 'approved' => 'Aprobada', 'rejected' => 'Rechazada', 'closed' => 'Cerrada'];
    const MODELS = ['per_second' => 'Por segundo', 'per_minute' => 'Por minuto', 'per_project' => 'Por proyecto', 'per_hour' => 'Por hora', 'commission_fixed' => 'Comisión fija por venta', 'commission_percent' => 'Comisión % por venta'];

    public $fillable = ['uuid', 'track', 'title', 'description', 'department', 'city', 'rate_model', 'rate_amount', 'fee_percent', 'slots',
        'contact_name', 'company', 'phone', 'email', 'ip'];

    public $rules = [
        'track' => 'required|in:shorts,long,live,edit',
        'title' => 'required|max:140',
        'rate_amount' => 'required|numeric|min:0',
    ];

    public $dates = ['reviewed_at'];

    public function beforeCreate(): void
    {
        $this->uuid = $this->uuid ?: (string) Str::uuid();
        $this->fee_percent = $this->fee_percent ?: self::FEE_PERCENT;
        $this->status = $this->status ?: 'pending';
    }

    public function getTrackLabelAttribute(): string { return self::TRACKS[$this->track] ?? (string) $this->track; }
    public function getStatusLabelAttribute(): string { return self::STATUSES[$this->status] ?? (string) $this->status; }
    public function getRateLabelAttribute(): string { return Catalog::rateLabel($this->rate_model, $this->rate_amount, (string) $this->track); }
    public function getLocationAttribute(): string { return trim(implode(', ', array_filter([$this->city, $this->department]))); }

    /** Lo que paga la marca por unidad (monto + gestión). En comisión % no hay monto fijo: null. */
    public function getBrandAmountAttribute(): ?float
    {
        return $this->rate_model === 'commission_percent' ? null : round((float) $this->rate_amount * (1 + (float) $this->fee_percent / 100), 2);
    }

    public function getBrandTotalAttribute(): string
    {
        return $this->brand_amount === null ? 'Comisión % sobre venta + ' . (float) $this->fee_percent . ' % de gestión' : 'Bs ' . rtrim(rtrim(number_format($this->brand_amount, 2, '.', ''), '0'), '.') . ' ' . match ($this->rate_model) { 'per_second' => 'por segundo', 'per_minute' => 'por minuto', 'per_project' => 'por proyecto', 'per_hour' => 'por hora', default => 'por venta' };
    }

    public function getTrackOptions(): array { return self::TRACKS; }
    public function getStatusOptions(): array { return self::STATUSES; }
    public function getRateModelOptions(): array { return self::MODELS; }

    // --- Moderación ---------------------------------------------------------

    public function approve(?int $reviewerId = null, ?string $notes = null): void
    {
        $this->transition('approved', $reviewerId, $notes, 'opportunityApproved');
    }

    public function reject(?int $reviewerId = null, ?string $notes = null): void
    {
        $this->transition('rejected', $reviewerId, $notes, 'opportunityRejected');
    }

    public function close(?int $reviewerId = null, ?string $notes = null): void
    {
        $this->transition('closed', $reviewerId, $notes, 'opportunityClosed');
    }

    protected function transition(string $status, ?int $reviewerId, ?string $notes, string $event): void
    {
        $this->status = $status;
        $this->reviewer_id = $reviewerId;
        $this->reviewed_at = now();
        if ($notes !== null && trim($notes) !== '') {
            $this->review_notes = trim($notes);
        }
        $this->save();
        Event::fire('aero.viral.' . $event, [$this]);
    }
}
