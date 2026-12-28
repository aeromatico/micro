<?php namespace Aero\Sites\Models;

use Model;

/**
 * Grupos del menú de los negocios. `layout` es la lista ordenada del menú:
 *   ['type' => 'item', 'key' => 'aero.shop.tienda']
 *   ['type' => 'group', 'name' => 'Ventas', 'icon' => 'icon-shopping-cart', 'items' => [keys]]
 * Sin layout guardado, el menú queda como siempre.
 */
class MenuGroups extends Model
{
    public $implement = ['System.Behaviors.SettingsModel'];

    public $settingsCode = 'aero_sites_menu_groups';

    public $settingsFields = [];
}
