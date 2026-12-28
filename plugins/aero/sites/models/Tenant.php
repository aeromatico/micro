<?php namespace Aero\Sites\Models;

use Aero\Sites\Classes\Niches\NicheManager;
use Model;
use System\Models\SiteDefinition;

class Tenant extends Model
{
    use \October\Rain\Database\Traits\Validation;
    use \October\Rain\Database\Traits\SoftDelete;
    use \October\Rain\Database\Traits\Nullable;

    public $table = 'aero_sites_tenants';

    /** Modo de color por defecto del sitio público (el visitante puede cambiarlo con el botón sol/luna). */
    public const COLOR_MODES = [
        'auto'  => 'Automático (según el dispositivo)',
        'dark'  => 'Oscuro',
        'light' => 'Claro',
    ];

    public $fillable = [
        'site_id', 'backend_user_id', 'root_domain_id', 'name', 'handle',
        'niche_type', 'status', 'primary_color', 'logo_text', 'logo_text_font',
        'design_theme_id', 'theme_overrides', 'color_mode',
        'plan_id', 'plan_price', 'billing_period', 'plan_expires_at', 'signup_qr_code_id', 'signup_payment_reference', 'signup_domain', 'signup_domain_source',
    ];

    protected $jsonable = ['theme_overrides', 'disabled_plugins'];

    protected $dates = ['deleted_at', 'plan_expires_at', 'modules_onboarded_at'];

    public $rules = [
        'name'           => 'required|min:2|max:100',
        'handle'         => 'required|alpha_dash|unique:aero_sites_tenants,handle|not_in:panel,www,api,admin,app',
        'root_domain_id' => 'required|exists:aero_sites_root_domains,id',
        'niche_type'     => 'required',
        'status'         => 'in:active,inactive,suspended,pending_payment',
        'primary_color'  => 'regex:/^#[0-9A-Fa-f]{6}$/',
    ];

    public $belongsTo = [
        'rootDomain'   => [RootDomain::class, 'key' => 'root_domain_id'],
        'backendUser'  => [\Backend\Models\User::class, 'key' => 'backend_user_id'],
        'siteDefinition' => [SiteDefinition::class, 'key' => 'site_id'],
        'designTheme'  => [DesignTheme::class, 'key' => 'design_theme_id'],
        'plan'         => [Plan::class, 'key' => 'plan_id'],
    ];

    /** El formulario manda '' al elegir «Sin plan»; en columnas numéricas/fecha debe ser NULL. */
    public $nullable = ['plan_id', 'plan_expires_at', 'signup_qr_code_id', 'modules_onboarded_at'];

    public $hasOne = [
        'seoConfig'     => [SeoConfig::class],
        'contactConfig' => [ContactConfig::class],
        'layout'        => [Layout::class],
    ];

    public $hasMany = [
        'domains'               => [Domain::class],
        'pages'                 => [Page::class],
        'notificationChannels'  => [\Aero\Notify\Models\Channel::class],
        'contactSubmissions'    => [ContactSubmission::class],
        'apiTokens'             => [ApiToken::class],
        'tenantUsers'           => [TenantUser::class],
        'invites'               => [TenantInvite::class],
    ];

    public $belongsToMany = [
        'users' => [
            \RainLab\User\Models\User::class,
            'table'      => 'aero_sites_tenant_users',
            'key'        => 'tenant_id',
            'otherKey'   => 'user_id',
            'pivot'      => ['role'],
            'timestamps' => true,
        ],
    ];

    public $attachOne = [
        'logo'    => \System\Models\File::class,
        'favicon' => \System\Models\File::class,
    ];

    // Imágenes subidas desde el editor Puck (Hero/ImageBlock/Gallery/LogoCloud).
    // No usamos la Media Library de October (System.MediaManager / storage/app/media)
    // porque es una biblioteca única y global — cualquier backend user con
    // permiso media.library ve/navega los archivos de TODOS los tenants. Cada
    // archivo queda aislado como su propio System\Models\File, adjunto solo a
    // este tenant, igual que logo/favicon.
    public $attachMany = [
        'puck_uploads' => \System\Models\File::class,
    ];

