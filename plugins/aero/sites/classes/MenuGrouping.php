<?php namespace Aero\Sites\Classes;

use Aero\Sites\Models\MenuGroups;
use BackendAuth;
use Event;

/**
 * Agrupa el menú principal del panel. No mueve permisos ni rutas: en el
 * navegador se insertan encabezados plegables sobre las mismas entradas.
 */
class MenuGrouping
{
    public const ICONS = [
        'icon-folder-open', 'icon-shopping-cart', 'icon-money', 'icon-comments', 'icon-users', 'icon-bullhorn',
        'icon-briefcase', 'icon-cogs', 'icon-globe', 'icon-desktop', 'icon-calendar', 'icon-cubes',
        'icon-bar-chart', 'icon-book', 'icon-heartbeat', 'icon-building', 'icon-magic', 'icon-star',
    ];

    protected const STATE_KEY = 'aero.sites::menu.open';

    public static function boot(): void
    {
        Event::listen('backend.layout.extendHead', function ($controller, $context = 'default') {
            if ($context !== 'default') {
                return '';
            }

            try {
                return static::headTags();
            }
            catch (\Throwable $e) {
                \Log::warning('MenuGrouping: ' . $e->getMessage());
                return '';
            }
        }, -100);
    }

    public static function key($item): string
    {
        return strtolower($item->owner . '.' . $item->code);
    }

    /**
     * Valida lo que llega del editor: nombres cortos, iconos conocidos, claves
     * sin repetir, sin grupos dentro de grupos y sin grupos vacíos.
     */
    public static function sanitize($layout): array
    {
        $clean = [];
        $used = [];

        $take = function ($key) use (&$used): ?string {
            $key = is_string($key) ? strtolower($key) : '';
            if (!preg_match('/^[a-z0-9._\-]{3,100}$/', $key) || isset($used[$key])) {
                return null;
            }
            $used[$key] = true;
            return $key;
        };

        foreach (array_slice((array) $layout, 0, 200) as $entry) {
            if (($entry['type'] ?? null) === 'group') {
                $items = array_values(array_filter(array_map($take, (array) ($entry['items'] ?? []))));
                $name = mb_substr(trim(strip_tags((string) ($entry['name'] ?? ''))), 0, 40);
                if (!$items) {
                    continue;
                }
                $clean[] = [
                    'type'  => 'group',
                    'name'  => $name !== '' ? $name : 'Grupo',
                    'icon'  => in_array($entry['icon'] ?? null, static::ICONS, true) ? $entry['icon'] : static::ICONS[0],
                    'items' => $items,
                ];
            }
            elseif (($entry['type'] ?? null) === 'item' && ($key = $take($entry['key'] ?? null)) !== null) {
                $clean[] = ['type' => 'item', 'key' => $key];
            }
        }

        return $clean;
    }

    /**
     * Traduce el layout guardado a las posiciones del menú que ve este usuario.
     * $keys = clave de cada entrada en su orden de render. Lo que el usuario no
     * tiene se omite; lo que no está en el layout queda suelto al final.
     */
    public static function resolve(array $layout, array $keys): array
    {
        $index = array_flip($keys);
        $result = [];

        foreach ($layout as $entry) {
            if ($entry['type'] === 'item') {
                if (isset($index[$entry['key']])) {
                    $result[] = $index[$entry['key']];
                    unset($index[$entry['key']]);
                }
                continue;
            }

            $members = [];
            foreach ($entry['items'] as $key) {
                if (isset($index[$key])) {
                    $members[] = $index[$key];
                    unset($index[$key]);
                }
            }
            if ($members) {
                $result[] = ['n' => $entry['name'], 'c' => $entry['icon'], 'i' => $members];
            }
        }

        return array_merge($result, array_values($index));
    }

    protected static function appliesTo($user): bool
    {
        if (!$user) {
            return false;
        }

        $isPlatform = $user->is_superuser || $user->hasAccess('aero.sites.superadmin');

        return !$isPlatform || (bool) MenuGroups::get('apply_to_platform', true);
    }

    /**
     * Grupos para cualquier lista de áreas del menú (p. ej. «Acceso rápido»),
     * con el mismo formato de resolve(). Null si a este usuario no le tocan.
     */
    public static function planFor(array $keys): ?array
    {
        $layout = (array) MenuGroups::get('layout', []);

        return $layout && static::appliesTo(BackendAuth::getUser()) ? static::resolve($layout, $keys) : null;
    }

