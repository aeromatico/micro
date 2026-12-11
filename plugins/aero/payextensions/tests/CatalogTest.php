<?php namespace Aero\PayExtensions\Tests;

use Aero\PayExtensions\Classes\Catalog;
use PluginTestCase;
use ZipArchive;

class CatalogTest extends PluginTestCase
{
    protected $autoRegister = false;

    protected function migrateCurrentPlugin()
    {
    }

    public function testSoloEstanDisponiblesLosPublicados(): void
    {
        $available = array_keys(array_filter(Catalog::all(), [Catalog::class, 'isAvailable']));

        $this->assertSame(['wordpress', 'prestashop'], $available);
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', Catalog::version(Catalog::find('wordpress')));
        $this->assertNull(Catalog::find('../../etc'));
    }

    public function testElModuloDePrestashopSeEmpaquetaComoAeropay(): void
    {
        $item = Catalog::find('prestashop');
        $path = Catalog::buildZip($item);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        // PrestaShop exige que la carpeta se llame igual que el módulo.
        $this->assertNotFalse($zip->locateName('aeropay/aeropay.php'));
        $this->assertStringContainsString("\$this->version = '" . Catalog::version($item) . "'", $zip->getFromName('aeropay/aeropay.php'));
        $zip->close();
        unlink($path);
    }

    public function testElZipTraeElPluginDentroDeSuCarpeta(): void
    {
        $path = Catalog::buildZip(Catalog::find('wordpress'));

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $this->assertNotFalse($zip->locateName('aero-pay-woocommerce/aero-pay-woocommerce.php'));
        $this->assertNotFalse($zip->locateName('aero-pay-woocommerce/includes/class-aero-pay-blocks.php'));

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $this->assertStringStartsWith('aero-pay-woocommerce/', $zip->getNameIndex($i));
        }

        $zip->close();
        unlink($path);
    }
}