    public function getPrimaryDomainAttribute(): string
    {
        $primary = $this->domains()->where('is_primary', true)->first();
        if ($primary) {
            return $primary->domain;
        }
        return $this->handle . '.' . ($this->rootDomain?->domain ?? 'localhost');
    }

    /**
     * true mientras el admin no haya generado su primer landing con IA ni
     * guardado contenido propio — ver Page::is_placeholder y home.htm. El
     * layout base la usa para ocultar navbar/footer del sitio público
     * mientras dura ese estado inicial. Un módulo que ya arma la portada del
     * negocio (aero.sites.tenantHasHome → true) la da por terminada.
     */
    public function isUnderConstruction(): bool
    {
        return (bool) $this->pages()->where('slug', '')->value('is_placeholder')
            && \Event::fire('aero.sites.tenantHasHome', [$this], true) !== true;
    }

    public function addUser(\Backend\Models\User $user, string $role = 'admin'): void
    {
        TenantUser::updateOrCreate(
            ['tenant_id' => $this->id, 'user_id' => $user->id],
            ['role' => $role]
        );
    }

    /**
     * Rol de panel que corresponde al plan (is_pro → tenant_admin_pro, cualquier
     * otro → tenant_admin. Solo toca a los usuarios que ya tienen uno de esos
     * dos roles (no pisa roles a medida ni al superadmin).
     */
    public function syncAdminRoles(): void
    {
        $target = \Aero\Sites\Classes\ProFeatures::roleCodeForPlan($this->plan);
        $roles = \Backend\Models\UserRole::whereIn('code', [
            \Aero\Sites\Classes\ProFeatures::ROLE_REGULAR,
            \Aero\Sites\Classes\ProFeatures::ROLE_PRO,
        ])->pluck('id', 'code');

        if (!isset($roles[$target])) {
            return;
        }

        $userIds = TenantUser::where('tenant_id', $this->id)->pluck('user_id')->push($this->backend_user_id)->filter()->unique();
        \Backend\Models\User::whereIn('id', $userIds)
            ->whereIn('role_id', $roles->values())
            ->update(['role_id' => $roles[$target]]);
    }

    public function afterSave(): void
    {
        static::forgetResolvedHosts();

        $dirty = $this->getDirty();

        if (array_key_exists('plan_id', $dirty)) {
            $this->syncAdminRoles();
        }

        // Créditos del plan: al activarse o al cambiar de plan estando activo.
        // Idempotente por tenant+plan+color, así que reintentos no duplican.
        if ($this->status === 'active' && (array_key_exists('plan_id', $dirty) || array_key_exists('status', $dirty))) {
            \Aero\Sites\Classes\PlanCredits::grant($this);
        }

        if (array_key_exists('status', $dirty) && $this->status === 'suspended') {
            $this->notifyTenantSuspended();
        }

        if (!$this->site_id) return;

        $sync = [];

        if (array_key_exists('name', $dirty)) {
            $sync['name'] = $this->name;
        }

        if (array_key_exists('status', $dirty)) {
            $sync['is_enabled'] = $this->status === 'active';
        }

        if ($sync) {
            SiteDefinition::where('id', $this->site_id)->update($sync);
        }
    }

    /**
     * Aero.Sites no requiere Aero.Notify — se guarda con class_exists(),
     * mismo patrón que TenantInvite::notify(). Sin campo 'reason' en la
     * tabla (nadie lo pidió al construir el status): se manda null, la
     * variable es opcional en el contrato del evento (ver EventCatalog).
     */
    protected function notifyTenantSuspended(): void
    {
        if (!class_exists(\Aero\Notify\Classes\Notify::class)) {
            return;
        }

        try {
            \Aero\Notify\Classes\Notify::fire('sites.tenant.suspended', [
                'tenant_name' => $this->name,
                'reason'      => null,
            ], [
                'tenant_id' => $this->id,
            ]);
        } catch (\Throwable $e) {
            \Log::error('Aero.Sites: fallo notificando sites.tenant.suspended: ' . $e->getMessage());
        }
    }

    // ---- módulos (plugins) encendidos por el tenant ----

    /** ¿El plan del tenant incluye el plugin? Sin plan o sin restricción: sí. */
    public function pluginAllowedByPlan(string $code): bool
    {
        if (in_array($code, Plan::ALWAYS_ALLOWED, true)) {
            return true;
        }

        return $this->plan?->allowsPlugin($code) ?? true;
    }

