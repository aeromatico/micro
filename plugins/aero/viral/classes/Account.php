<?php namespace Aero\Viral\Classes;

use Auth;
use BackendAuth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dueño de carpetas, plantillas y generaciones.
 * El administrador (sesión del panel o terminal) trabaja en la cuenta del tenant master;
 * los demás son usuarios del sitio.
 */
class Account
{
    protected static ?int $master = null;

    public function __construct(public string $type, public int $userId) {}

    public static function current(): ?self
    {
        $admin = BackendAuth::getUser();
        if ($admin && $admin->hasAccess('aero.viral.superadmin')) {
            return new self('admin', (int) $admin->id);
        }
        $user = Auth::user();

        return $user ? new self('user', (int) $user->id) : null;
    }

    public function isMaster(): bool
    {
        return $this->type === 'admin';
    }

    /** «tenant:25» para master, «user:7» para una cuenta del sitio. */
    public function key(): string
    {
        return $this->isMaster() ? self::masterKey() : 'user:' . $this->userId;
    }

    public static function masterKey(): string
    {
        self::$master ??= Schema::hasTable('aero_sites_tenants') ? (int) DB::table('aero_sites_tenants')->where('handle', 'master')->value('id') : 0;

        return 'tenant:' . self::$master;
    }

    /** Filtra pedidos (videos, logos, anuncios) de esta cuenta. */
    public function scope($query)
    {
        $query->where('requester_type', $this->type);

        // Todo lo de los administradores es de la cuenta master.
        return $this->isMaster() ? $query : $query->where('requested_by', $this->userId);
    }
}
