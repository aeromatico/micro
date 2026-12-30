<?php namespace Aero\Viral\Tests;

use Aero\Viral\Classes\Mia\Form;
use Aero\Viral\Classes\Mia\Guide;
use Aero\Viral\Classes\Mia\Mia;
use Aero\Viral\Models\MiaSession;
use Illuminate\Support\Facades\File;
use PluginTestCase;

class MiaTest extends PluginTestCase
{
    protected function fields(): array
    {
        return Form::clean([
            ['key' => 'preset', 'label' => 'Estilo', 'type' => 'opciones', 'value' => 'Pizarra', 'options' => ['Pizarra', 'Chat']],
            ['key' => 'script', 'label' => 'Guion', 'type' => 'texto', 'value' => '', 'max' => 1500, 'required' => true],
            ['key' => 'brand_name', 'label' => 'Marca', 'type' => 'texto', 'value' => '', 'max' => 14],
            ['key' => 'accent', 'label' => 'Color', 'type' => 'color', 'value' => '#000000'],
            ['key' => 'malo<script>', 'label' => 'x'], 'basura',
        ]);
    }

    /** Todo generador debe tener a Mia y su manual: así aprende los nuevos. */
    public function testEveryGeneratorPageHasMiaWithItsManual(): void
    {
        $areas = Guide::areas();
        $found = 0;
        foreach (File::glob(base_path('themes/viral/pages/*.htm')) as $page) {
            $html = File::get($page);
            if (str_contains($html, 'vl-generate') || str_contains($html, "partial 'mia'")) {
                $found++;
                $this->assertStringContainsString("{% partial 'mia'", $html, basename($page) . ': falta el partial de Mia.');
                $this->assertSame(1, preg_match('/^\[viralMia\]\narea = "(\w+)"/m', $html, $m), basename($page) . ': falta [viralMia] con su área.');
                $this->assertArrayHasKey($m[1], $areas, basename($page) . ": falta mia/{$m[1]}.md.");
            }
        }
        $this->assertGreaterThanOrEqual(5, $found);
        // En las páginas sin formulario la pone el layout, flotante.
        $this->assertStringContainsString("{% partial 'mia' only=true %}", File::get(base_path('themes/viral/layouts/main.htm')));
        $this->assertArrayHasKey('sitio', $areas);
        foreach ($areas as $key => $area) {
            $this->assertNotEmpty($area['nombre'], $key);
            $this->assertNotEmpty($area['saludo'], $key);
            $this->assertNotEmpty($area['atajos'], $key);
            $area['modo'] === 'orquestador' && $this->assertStringContainsString(':::bosquejo', $area['manual'], $key);
        }
        $this->assertStringContainsString('Lo único que puede verse', Guide::system());
    }

    public function testOnlyWhatFitsTheFormIsProposed(): void
    {
        $this->assertSame(['preset', 'script', 'brand_name', 'accent'], array_keys($this->fields()));
        $out = Mia::parse("Hola\n<<<DATOS>>>\n{\"titulo\":\"T\",\"campos\":{\"preset\":\"chat\",\"script\":\"Uno.\nDos.\",\"brand_name\":\"Salteñas Doña Rosa\",\"accent\":\"rojo\",\"otro\":\"x\"},\"opciones\":[\"Sí\",\"Sí\",3]}", $this->fields());

        $this->assertSame('Hola', $out['content']);
        $this->assertSame(['preset' => 'Chat', 'script' => "Uno.\nDos."], array_column($out['fields'], 'value', 'key'));
        $this->assertSame(['Sí'], $out['options']);
        $this->assertSame([], Mia::parse('Sin datos', $this->fields())['fields']);
    }

    public function testHiddenDataNeverShowsWhileWriting(): void
    {
        foreach (['Hola', "Hola\n<", "Hola\n<<", "Hola\n<<<DAT", "Hola\n<<<DATOS>>>\n{\"campos\""] as $partial) {
            $this->assertSame('Hola', Mia::visible($partial));
        }
    }

    public function testTheSketchAppearsOnceAndBoxed(): void
    {
        $sketch = "### Título\n1. **Gancho**\n   - **Se ve:** algo";
        $twice = Mia::parse("{$sketch}\n\n¿Seguimos?\n\n:::bosquejo\n{$sketch}\n:::", [])['content'];
        $this->assertSame(1, substr_count($twice, 'Se ve:'));
        $this->assertStringContainsString('¿Seguimos?', $twice);
        $loose = Mia::parse("Va así:\n{$sketch}\n\n¿Seguimos?", [])['content'];
        $this->assertStringContainsString("Va así:\n:::bosquejo\n### Título", $loose);
        $this->assertStringContainsString("algo\n:::\n", $loose);
    }

    public function testProjectsBelongToWhoStartedThem(): void
    {
        $make = static function (string $owner) {
            $s = new MiaSession;
            $s->uuid = (string) \Str::uuid();
            $s->owner = $owner;
            $s->area = 'videos';
            $s->messages = [];
            $s->save();

            return $s;
        };
        $mine = $make(Mia::owner());
        $other = $make('guest:otra-persona');

        $this->assertSame($mine->id, Mia::find($mine->uuid)->id);
        $this->assertCount(1, Mia::recent('videos'));

        // Al entrar a la cuenta, lo conversado sin cuenta pasa a ella.
        $user = new \RainLab\User\Models\User;
        $user->first_name = 'Ana';
        $user->email = $user->username = 'ana@example.com';
        $user->password = $user->password_confirmation = 'secreta123';
        $user->activated_at = now();
        $user->save();
        \Auth::login($user);
        $this->assertSame('user:' . $user->id, Mia::owner());
        $this->assertSame($mine->id, Mia::find($mine->uuid)->id);
        MiaSession::where('id', $other->id)->update(['updated_at' => now()->subDays(31)]);
        $this->assertSame(1, Mia::purge());
        $this->expectException(\ApplicationException::class);
        Mia::find($other->uuid);
    }
}