    /** ¿El tenant puede usar el plugin? = lo incluye su plan y no lo apagó. */
    public function pluginEnabled(string $code): bool
    {
        if (in_array($code, Plan::ALWAYS_ALLOWED, true)) {
            return true;
        }

        return $this->pluginAllowedByPlan($code)
            && !in_array($code, (array) $this->disabled_plugins, true);
    }

    /**
     * Guarda la lista de módulos apagados sin pasar por validación ni
     * afterSave (no debe disparar créditos del plan ni re-aprovisionar).
     */
    public function saveDisabledPlugins(array $codes, bool $onboarded = false): void
    {
        $codes = array_values(array_unique(array_filter($codes, 'is_string')));
        sort($codes);
        $before = (array) $this->disabled_plugins;

        $data = ['disabled_plugins' => json_encode($codes)];
        if ($onboarded) {
            $data['modules_onboarded_at'] = now();
        }
        static::withTrashed()->where('id', $this->id)->update($data);

        $this->disabled_plugins = $codes;
        if ($onboarded) {
            $this->modules_onboarded_at = $data['modules_onboarded_at'];
        }
        $this->syncOriginal();

        foreach (array_diff($codes, $before) as $code) {
            \Event::fire('aero.sites.pluginToggled', [$this, $code, false]);
        }
        foreach (array_diff($before, $codes) as $code) {
            \Event::fire('aero.sites.pluginToggled', [$this, $code, true]);
        }
    }

    public function getDisabledPluginsOptions(): array
    {
        $out = [];
        foreach (\Aero\Sites\Classes\ModuleCatalog::codes() as $code) {
            $out[$code] = \Aero\Sites\Classes\ModuleCatalog::displayName($code)
                . ($this->pluginAllowedByPlan($code) ? '' : ' (fuera del plan)');
        }

        return $out;
    }

    public function needsModulesWelcome(): bool
    {
        return $this->modules_onboarded_at === null;
    }

    public function getRootDomainIdOptions(): array
    {
        return RootDomain::where('is_active', true)
            ->orderBy('sort_order')
            ->pluck('label', 'id')
            ->toArray();
    }

    public function getNicheTypeOptions(): array
    {
        return app(NicheManager::class)->options();
    }

    public function getStatusOptions(): array
    {
        return [
            'active'          => 'Activo',
            'inactive'        => 'Inactivo',
            'suspended'       => 'Suspendido',
            'pending_payment' => 'Pendiente de pago (alta reservada)',
        ];
    }

    public function getPlanIdOptions(): array
    {
        return \Aero\Sites\Models\Plan::orderBy('sort_order')->pluck('name', 'id')->all();
    }

    public function getDesignThemeIdOptions(): array
    {
        return DesignTheme::active()->orderBy('name')->pluck('name', 'id')->toArray();
    }

    /**
     * Variables CSS del tema efectivo del tenant para ambos modos ({ light, dark }).
     * Si no hay design_theme_id asignado, arma un set mínimo desde el
     * primary_color legacy para no dejar la página sin estilos mientras se
     * migra el tenant a un theme.
     */
    public function getEffectiveCssVars(): array
    {
        if ($this->designTheme) {
            return $this->designTheme->toCssVars($this->theme_overrides ?? []);
        }

        $primary = $this->primary_color ?: '#4f46e5';
        $fontOverride = $this->theme_overrides['fonts'] ?? [];
        $shared = [
            '--color-primary'   => $primary,
            '--font-heading'    => $fontOverride['heading'] ?? 'Inter',
            '--font-heading-2'  => $fontOverride['heading2'] ?? $fontOverride['heading'] ?? 'Inter',
            '--font-body'       => $fontOverride['body'] ?? 'Inter',
            '--radius'          => '0.75rem',
        ];

        return [
            'light' => array_merge($shared, [
                '--color-primary-dark'        => $primary,
                '--color-secondary'           => '#0ea5e9',
                '--color-accent'              => '#f59e0b',
                '--color-surface-bg'          => '#f8fafc',
                '--color-surface-alt'         => '#ffffff',
                '--color-surface-text'        => '#0f172a',
                '--color-surface-text-muted'  => '#64748b',
                '--color-surface-border'      => '#e2e8f0',
                '--color-neutral-bg'          => '#f8fafc',
                '--color-neutral-text'        => '#0f172a',
            ]),
            'dark' => array_merge($shared, [
                '--color-primary-dark'        => $primary,
                '--color-secondary'           => '#0ea5e9',
                '--color-accent'              => '#f59e0b',
                '--color-surface-bg'          => '#0b0d12',
                '--color-surface-alt'         => '#151821',
                '--color-surface-text'        => '#f1f5f9',
                '--color-surface-text-muted'  => '#94a3b8',
                '--color-surface-border'      => 'rgba(255, 255, 255, 0.08)',
                '--color-neutral-bg'          => '#0b0d12',
                '--color-neutral-text'        => '#f1f5f9',
            ]),
        ];
    }

