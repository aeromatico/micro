<?php namespace Aero\Sites\ReportWidgets;

use Aero\Sites\Classes\MenuGrouping;
use BackendMenu;
use Backend\Classes\ReportWidgetBase;

/**
 * "Acceso rápido" (speed dial): atajos a las áreas del menú principal y sus
 * subsecciones. Se arma desde el propio menú del backend, así que ya viene
 * filtrado por los permisos del usuario (y por el tenant, vía los listeners
 * de menú) y se mantiene solo cuando un plugin agrega pantallas.
 */
class SpeedDial extends ReportWidgetBase
{
    protected $defaultAlias = 'aero_sites_speed_dial';

    public function render()
    {
        $pinned = $this->property('pinned', []);
        $pinned = is_array($pinned) ? array_values(array_filter($pinned, 'is_string')) : [];
        $showSub = filter_var($this->property('subitems', true), FILTER_VALIDATE_BOOLEAN);

        $groups = [];
        $keys = [];
        foreach (BackendMenu::listMainMenuItemsWithSubitems() as $info) {
            $main = $info->mainMenuItem;

            if ($main->owner === 'October.Dashboard') {
                continue;
            }

            $key = static::menuKey($main->owner, $main->code);
            if ($pinned && !in_array($key, $pinned, true)) {
                continue;
            }

            $subs = [];
            if ($showSub) {
                foreach ($info->subMenuItems as $sub) {
                    if (!$sub->url) {
                        continue;
                    }
                    $subs[] = [
                        'label' => __($sub->label),
                        'icon'  => $sub->icon,
                        'svg'   => $sub->iconSvg,
                        'url'   => $sub->url,
                    ];
                }
            }

            $keys[] = MenuGrouping::key($main);
            $groups[] = [
                'label' => __($main->label),
                'icon'  => $main->icon,
                'svg'   => $main->iconSvg,
                'url'   => $main->url,
                'subs'  => $subs,
            ];
        }

        $this->vars['groups'] = $groups;
        $this->vars['sections'] = static::sections($groups, MenuGrouping::planFor($keys), MenuGrouping::openState());
        $this->vars['widgetId'] = 'speeddial-' . $this->alias;

        return $this->makePartial('widget');
    }

    /**
     * Reparte las tarjetas en los grupos del menú. Sin grupos, una sola
     * sección sin nombre. Las tarjetas sueltas seguidas comparten sección.
     * Aquí los grupos nacen abiertos: es un acceso rápido.
     */
    protected static function sections(array $cards, ?array $plan, array $state): array
    {
        if ($plan === null) {
            return [['name' => null, 'icon' => null, 'open' => true, 'cards' => $cards]];
        }

        $sections = [];
        foreach ($plan as $entry) {
            if (is_int($entry)) {
                $last = count($sections) - 1;
                if ($last < 0 || $sections[$last]['name'] !== null) {
                    $sections[] = ['name' => null, 'icon' => null, 'open' => true, 'cards' => []];
                    $last++;
                }
                $sections[$last]['cards'][] = $cards[$entry];
                continue;
            }

            $sections[] = [
                'name'  => $entry['n'],
                'icon'  => $entry['c'],
                'open'  => (bool) ($state['sd:' . $entry['n']] ?? true),
                'cards' => array_map(fn ($i) => $cards[$i], $entry['i']),
            ];
        }

        return $sections;
    }

    public function defineProperties()
    {
        return [
            'title' => [
                'title'   => 'Título',
                'default' => 'Acceso rápido',
                'type'    => 'string',
            ],
            'subitems' => [
                'title'   => 'Mostrar subsecciones',
                'default' => true,
                'type'    => 'checkbox',
            ],
            'pinned' => [
                'title'       => 'Áreas a mostrar',
                'description' => 'Vacío = todas las áreas a las que tienes acceso.',
                'type'        => 'set',
                'default'     => [],
            ],
        ];
    }

    /**
     * Clave de un área sin puntos: el Inspector trata los puntos como rutas
     * anidadas y rompería el valor marcado ("Aero.Sites" → {Aero:{Sites…}}).
     */
    protected static function menuKey(string $owner, string $code): string
    {
        return strtolower(preg_replace('/[^A-Za-z0-9_]+/', '_', $owner . '__' . $code));
    }

    public function getPinnedOptions(): array
    {
        $options = [];
        foreach (BackendMenu::listMainMenuItems() as $item) {
            if ($item->owner === 'October.Dashboard') {
                continue;
            }
            $options[static::menuKey($item->owner, $item->code)] = __($item->label);
        }

        return $options;
    }
}
