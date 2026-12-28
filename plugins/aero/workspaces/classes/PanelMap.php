<?php namespace Aero\Workspaces\Classes;

/**
 * El menú real del panel para una persona (con su plan, sus permisos y sus módulos
 * encendidos). Solo se puede calcular dentro de una petición del panel, así que se
 * guarda al abrir el chat y el agente —que corre en la cola— lo lee de ahí.
 *
 * El agente enlaza pantallas como `panel:shop/products/create`: `link()` lo convierte
 * en la dirección real y descarta las que no existen, para no dar nunca un enlace roto.
 */
class PanelMap
{
    protected const TTL = 60 * 60 * 24 * 14;

    /** Guarda el menú de quien está mirando el panel. */
    public static function capture(int $tenantId, int $userId): void
    {
        try {
            $menu = [];
            $base = rtrim(\Backend::url('aero'), '/') . '/';

            foreach (\BackendMenu::listMainMenuItemsWithSubitems() as $info) {
                $main = $info->mainMenuItem;
                $items = [];

                foreach ($info->subMenuItems ?: [$main] as $item) {
                    if (str_starts_with((string) $item->url, $base)) {
                        $items[strtok(substr($item->url, strlen($base)), '?')] = static::clean($item->label);
                    }
                }

                if ($items) {
                    $menu[] = ['label' => static::clean($main->label), 'items' => $items];
                }
            }

            if ($menu) {
                \Cache::put(static::key($tenantId, $userId), $menu, static::TTL);

                // Para quien solo usa la app: el menú de alguien del negocio (nunca el del superadmin, que ve de más).
                if (!\Backend\Models\User::find($userId)?->is_superuser) {
                    \Cache::put(static::key($tenantId, 0), $menu, static::TTL);
                }
            }
        }
        catch (\Throwable $e) {
            \Log::warning('aero.workspaces: no se pudo leer el menú del panel: ' . $e->getMessage());
        }
    }

    /** @return array<int, array{label: string, items: array<string, string>}> */
    public static function menu(int $tenantId, ?int $userId): array
    {
        return (array) (($userId ? \Cache::get(static::key($tenantId, $userId)) : null) ?? \Cache::get(static::key($tenantId, 0)) ?? []);
    }

    /** Menú en texto compacto para el agente. */
    public static function text(int $tenantId, ?int $userId): string
    {
        return implode("\n", array_map(
            fn ($m) => "- {$m['label']}: " . implode(' · ', array_map(fn ($path, $label) => "{$label} ({$path})", array_keys($m['items']), $m['items'])),
            static::menu($tenantId, $userId)
        ));
    }

    /** Nombre de una pantalla («CRM → Contactos»), o null si no está en su menú. */
    public static function label(int $tenantId, ?int $userId, string $path): ?string
    {
        foreach (static::menu($tenantId, $userId) as $m) {
            foreach ($m['items'] as $key => $label) {
                if ($path === $key || str_starts_with($path, $key . '/')) {
                    return $m['label'] === $label ? $label : "{$m['label']} → {$label}";
                }
            }
        }

        return null;
    }

    /** Cambia los `[texto](panel:ruta)` por enlaces reales; si la pantalla no existe queda solo el texto. */
    public static function link(string $text): string
    {
        $text = preg_replace_callback('~\[([^\]\n]+)\]\(\s*panel:/?([^)\s]*)\s*\)~u', function ($m) {
            $url = static::url($m[2]);

            return $url ? "[{$m[1]}]({$url})" : $m[1];
        }, $text);

        // Un enlace que no lleva a ninguna parte (inventado o a medias) queda como texto.
        $text = preg_replace('~(?<!!)\[([^\]\n]+)\]\((?!https?://|mailto:|tel:)[^)\n]*\)~u', '$1', $text);
        $text = trim(preg_replace('~</?br\s*/?>~i', '', $text));

        return preg_replace_callback('~(?<![\w(])`?panel:([a-z0-9_/#-]+)`?~i', fn ($m) => ($url = static::url($m[1])) ? "[abrir pantalla]({$url})" : '', $text);
    }

    public static function url(string $path): ?string
    {
        if (!preg_match('~^(?:aero/)?([a-z0-9]+)/([a-z0-9]+)(?:/([a-z]+)(?:/(\d+))?)?/?(#[\w-]+)?$~i', trim($path), $m)) {
            return null;
        }

        [$plugin, $controller, $action] = [strtolower($m[1]), strtolower($m[2]), strtolower($m[3] ?? '')];

        if (!static::controller($plugin, $controller)) {
            return null;
        }

        return \Backend::url("aero/{$plugin}/{$controller}" . ($action !== '' ? "/{$action}" : '') . (!empty($m[4]) ? "/{$m[4]}" : '')) . ($m[5] ?? '');
    }

    /** Clase del controlador de esa pantalla (los nombres de archivo llevan mayúsculas: se busca sin distinguirlas). */
    public static function controller(string $plugin, string $controller): ?string
    {
        foreach (glob(plugins_path("aero/{$plugin}/controllers/*.php")) ?: [] as $file) {
            if (strtolower(basename($file, '.php')) === $controller) {
                $code = collect(\System\Classes\PluginManager::instance()->getPlugins())->keys()->first(fn ($c) => strtolower($c) === "aero.{$plugin}");

                return $code ? str_replace('.', '\\', $code) . '\\Controllers\\' . basename($file, '.php') : null;
            }
        }

        return null;
    }

    protected static function clean(?string $label): string
    {
        return trim(strip_tags((string) trans((string) $label)));
    }

    protected static function key(int $tenantId, int $userId): string
    {
        return "aero.workspaces.menu.{$tenantId}.{$userId}";
    }
}
