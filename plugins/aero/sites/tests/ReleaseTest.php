<?php namespace Aero\Sites\Tests;

use Aero\Sites\Classes\Releases\ReleaseRenderer;
use Aero\Sites\Classes\Releases\ReleaseStore;
use Aero\Sites\Classes\Releases\ReleaseValidator;
use Aero\Sites\Http\Middleware\RedirectTenantBackend;
use Aero\Sites\Models\Release;
use Illuminate\Http\Request;
use PluginTestCase;

class ReleaseTest extends PluginTestCase
{
    protected $autoRegister = false;

    protected function migrateCurrentPlugin()
    {
    }

    public function setUp(): void
    {
        parent::setUp();

        \Schema::create('aero_sites_root_domains', function ($t) {
            $t->id();
            $t->string('domain');
            $t->boolean('is_active')->default(true);
            $t->integer('sort_order')->default(0);
            $t->timestamps();
        });
        \Schema::create('aero_sites_tenants', function ($t) {
            $t->id();
            $t->string('handle')->nullable();
            $t->string('status')->default('active');
            $t->timestamp('deleted_at')->nullable();
            $t->timestamps();
        });
        \Schema::create('aero_sites_domains', function ($t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->string('domain');
            $t->boolean('is_primary')->default(false);
            $t->timestamps();
        });

        \DB::table('aero_sites_root_domains')->insert(['domain' => 'market.test']);
        \DB::table('aero_sites_tenants')->insert([['id' => 1, 'handle' => 'master'], ['id' => 2, 'handle' => 'parrilla']]);
        \DB::table('aero_sites_domains')->insert(['tenant_id' => 2, 'domain' => 'labrasa.test']);

        config(['app.url' => 'https://panel.market.test', 'backend.uri' => '/backend']);
    }

    protected function hit(string $url, string $method = 'GET')
    {
        return (new RedirectTenantBackend)->handle(Request::create($url, $method), fn () => response('ok'));
    }

    public function testElPanelNoSeSirveEnDominiosDeTenant(): void
    {
        foreach (['https://parrilla.market.test/backend/aero/sites/pages?x=1', 'https://labrasa.test/backend'] as $url) {
            $location = $this->hit($url)->headers->get('Location');
            $this->assertStringStartsWith('https://panel.market.test/backend', $location);
            $this->assertStringContainsString('tenant=parrilla', $location);
        }

        $this->assertSame(403, $this->hit('https://parrilla.market.test/backend', 'POST')->getStatusCode());
    }

    public function testMasterPanelYSitioPublicoSiguenIgual(): void
    {
        foreach (['https://master.market.test/backend', 'https://panel.market.test/backend', 'https://market.test/backend', 'https://parrilla.market.test/', 'https://parrilla.market.test/backend-ayuda'] as $url) {
            $this->assertSame('ok', $this->hit($url)->getContent(), $url);
        }
    }

    protected function site(array $files): string
    {
        $dir = storage_path('app/test_release_' . uniqid());
        foreach ($files as $name => $content) {
            \File::makeDirectory(dirname($dir . '/' . $name), 0755, true, true);
            file_put_contents($dir . '/' . $name, $content);
        }
        $this->beforeApplicationDestroyed(fn () => \File::deleteDirectory($dir));

        return $dir;
    }

    public function testElContratoEsObligatorioParaLaIaYAvisoParaLoSubido(): void
    {
        $dir = $this->site(['index.html' => '<meta name="viewport" content="x"><script src="https://cdn.example/x.js"></script>']);

        $this->assertCount(2, ReleaseValidator::inspect($dir, 'ai')['errors']);
        $upload = ReleaseValidator::inspect($dir, 'upload');
        $this->assertSame([], $upload['errors']);
        $this->assertCount(2, $upload['warnings']);
    }

    public function testNadaPuedeApuntarAlPanel(): void
    {
        foreach (['<a href="/backend">x</a>', '<script>fetch("https://panel.market.test/backend/x")</script>'] as $html) {
            $this->assertNotEmpty(ReleaseValidator::inspect($this->site(['index.html' => $html]), 'upload')['errors'], $html);
        }
    }

    public function testSoloEntranArchivosConocidosYSinSalirDeLaCarpeta(): void
    {
        $this->assertTrue(ReleaseStore::accepts('img/foto.webp'));
        foreach (['x.php', '../x.html', '/etc/x.html', '.env', 'a/.git/x.txt', '__MACOSX/x.html', 'a.html.phar'] as $bad) {
            $this->assertFalse(ReleaseStore::accepts($bad), $bad);
        }
    }

    public function testLasRutasRelativasApuntanALaVersionYLasDemasQuedan(): void
    {
        $release = new Release(['tenant_id' => 2, 'key' => 'abc']);
        $release->id = 5;

        $html = ReleaseRenderer::rewriteUrls(
            '<link href="css/a.css"><img src="./img/b.png" srcset="c.png 1x, d.png 2x"><a href="#x">x</a><a href="/tienda">t</a>'
            . '<a href="https://wa.me/1">w</a><a href="index.html#y">y</a><div style="background:url(\'e.jpg\')"></div>',
            $release
        );

        foreach (['href="/_sitio/5/abc/css/a.css"', 'src="/_sitio/5/abc/img/b.png"', '/_sitio/5/abc/c.png 1x, /_sitio/5/abc/d.png 2x',
            'href="#x"', 'href="/tienda"', 'href="https://wa.me/1"', 'href="/#y"', "url('/_sitio/5/abc/e.jpg')"] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
    }

    /** Un sitio sin página de inicio en el editor respondía 404 y tapaba su portada publicada. */
    public function testSinPaginaDeInicioLaPortadaNoDa404(): void
    {
        \Schema::create('aero_sites_pages', function ($t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->string('slug')->nullable();
            $t->integer('sort_order')->default(0);
            $t->boolean('is_published')->default(false);
            $t->timestamp('deleted_at')->nullable();
            $t->timestamps();
        });

        $controller = new class {
            public array $ran = [];
            public function run($url) { return $this->ran[] = $url; }
        };
        $visit = function (string $slug) use ($controller) {
            $component = new class extends \Aero\Sites\Components\PageDetail {
                public function __construct() {}
                public function use($controller, $slug) { $this->controller = $controller; $this->properties = ['slug' => $slug]; return $this; }
                public function property($name, $default = null) { return $this->properties[$name] ?? $default; }
            };
            $this->app->instance('request', Request::create('https://labrasa.test/' . $slug));

            return $component->use($controller, $slug)->onRun();
        };

        $this->assertNull($visit(''));
        $this->assertSame([], $controller->ran);

        $visit('no-existe');
        $this->assertSame(['404'], $controller->ran);
    }

    public function testDetectaNotasInternasALaVista(): void
    {
        $html = '<!-- antes de publicar --><style>.antes{}</style><p><b>Ejemplo:</b> reemplázalos antes de publicar.</p><p>Escríbenos para pedir tu cupón de ejemplo.</p>';

        $this->assertSame(['Ejemplo: reemplázalos antes de publicar.'], ReleaseValidator::ownerNotes($html));
        $this->assertSame([], ReleaseValidator::ownerNotes('<p>Reemplazamos tu hosting sin cortes.</p>'));
    }
}
