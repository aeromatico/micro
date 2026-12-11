<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

/** Relación entre un pedido de PrestaShop y su cobro en Aero. */
class AeroPayCharge
{
    const TABLE = 'aeropay_charge';

    public static function createTable()
    {
        return Db::getInstance()->execute(
            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . self::TABLE . '` (
                `qr_id` BIGINT UNSIGNED NOT NULL,
                `id_cart` INT UNSIGNED NOT NULL,
                `id_order` INT UNSIGNED NOT NULL,
                `reference` VARCHAR(64) NOT NULL,
                `redirect_url` VARCHAR(500) NOT NULL DEFAULT \'\',
                `status` VARCHAR(12) NOT NULL DEFAULT \'pending\',
                `date_add` DATETIME NOT NULL,
                PRIMARY KEY (`qr_id`),
                KEY `id_cart` (`id_cart`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4'
        );
    }

    public static function add(array $qr, $idCart, $idOrder)
    {
        return Db::getInstance()->insert(self::TABLE, [
            'qr_id'        => (int) $qr['id'],
            'id_cart'      => (int) $idCart,
            'id_order'     => (int) $idOrder,
            'reference'    => pSQL($qr['internal_reference']),
            'redirect_url' => pSQL(isset($qr['redirect_url']) ? (string) $qr['redirect_url'] : ''),
            'date_add'     => date('Y-m-d H:i:s'),
        ]);
    }

    public static function findByQr($qrId)
    {
        return self::first('`qr_id` = ' . (int) $qrId);
    }

    public static function findByCart($idCart)
    {
        return self::first('`id_cart` = ' . (int) $idCart);
    }

    private static function first($where)
    {
        // Sin caché: el webhook y el sondeo cambian la fila en otros procesos.
        $rows = Db::getInstance()->executeS('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE ' . $where . ' ORDER BY `date_add` DESC', true, false);

        return $rows ? $rows[0] : null;
    }

    /** Cambia el estado solo si no está en `$unless`. Devuelve true a quien lo logra. */
    public static function claim($qrId, $status, array $unless)
    {
        $list = implode(',', array_map(function ($s) {
            return '\'' . pSQL($s) . '\'';
        }, $unless));

        Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . self::TABLE . '` SET `status` = \'' . pSQL($status) . '\'
            WHERE `qr_id` = ' . (int) $qrId . ' AND `status` NOT IN (' . $list . ')');

        return Db::getInstance()->Affected_Rows() > 0;
    }
}
