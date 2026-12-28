<?php namespace Aero\Workspaces\Tests;

use Aero\Workspaces\Classes\LandingTools;
use Aero\Workspaces\Classes\Runs;
use Aero\Workspaces\Models\Run;
use PluginTestCase;

class RunsTest extends PluginTestCase
{
    protected $autoRegister = false;

    protected function migrateCurrentPlugin()
    {
    }

    public function setUp(): void
    {
        parent::setUp();

        (require __DIR__ . '/../updates/create_runs_table.php')->up();
        (require __DIR__ . '/../../sites/updates/create_sites_releases_table.php')->up();

        \Event::listen('aero.workspaces.registerRunAreas', fn () => ['demo' => [
            'free' => 2, 'action' => 'x', 'model' => 'm', 'skill' => 's',
            'complete' => fn () => throw new \RuntimeException('mal resultado'),
        ]]);
    }

    public function tearDown(): void
    {
        LandingTools::$visitor = null;
        parent::tearDown();
    }

    public function testDosGratisYLoQueFallaNoCuenta(): void
    {
        $run = Runs::enqueue(7, 'demo', ['a' => 1]);
        $this->assertSame(1, Runs::freeLeft(7, 'demo'));

        Runs::complete(Runs::claim(['anthropic']), '/no/existe.zip');
        $this->assertSame('failed', $run->fresh()->status);
        $this->assertSame(2, Runs::freeLeft(7, 'demo'));
        $this->assertSame(2, Runs::freeLeft(8, 'demo'));
    }

    public function testUnTrabajoPorTenantYSeEntregaUnaSolaVez(): void
    {
        Runs::enqueue(7, 'demo', []);
        try {
            Runs::enqueue(7, 'demo', []);
            $this->fail('Aceptó un segundo trabajo en curso.');
        } catch (\October\Rain\Exception\ApplicationException $e) {
            $this->assertStringContainsString('en curso', $e->getMessage());
        }

        $this->assertSame(1, Run::count());
        $this->assertNotNull(Runs::claim(['anthropic']));
        $this->assertNull(Runs::claim(['anthropic']));
    }

    public function testVariosCambiosSobreUnaVersionVanAlMismoBorrador(): void
    {
        \Schema::create('aero_sites_tenants', function ($t) {
            $t->id();
            $t->string('handle')->nullable();
            $t->unsignedBigInteger('root_domain_id')->nullable();
            $t->timestamp('deleted_at')->nullable();
        });
        \Schema::create('aero_sites_domains', function ($t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->string('domain');
            $t->boolean('is_primary')->default(false);
        });
        \DB::table('aero_sites_tenants')->insert(['id' => 7, 'handle' => 'demo']);
        \DB::table('aero_sites_domains')->insert(['tenant_id' => 7, 'domain' => 'demo.test', 'is_primary' => 1]);

        $base = \Aero\Sites\Models\Release::create(['tenant_id' => 7, 'source' => 'upload', 'status' => 'published', 'key' => 'k']);
        \File::makeDirectory($base->directory(), 0755, true, true);
        file_put_contents($base->file('index.html'), '<p>uno dos</p>');

        LandingTools::$visitor = fn () => 200;
        $first = LandingTools::update(['version_id' => $base->id, 'file' => 'index.html', 'find' => 'uno', 'replace' => '1'], 7);
        $second = LandingTools::update(['version_id' => $base->id, 'file' => 'index.html', 'find' => 'dos', 'replace' => '2'], 7);
        $draft = \Aero\Sites\Models\Release::find($second['version_id']);

        $this->assertSame($first['version_id'], $second['version_id']);
        $this->assertSame('<p>1 2</p>', file_get_contents($draft->file('index.html')));
        $this->assertSame('<p>uno dos</p>', file_get_contents($base->file('index.html')));

        // «Publicado» no es «se ve»: la herramienta abre la página y lo dice.
        LandingTools::$visitor = fn () => 404;
        $hidden = LandingTools::publish(['version_id' => $draft->id, 'confirm' => true], 7);
        $this->assertTrue($hidden['published']);
        $this->assertFalse($hidden['opens']);
        $this->assertStringContainsString('404', $hidden['warning']);

        LandingTools::$visitor = fn () => 200;
        $this->assertTrue(LandingTools::publish(['version_id' => $draft->id, 'confirm' => true], 7)['opens']);

        // Notas para el dueño: no salen al público salvo que la persona lo pida.
        file_put_contents($draft->file('index.html'), '<p>Reemplázalos antes de publicar</p>');
        $this->assertFalse(LandingTools::publish(['version_id' => $draft->id, 'confirm' => true], 7)['published']);
        $this->assertTrue(LandingTools::publish(['version_id' => $draft->id, 'confirm' => true, 'keep_notes' => true], 7)['published']);

        $draft->delete();
        $base->delete();
    }

    public function testElAgenteNoLanzaUnaPortadaSinEjecutor(): void
    {
        \Schema::create('aero_sites_tenants', function ($t) {
            $t->id();
            $t->string('name')->nullable();
            $t->unsignedBigInteger('root_domain_id')->nullable();
            $t->timestamp('deleted_at')->nullable();
        });
        \DB::table('aero_sites_tenants')->insert(['id' => 7, 'name' => 'Demo']);
        \Cache::forget('aero.workspaces.runner_seen');

        $result = LandingTools::generate(['about' => 'Parrilla familiar en el centro', 'goal' => 'reservar', 'mode' => 'normal', 'confirm' => true], 7);

        $this->assertArrayHasKey('error', $result);
        $this->assertSame(0, Run::count());
    }

    public function testElEjecutorSoloTomaLoQuePuedeAtender(): void
    {
        Run::create(['tenant_id' => 7, 'area' => 'demo', 'status' => 'pending', 'model' => 'deepseek-flash']);

        $this->assertNull(Runs::claim(['anthropic']));
        $this->assertNotNull(Runs::claim(['deepseek']));
    }

    public function testElAgenteNoVeLaPortadaDeOtroTenant(): void
    {
        $other = \Aero\Sites\Models\Release::create(['tenant_id' => 9, 'source' => 'ai', 'status' => 'published', 'key' => 'k']);

        $this->assertArrayHasKey('error', LandingTools::read(['version_id' => $other->id, 'file' => 'index.html'], 7));
        $this->assertArrayHasKey('error', LandingTools::update(['version_id' => $other->id, 'file' => 'index.html', 'find' => 'a', 'replace' => 'b'], 7));
        $this->assertArrayHasKey('error', LandingTools::publish(['version_id' => $other->id, 'confirm' => true], 7));
    }
}
