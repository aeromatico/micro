<?php namespace Aero\PayExtensions\Classes;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ZipArchive;

/**
 * Plugins de pago para tiendas externas. Uno está disponible cuando tiene
 * `path` (carpeta del repo que se empaqueta al descargar) y esa carpeta
 * existe; sin `path` se anuncia como «Próximamente».
 */
class Catalog
{
    public static function all(): array
    {
        return [
            'wordpress' => [
                'name'     => 'WordPress',
                'platform' => 'WooCommerce 7.0 o superior',
                'path'     => 'wordpress-plugins/aero-pay-woocommerce',
                // Archivo cuya cabecera «Version:» manda sobre la versión publicada.
                'manifest' => 'aero-pay-woocommerce.php',
                'steps'    => [
                    'En WordPress entra a Plugins → Añadir nuevo → Subir plugin, elige el .zip y actívalo.',
                    'Crea una API key en Aero con permiso para crear, consultar y anular cobros QR.',
                    'En tu cuenta bancaria de Aero, pestaña Webhooks, genera el secreto.',
                    'En WooCommerce → Ajustes → Pagos → Aero Pay pega la API key y el secreto, ponle nombre a la tienda y activa el método.',
                ],
            ],
            'prestashop' => [
                'name'     => 'PrestaShop',
                'platform' => 'PrestaShop 1.7.6 o superior',
                'path'     => 'integrations/prestashop/aeropay',
                'manifest' => 'aeropay.php',
                'steps'    => [
                    'En PrestaShop entra a Módulos → Subir un módulo y elige el .zip.',
                    'Crea una API key en Aero con permiso para crear, consultar y anular cobros QR.',
                    'En tu cuenta bancaria de Aero, pestaña Webhooks, genera el secreto.',
                    'En la configuración del módulo pega la API key y el secreto y ponle nombre a la tienda. La tienda debe tener la moneda BOB.',
                ],
            ],
            'shopify'    => ['name' => 'Shopify', 'platform' => 'Tiendas Shopify'],
            'magento'    => ['name' => 'Magento', 'platform' => 'Tiendas Magento'],
            'opencart'   => ['name' => 'OpenCart', 'platform' => 'Tiendas OpenCart'],
        ];
    }

    public static function find(string $key): ?array
    {
        return static::all()[$key] ?? null;
    }

    public static function isAvailable(array $item): bool
    {
        return !empty($item['path']) && is_file(base_path($item['path'] . '/' . $item['manifest']));
    }

    public static function version(array $item): ?string
    {
        if (!static::isAvailable($item)) {
            return null;
        }

        $header = file_get_contents(base_path($item['path'] . '/' . $item['manifest']), false, null, 0, 2048);

        return preg_match('/^[\s*]*Version:\s*(\S+)/mi', $header, $m) ? $m[1] : null;
    }

    public static function filename(array $item): string
    {
        return basename($item['path']) . '-' . static::version($item) . '.zip';
    }

    /**
     * Empaqueta la carpeta del plugin (con ella como raíz del zip, que es lo
     * que espera el instalador de la tienda) y devuelve la ruta temporal.
     */
    public static function buildZip(array $item): string
    {
        $source = base_path($item['path']);
        $target = tempnam(temp_path(), 'ext');

        $zip = new ZipArchive;
        if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('No se pudo crear el archivo de descarga.');
        }

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            $relative = substr($file->getPathname(), strlen($source) + 1);

            // Nada oculto (.git, .env) y sin seguir enlaces fuera de la carpeta.
            if ($file->isLink() || preg_match('#(^|/)\.#', $relative)) {
                continue;
            }

            $zip->addFile($file->getPathname(), basename($source) . '/' . $relative);
        }

        $zip->close();

        return $target;
    }
}