    /**
     * Texto del logo (fallback a "Nombre del sitio" si no se personalizó) —
     * usado por el header/footer del tema cuando el tenant no tiene logo de
     * imagen. Ver logo_text_font para la tipografía asociada.
     */
    public function getEffectiveLogoTextAttribute(): string
    {
        return $this->logo_text ?: $this->name;
    }

    /**
     * URL de Google Fonts CSS2 para las fuentes heading/heading2/body del
     * tema efectivo, más logo_text_font si el tenant eligió una para su
     * logo de texto. Familias repetidas se dedupean a un solo family.
     */
    public function getGoogleFontsUrl(): string
    {
        $vars = $this->getEffectiveCssVars()['light'] ?? [];
        $heading  = $vars['--font-heading'] ?? 'Inter';
        $heading2 = $vars['--font-heading-2'] ?? $heading;
        $body     = $vars['--font-body'] ?? 'Inter';

        $families = array_unique(array_filter([$heading, $heading2, $body, $this->logo_text_font]));
        $params = array_map(function ($font) {
            return 'family=' . str_replace(' ', '+', $font) . ':wght@400;500;600;700;800';
        }, $families);

        return 'https://fonts.googleapis.com/css2?' . implode('&', $params) . '&display=swap';
    }

    /**
     * Toggle simple de efectos suaves (scroll-reveal), a nivel de DesignTheme.
     * true por defecto (incluso sin theme asignado).
     */
    public function getEffectiveAnimationsEnabled(): bool
    {
        return $this->designTheme ? (bool) $this->designTheme->enable_animations : true;
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Switch "Sitio activado" en SiteSettings — atajo booleano sobre `status`
     * para el tenant admin. No toca el estado "suspended" (reservado a
     * superadmin) salvo que el propio tenant lo reactive explícitamente.
     */
    public function getIsSiteActiveAttribute(): bool
    {
        return $this->status === 'active';
    }

    public function setIsSiteActiveAttribute(bool $value): void
    {
        $this->status = $value ? 'active' : 'inactive';
    }

    /**
     * Permanently removes the tenant and ALL associated data:
     * files, pages, SEO, contact, channels, submissions, tokens,
     * domains, site definition, backend user, and frontend users.
     */
    public function purge(): void
    {
        \Event::fire('aero.sites.tenant.purging', [$this]);

        \DB::transaction(function () {
            // Attached files (logo, favicon)
            $this->logo()->delete();
            $this->favicon()->delete();

            // Pages — force delete to trigger file cleanup on each og_image
            $this->pages()->withTrashed()->get()->each(function ($page) {
                $page->og_image()->delete();
                $page->forceDelete();
            });

            // SEO config (with og_image)
            if ($seo = $this->seoConfig) {
                $seo->og_image()->delete();
                $seo->delete();
            }

            // Contact config
            $this->contactConfig?->delete();

            // Notification channels (Aero.Notify — no requerido por Sites)
            if (class_exists(\Aero\Notify\Models\Channel::class)) {
                $this->notificationChannels()->delete();
            }

            // Contact submissions
            $this->contactSubmissions()->delete();

            // API tokens
            $this->apiTokens()->delete();

            // Domains
            $this->domains()->delete();

            // Backend user assignments — delete pivot records only (users are shared)
            $this->tenantUsers()->delete();

            // OctoberCMS SiteDefinition
            \System\Models\SiteDefinition::find($this->site_id)?->delete();

            // Backend user created exclusively for this tenant
            if ($this->backend_user_id) {
                \Backend\Models\User::find($this->backend_user_id)?->delete();
            }

            // Permanently delete the tenant record
            $this->forceDelete();
        });
    }

    /**
     * @var array<string, ?self> resolvedHosts memoiza la resolución por host
     * durante el request. Sin esto cada componente CMS que necesita el tenant
     * (TenantSeo, PageList, PageDetail, ContactSection, y los del shop vía
     * StorefrontContext) dispara su propio par de queries: se medían 4 SELECT
     * a aero_sites_domains y 4 a aero_sites_tenants por página, todos para
     * llegar a la misma fila.
     */
    protected static array $resolvedHosts = [];

    public static function resolveFromDomain(string $host): ?self
    {
        if (array_key_exists($host, static::$resolvedHosts)) {
            return static::$resolvedHosts[$host];
        }

        return static::$resolvedHosts[$host] = static::lookupByDomain($host);
    }

    /**
     * forgetResolvedHosts limpia la memoización. Solo hace falta en tests o en
     * comandos de larga duración que cambian dominios en caliente — el ciclo
     * normal de request se lleva el estado consigo.
     */
    public static function forgetResolvedHosts(): void
    {
        static::$resolvedHosts = [];
    }

    /**
     * Tenant dueño de un host del tipo {handle}.{root_domain}. Es el único
     * criterio para el backend: cada tenant tiene siempre un subdominio único
     * desde que se crea la cuenta, incluso si además apunta un dominio custom
     * (que solo sirve para el sitio público). No filtra por status: un tenant
     * suspendido debe seguir resolviéndose para no caer al fallback de otro.
     */
    public static function resolveFromSubdomain(string $host): ?self
    {
        foreach (RootDomain::active()->get() as $root) {
            $suffix = '.' . $root->domain;
            if (str_ends_with($host, $suffix)) {
                $handle = substr($host, 0, -strlen($suffix));
                return $handle !== '' ? static::where('handle', $handle)->first() : null;
            }
        }

        return null;
    }

    /**
     * URL del backend de este tenant en el panel general (panel.…), con
     * ?tenant={handle} para que el panel lo deje como espacio activo. Un solo
     * acceso para todos (soporte, enlaces, invitaciones); el subdominio del
     * tenant sigue funcionando pero ya no se entrega.
     */
    public function backendUrl(string $path = 'backend'): string
    {
        $url = \Backend::url($path);

        return $url . (str_contains($url, '?') ? '&' : '?') . 'tenant=' . urlencode((string) $this->handle);
    }

    /**
     * URL completa del panel para correos y mensajes al cliente: va sobre el
     * dominio raíz (la marca pública), no sobre APP_URL, y no depende de que
     * haya una request HTTP — Backend::baseUrl() es relativa.
     */
    public function publicBackendUrl(): string
    {
        $root = $this->rootDomain ?: RootDomain::active()->first();

        $url = $root
            ? 'https://' . $root->domain . '/' . trim(\Backend::uri(), '/')
            : rtrim((string) config('app.url'), '/') . '/' . trim(\Backend::uri(), '/');

        return $url . '?tenant=' . urlencode((string) $this->handle);
    }

    /**
     * Los enlaces del backend de un texto apuntan al panel general con
     * ?tenant={handle}: el panel abre directo en el espacio de ese cliente.
     * Los enlaces que ya estén en el subdominio del tenant se dejan igual.
     */
    public static function localizeBackendUrls(int $tenantId, string $text): string
    {
        $tenant = static::find($tenantId);

        if (!$tenant || !$tenant->handle) {
            return $text;
        }

        $panel = parse_url(\Backend::url('/'), PHP_URL_HOST);

        if (!$panel) {
            return $text;
        }

        return preg_replace_callback(
            '#(https?://' . preg_quote($panel, '#') . '/backend/[^\s"\'<>)\]]*)#i',
            function ($m) use ($tenant) {
                [$url, $hash] = array_pad(explode('#', $m[1], 2), 2, null);   // el ancla va siempre al final

                return $url . (str_contains($url, '?') ? '&' : '?') . 'tenant=' . urlencode($tenant->handle) . ($hash !== null ? '#' . $hash : '');
            },
            $text
        );
    }

    /**
     * Tenants a los que el usuario puede entrar: primero los que posee, luego
     * aquellos donde es miembro; dentro de cada grupo, los activos antes.
     *
     * @return \Illuminate\Support\Collection<int, self>
     */
    public static function accessibleFor(\Backend\Models\User $user): \Illuminate\Support\Collection
    {
        $memberOf = TenantUser::where('user_id', $user->id)->pluck('tenant_id');

        return static::where(fn ($q) => $q->where('backend_user_id', $user->id)->orWhereIn('id', $memberOf))
            ->get()
            ->sortBy(fn ($t) => [
                (int) $t->backend_user_id === (int) $user->id ? 0 : 1,
                $t->status === 'active' ? 0 : 1,
                mb_strtolower((string) $t->name),
            ])
            ->values();
    }

    /** Fija el tenant activo del panel general (se valida en cada resolución). */
    public static function rememberActive(\Backend\Models\User $user, self $tenant): bool
    {
        if (!$tenant->isAccessibleBy($user)) {
            return false;
        }

        session(['aero_sites_active_tenant' => $tenant->id]);
        return true;
    }

    /** Admin (dueño) para la lista: nombre y correo; avisa si tiene más de un espacio. */
    public function getAdminLabelAttribute(): string
    {
        $u = $this->backendUser;
        if (!$u) {
            return '—';
        }

        $name  = trim("{$u->first_name} {$u->last_name}") ?: $u->login;
        $count = static::accessibleFor($u)->count();

        return $name . ' <' . $u->email . '>' . ($count > 1 ? ' · ' . $count . ' espacios' : '');
    }

    public function isAccessibleBy(\Backend\Models\User $user): bool
    {
        return (int) $this->backend_user_id === (int) $user->id
            || TenantUser::where('tenant_id', $this->id)->where('user_id', $user->id)->exists();
    }

    /**
     * Tenant con el que trabaja un usuario de backend no superadmin.
     *
     * Si el host es el subdominio de un tenant, ese tenant manda y el
     * usuario debe tener acceso (si no, $denied = true y devuelve null: el
     * llamador debe cortar, nunca caer a otro tenant). Si el host no es de
     * ningún tenant (dominio maestro), se usa el criterio histórico:
     * propietario primero, luego el primer TenantUser.
     */
    public static function resolveForBackendUser(\Backend\Models\User $user, ?string $host = null, ?bool &$denied = null): ?self
    {
        $denied = false;
        $host ??= request()->getHost();

        if ($bySubdomain = static::resolveFromSubdomain($host)) {
            if ($bySubdomain->isAccessibleBy($user)) {
                return $bySubdomain;
            }
            $denied = true;
            return null;
        }

        // Panel general: el tenant elegido en el selector (si sigue siendo
        // accesible); si no, el propio, y luego el primero donde es miembro.
        $accessible = static::accessibleFor($user);

        // ?tenant={handle} (enlaces de soporte/invitación) fija el espacio activo.
        if (($handle = request()->query('tenant')) && is_string($handle)
            && ($wanted = $accessible->firstWhere('handle', $handle))) {
            session(['aero_sites_active_tenant' => $wanted->id]);
            return $wanted;
        }

        $chosen = (int) session('aero_sites_active_tenant', 0);

        return $accessible->firstWhere('id', $chosen) ?? $accessible->first();
    }

    protected static function lookupByDomain(string $host): ?self
    {
        // Buscar primero en dominios custom
        $domain = Domain::where('domain', $host)->with('tenant')->first();
        if ($domain) {
            return $domain->tenant;
        }

        // Buscar por subdominio: {handle}.{root_domain}
        $rootDomains = RootDomain::active()->get();
        foreach ($rootDomains as $root) {
            $suffix = '.' . $root->domain;
            if (str_ends_with($host, $suffix)) {
                $handle = str_replace($suffix, '', $host);
                return static::where('handle', $handle)
                    ->where('status', 'active')
                    ->first();
            }
        }

        return null;
    }

    /** Modo de color por defecto válido: auto, dark o light (cualquier otro valor cae en auto). */
    public function getEffectiveColorModeAttribute(): string
    {
        return array_key_exists((string) $this->color_mode, self::COLOR_MODES) ? $this->color_mode : 'auto';
    }
}
