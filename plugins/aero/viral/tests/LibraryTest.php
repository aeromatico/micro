<?php namespace Aero\Viral\Tests;

use Aero\Viral\Classes\Account;
use Aero\Viral\Classes\Library\Library;
use ApplicationException;
use Illuminate\Support\Facades\File;
use PluginTestCase;

class LibraryTest extends PluginTestCase
{
    protected array $made = [];

    public function tearDown(): void
    {
        foreach ($this->made as [$account, $id]) {
            Library::deleteFolder($account, $id);
        }
        parent::tearDown();
    }

    protected function folder(Account $account, string $name = 'Prueba')
    {
        // Id alto para no pisar carpetas reales en storage (la base de pruebas es aparte, el disco no).
        \DB::table('aero_viral_folders')->insert(['id' => $id = random_int(800000000, 900000000), 'account' => $account->key(), 'name' => $name]);
        $this->made[] = [$account, $id];

        return Library::folder($account, $id);
    }

    protected function png(string $name): string
    {
        $path = sys_get_temp_dir() . '/' . uniqid() . $name;
        imagepng(imagecreatetruecolor(40, 80), $path);

        return $path;
    }

    public function testFoldersAreOnlyVisibleToTheirAccount(): void
    {
        $folder = $this->folder(new Account('user', 1));

        $this->expectException(ApplicationException::class);
        Library::folder(new Account('user', 2), $folder->id);
    }

    public function testTypeComesFromContentAndRolesMustMatch(): void
    {
        $account = new Account('admin', 1);
        $folder = $this->folder($account);
        $asset = Library::import($account, $folder, $this->png('a'), 'mi logo.png');
        $this->assertSame(['image', 'png', 'logo'], [$asset->kind, $asset->ext, $asset->role]);

        $fake = sys_get_temp_dir() . '/' . uniqid();
        File::put($fake, '<?php echo 1;');
        try {
            Library::import($account, $folder, $fake, 'foto.jpg');
            $this->fail('Debió rechazar un archivo que no es imagen.');
        } catch (ApplicationException $e) {
            $this->assertStringContainsString('Formato', $e->getMessage());
        }

        $this->expectException(ApplicationException::class);
        Library::update($account, $asset->uuid, ['role' => 'music']);
    }

    public function testEachGeneratorTakesWhatItNeeds(): void
    {
        $account = new Account('user', 3);
        $folder = $this->folder($account);
        Library::import($account, $folder, $this->png('b'), 'logo.png');
        Library::import($account, $folder, $this->png('c'), 'local.png', 'product', 'nuestro local');

        $video = Library::forVideo($account, $folder->id);
        $this->assertCount(1, $video['resources']);
        $this->assertSame(['foto del producto: nuestro local'], $video['descriptions']);
        $this->assertNotNull($video['logo']);
        // Anuncios: van todas, también las que no se marcaron, con la nota de la persona.
        Library::import($account, $folder, $this->png('d'), 'tipo-con-laptop.png', null, 'quitar lo que no sirve');
        $ad = Library::forAd($account, $folder->id);
        $long = str_repeat('dejar espacio para el texto ', 10);
        $asset = \Aero\Viral\Models\Asset::where('name', 'local.png')->first();
        $this->assertSame(trim($long), Library::update($account, $asset->uuid, ['description' => $long])->description);
        $this->assertStringContainsString(trim($long), Library::forVideo($account, $folder->id)['descriptions'][0]);
        $this->assertSame(['logo', 'product', null], array_column($ad, 'role'));
        $this->assertSame('quitar lo que no sirve', $ad[2]['about']);
    }

    public function testLogoTakesAnyImageWithItsNote(): void
    {
        $account = new Account('user', 4);
        $folder = $this->folder($account);
        Library::import($account, $folder, $this->png('e'), 'dibujo.png', null, 'usar solo el pez');
        $logo = Library::forLogo($account, $folder->id);

        $this->assertSame('dibujo.png', $logo['image']->getClientOriginalName());
        $this->assertSame('usar solo el pez', $logo['about']);
    }

    public function testUnusedVideoResources(): void
    {
        $scenes = [['type' => 'photo', 'image' => 'imagen1'], ['type' => 'wall', 'images' => ['imagen10']]];
        $this->assertSame(['imagen2'], \Aero\Viral\Classes\Video\Storyboard::unused($scenes, ['imagen1', 'imagen2', 'imagen10']));
    }
}
