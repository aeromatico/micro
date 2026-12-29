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
        $this->assertSame('local.png', Library::forAd($account, $folder->id)['photo']->getClientOriginalName());
    }
}