    public static function headTags(): string
    {
        $layout = (array) MenuGroups::get('layout', []);
        if (!$layout || !static::appliesTo(BackendAuth::getUser())) {
            return '';
        }

        $keys = [];
        foreach (\BackendMenu::listMainMenuItemsWithSubitems() as $i => $info) {
            $keys[$i] = static::key($info->mainMenuItem);
        }

        $plan = static::resolve($layout, $keys);
        $url = function (string $path): string {
            return \Url::asset('/plugins/aero/sites/assets/' . $path) . '?v=' . filemtime(plugins_path('aero/sites/assets/' . $path));
        };

        $config = [
            'open' => (object) static::openState(),
            'save' => \Backend::url('aero/sites/menustate/save'),
            'token' => csrf_token(),
        ];

        return '<link rel="stylesheet" href="' . $url('css/menu-groups.css') . '">'
            . '<script type="application/json" id="aero-menu-config">'
            . json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE)
            . '</script><script type="application/json" id="aero-menu-groups">'
            . json_encode($plan, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE)
            . '</script><script src="' . $url('js/menu-groups.js') . '"></script>';
    }

    /**
     * Todas las entradas del menú, para el editor. `platform` marca las que
     * ningún rol de negocio puede ver.
     */
    public static function editorItems(): array
    {
        $granted = [];
        foreach (\Backend\Models\UserRole::whereIn('code', [ProFeatures::ROLE_REGULAR, ProFeatures::ROLE_PRO])->get() as $role) {
            $granted += array_filter((array) $role->permissions);
        }

        $items = [];
        foreach (\BackendMenu::listMainMenuItems() as $item) {
            $items[static::key($item)] = [
                'label'    => trim((string) trans((string) $item->label)),
                'icon'     => $item->icon ?: 'icon-cube',
                'owner'    => $item->owner,
                'code'     => $item->code,
                'platform' => !static::tenantCanSee((array) $item->permissions, array_keys($granted)),
            ];
        }

        return $items;
    }

    protected static function tenantCanSee(array $needed, array $granted): bool
    {
        if (!$needed) {
            return true;
        }

        foreach ($needed as $permission) {
            $prefix = rtrim($permission, '*');
            foreach ($granted as $code) {
                if ($code === $permission || ($prefix !== $permission && str_starts_with($code, $prefix))) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Qué grupos dejó abiertos o cerrados este usuario: ['Nombre' => bool]. */
    public static function openState(): array
    {
        return (array) \Backend\Models\UserPreference::forUser()->get(static::STATE_KEY, []);
    }

    public static function saveOpenState($state): void
    {
        $clean = [];
        foreach (array_slice((array) $state, 0, 60, true) as $name => $open) {
            $clean[mb_substr((string) $name, 0, 50)] = (bool) $open;
        }

        \Backend\Models\UserPreference::forUser()->set(static::STATE_KEY, $clean);
    }

    /** Propuesta inicial, con las mismas categorías de «Mis módulos». */
    public static function suggestion(array $items): array
    {
        $icons = [
            'sales' => 'icon-shopping-cart', 'clients' => 'icon-comments', 'marketing' => 'icon-bullhorn',
            'niche' => 'icon-briefcase', 'automate' => 'icon-magic', 'other' => 'icon-folder-open',
        ];
        $groups = [];
        $loose = [];

        foreach ($items as $key => $item) {
            if (!empty($item['platform'])) {
                $groups['platform'][] = $key;
                continue;
            }
            if (in_array($item['owner'], ['October.Dashboard', 'Aero.Sites', 'Aero.Plan'], true)) {
                $loose[] = ['type' => 'item', 'key' => $key];
                continue;
            }
            $group = $key === 'aero.hello.social' ? 'marketing' : (ModuleCatalog::META[$item['owner']]['group'] ?? 'other');
            $groups[$group][] = $key;
        }

        foreach (ModuleCatalog::GROUPS as $group => $label) {
            if (!empty($groups[$group])) {
                $loose[] = ['type' => 'group', 'name' => $label, 'icon' => $icons[$group], 'items' => $groups[$group]];
            }
        }

        if (!empty($groups['platform'])) {
            $loose[] = ['type' => 'group', 'name' => 'Plataforma', 'icon' => 'icon-cogs', 'items' => $groups['platform']];
        }

        return $loose;
    }
}
