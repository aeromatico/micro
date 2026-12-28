<?php

use Aero\Sites\Classes\MenuGrouping;

class MenuGroupingTest extends PHPUnit\Framework\TestCase
{
    public function testSanitizeDropsDuplicatesEmptyGroupsAndUnknownIcons()
    {
        $layout = MenuGrouping::sanitize([
            ['type' => 'group', 'name' => '<b>Ventas</b>', 'icon' => 'x"><script>', 'items' => ['aero.shop.tienda', 'aero.shop.tienda', 'mal clave']],
            ['type' => 'group', 'name' => 'Vacío', 'icon' => 'icon-star', 'items' => []],
            ['type' => 'item', 'key' => 'aero.shop.tienda'],
            ['type' => 'item', 'key' => 'Aero.Crm.crm'],
        ]);

        $this->assertSame([
            ['type' => 'group', 'name' => 'Ventas', 'icon' => MenuGrouping::ICONS[0], 'items' => ['aero.shop.tienda']],
            ['type' => 'item', 'key' => 'aero.crm.crm'],
        ], $layout);
    }

    public function testResolveSkipsMissingItemsAndKeepsUnplacedAtTheEnd()
    {
        $layout = [
            ['type' => 'group', 'name' => 'Ventas', 'icon' => 'icon-money', 'items' => ['a.pay.pay', 'a.shop.shop']],
            ['type' => 'group', 'name' => 'Sin nada', 'icon' => 'icon-star', 'items' => ['a.gym.gym']],
            ['type' => 'item', 'key' => 'a.crm.crm'],
        ];

        $this->assertSame(
            [['n' => 'Ventas', 'c' => 'icon-money', 'i' => [2, 0]], 1, 3],
            MenuGrouping::resolve($layout, ['a.shop.shop', 'a.crm.crm', 'a.pay.pay', 'a.new.new'])
        );
    }
}
