<?php namespace Aero\Chat\Tests;

use Aero\Chat\Http\Controllers\QuickReplyController;
use Aero\Crm\Models\QuickReply;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PluginTestCase;

/** Gestionar respuestas desde el chat: por línea, solo del propio negocio y con el permiso del panel. */
class QuickReplyTest extends PluginTestCase
{
    protected $autoRegister = false;

    protected function migrateCurrentPlugin()
    {
    }

    public function setUp(): void
    {
        parent::setUp();

        \Schema::create('aero_sites_tenants', fn ($t) => $t->id());
        DB::table('aero_sites_tenants')->insert([['id' => 1], ['id' => 2]]);
        \Schema::create('aero_hello_profiles', function ($t) {
            $t->id(); $t->unsignedBigInteger('tenant_id')->nullable();
        });
        \Schema::create('aero_hello_accounts', function ($t) {
            $t->id(); $t->unsignedBigInteger('tenant_id')->nullable(); $t->unsignedBigInteger('profile_id')->nullable(); $t->string('label')->nullable();
        });
        DB::table('aero_hello_accounts')->insert([['id' => 10, 'tenant_id' => 1], ['id' => 11, 'tenant_id' => 1], ['id' => 20, 'tenant_id' => 2]]);
        \Schema::create('aero_crm_quick_replies', function ($t) {
            $t->id(); $t->unsignedBigInteger('tenant_id')->nullable(); $t->string('area'); $t->string('kind')->default('text'); $t->string('title'); $t->string('shortcut');
            $t->text('body'); $t->json('config')->nullable(); $t->integer('sort_order')->default(10); $t->integer('uses_count')->default(0); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        \Schema::create('aero_crm_quick_reply_account', function ($t) {
            $t->unsignedBigInteger('quick_reply_id'); $t->unsignedBigInteger('account_id');
        });
    }

    protected function hit(string $method, array $input, ?int $id = null, int $tenant = 1, bool $allowed = true): array
    {
        $request = Request::create('/', 'POST', $input);
        $request->attributes->set('tenant_id', $tenant);
        $request->attributes->set('chat_user', new class($allowed) {
            public function __construct(protected bool $allowed)
            {
            }

            public function hasAccess($permission): bool
            {
                return $this->allowed && $permission === 'aero.crm.manage_quick_replies';
            }
        });

        try {
            $response = $method === 'manage' ? (new QuickReplyController)->manage($request) : (new QuickReplyController)->$method($request, $id);
        } catch (HttpResponseException $e) {
            $response = $e->getResponse();
        }

        return [$response->getStatusCode(), $response->getData(true)];
    }

    protected function make(array $over = [], int $tenant = 1): array
    {
        return $this->hit('save', $over + ['account_id' => 10, 'shortcut' => '/Precios', 'body' => 'Desde Bs 50', 'scope' => 'line'], null, $tenant);
    }

    protected function shortcuts(int $account): array
    {
        return array_column($this->hit('manage', ['account_id' => $account])[1]['data'], 'shortcut');
    }

    public function testCreaSoloParaEsaLinea(): void
    {
        [$status, $body] = $this->make();

        $this->assertSame(200, $status);
        $this->assertSame(['precios', 'precios', 1], [$body['data']['shortcut'], $body['data']['title'], $body['data']['lines']]);
        $this->assertSame(['precios'], $this->shortcuts(10));
        $this->assertSame([], $this->shortcuts(11));
    }

    public function testEditarCambiaElAlcanceSoloSiSePide(): void
    {
        $id = $this->make(['scope' => 'all'])[1]['data']['id'];
        $this->assertSame(['precios'], $this->shortcuts(11));

        $data = $this->hit('save', ['account_id' => 10, 'shortcut' => 'precios', 'body' => 'Desde Bs 60', 'scope' => 'keep', 'is_active' => false], $id)[1]['data'];
        $this->assertSame([0, false, 'Desde Bs 60'], [$data['lines'], $data['is_active'], $data['body']]);

        $this->hit('save', ['account_id' => 10, 'shortcut' => 'precios', 'body' => 'x', 'scope' => 'line'], $id);
        $this->assertSame([], $this->shortcuts(11));

        // Desde una línea donde no aparece no se puede tocar.
        $this->assertSame(404, $this->hit('save', ['account_id' => 11, 'shortcut' => 'precios', 'body' => 'y', 'scope' => 'all'], $id)[0]);
        $this->assertSame(404, $this->hit('delete', ['account_id' => 11], $id)[0]);
        $this->assertSame(200, $this->hit('delete', ['account_id' => 10], $id)[0]);
        $this->assertSame([0, 0], [QuickReply::count(), DB::table('aero_crm_quick_reply_account')->count()]);
    }

    public function testNoTocaOtroNegocioNiPasaSinPermiso(): void
    {
        $id = $this->make(['scope' => 'all'])[1]['data']['id'];

        $this->assertSame(404, $this->hit('manage', ['account_id' => 20])[0], 'línea de otro negocio');
        $this->assertSame(404, $this->hit('save', ['account_id' => 20, 'shortcut' => 'x', 'body' => 'x', 'scope' => 'all'], $id, 2)[0], 'respuesta de otro negocio');
        $this->assertSame(404, $this->hit('delete', ['account_id' => 20], $id, 2)[0]);
        foreach (['manage' => null, 'save' => $id, 'delete' => $id] as $method => $target) {
            $this->assertSame(403, $this->hit($method, ['account_id' => 10, 'shortcut' => 'x', 'body' => 'x', 'scope' => 'all'], $target, 1, false)[0], $method);
        }
        $this->assertSame('Desde Bs 50', QuickReply::find($id)->body);
    }

    public function testExplicaLosErrores(): void
    {
        $this->make();

        [$status, $body] = $this->make(['account_id' => 11]);
        $this->assertSame(422, $status);
        $this->assertStringContainsString('otra línea', $body['message']);
        $this->assertSame(422, $this->make(['shortcut' => 'otro', 'body' => '  '])[0]);
        $this->assertSame(422, $this->make(['shortcut' => 'con espacios'])[0]);
        $this->assertSame(422, $this->make(['shortcut' => 'otro', 'scope' => 'x'])[0]);
        $this->assertSame(1, QuickReply::count());
    }

    public function testConservaLosBotonesAlEditarElTexto(): void
    {
        DB::table('aero_crm_quick_replies')->insert(['id' => 5, 'tenant_id' => 1, 'area' => 'general', 'kind' => 'cta_url', 'title' => 'Web', 'shortcut' => 'web', 'body' => 'Mira', 'config' => json_encode(['cta_text' => 'Abrir', 'cta_url' => 'https://market.com.bo'])]);

        $data = $this->hit('save', ['account_id' => 10, 'shortcut' => 'web', 'title' => 'Web', 'body' => 'Mira aquí', 'scope' => 'keep'], 5)[1]['data'];

        $this->assertSame(['Mira aquí', 'cta_url'], [$data['body'], $data['kind']]);
        $this->assertSame('Abrir', QuickReply::find(5)->config['cta_text']);
    }
}
