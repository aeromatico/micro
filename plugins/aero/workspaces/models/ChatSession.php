<?php namespace Aero\Workspaces\Models;

use Model;

/** Una conversación aparte de un tenant con un agente: cada una tiene su propia memoria. */
class ChatSession extends Model
{
    public $table = 'aero_workspaces_sessions';

    public $fillable = ['tenant_id', 'staff_id', 'user_id', 'title'];

    /** Plan en curso: {title, steps: [{title, agent, status}]} (ver SessionPlan). */
    public $jsonable = ['plan'];

    public function scopeThread($query, int $tenantId, int $staffId)
    {
        return $query->where('tenant_id', $tenantId)->where('staff_id', $staffId);
    }

    /** La última usada (null si todavía no hay ninguna). */
    public static function latestFor(int $tenantId, int $staffId): ?self
    {
        return static::thread($tenantId, $staffId)->orderByDesc('updated_at')->orderByDesc('id')->first();
    }

    public static function start(int $tenantId, int $staffId, ?int $userId, string $text): self
    {
        return static::create(['tenant_id' => $tenantId, 'staff_id' => $staffId, 'user_id' => $userId,
            'title' => mb_substr(trim(preg_replace('/\s+/u', ' ', $text)), 0, 60)]);
    }
}
