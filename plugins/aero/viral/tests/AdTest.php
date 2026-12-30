<?php namespace Aero\Viral\Tests;

use Aero\Viral\Classes\Ads\AdDesigner;
use Aero\Viral\Classes\Ads\Formats;
use PluginTestCase;
use RuntimeException;

class AdTest extends PluginTestCase
{
    public function testEveryFormatHasItsSkillTemplate(): void
    {
        foreach (array_keys(Formats::ALL) as $key) {
            $this->assertStringContainsString('**Template prompt', Formats::template($key), $key);
        }
    }

    public function testWithoutPhotoNoFormatNeedsOne(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $picked = Formats::pick(null, false);
            $this->assertCount(3, array_unique($picked));
            foreach ($picked as $key) {
                $this->assertFalse(Formats::ALL[$key][3]);
            }
        }
        $this->assertSame(['receipt', 'receipt', 'receipt'], Formats::pick('receipt', false));
    }

    public function testPlanIsValidated(): void
    {
        $plan = AdDesigner::parse('```json' . json_encode(['ads' => ['no', ['title' => '<b>x</b>', 'prompt' => 'p', 'format' => 'otro'], ['prompt' => '']]]) . '```', ['sticky', 'receipt', 'flow']);

        $this->assertCount(1, $plan);
        $this->assertSame('receipt', $plan[0]['format']);
        $this->assertSame('x', $plan[0]['title']);
    }

    public function testUnmarkedImagesTakeTheRoleTheDirectorSaw(): void
    {
        $images = [['role' => null, 'about' => ''], ['role' => null, 'about' => 'usarlo'], ['role' => 'product', 'about' => ''], ['role' => null, 'about' => '']];

        $this->assertSame(['logo', 'photo', 'product', 'photo'], AdDesigner::roles('{"imagenes":["Logo de Host, arriba","reference","logo","music"]}', $images));
        $this->assertSame(['photo', 'photo', 'product', 'photo'], AdDesigner::roles('nada', $images));
        $this->assertSame(['', 'Erase the sketch', ''], AdDesigner::cleanups('{"limpiar":["Erase the box","Erase the sketch",""]}', ['logo', 'photo', 'product']));
        $guard = AdDesigner::guard([['role' => 'logo', 'about' => ''], ['role' => 'photo', 'about' => 'usarlo']]);
        $this->assertStringContainsString('Attached image 2 is the user', $guard);
        $this->assertStringContainsString('«usarlo»', $guard);
    }

    public function testReviewFindsWhatIsMissing(): void
    {
        $config = ['contact' => '59175669697 boliviahost.com'];
        $refs = [['role' => 'logo', 'about' => ''], ['role' => 'photo', 'about' => 'quitar bocetos'], ['role' => 'reference', 'about' => '']];
        $good = json_encode(['recursos' => [1, 2], 'contacto' => '591 75669697 · BoliviaHost.com', 'notas' => [], 'inventado' => []]);
        $bad = json_encode(['recursos' => [1], 'contacto' => '59175669997 boliviahost.com', 'notas' => ['Erase the line sketch'], 'inventado' => ['Garantía de 10 años']]);

        $this->assertSame([], AdDesigner::problems($good, $config, $refs));
        $problems = AdDesigner::problems($bad, $config, $refs);
        $this->assertCount(4, $problems);
        $this->assertStringContainsString('Attached image 3 is missing', $problems[0]);
        $this->assertStringContainsString('59175669697 boliviahost.com', $problems[1]);
        $this->assertSame([], AdDesigner::problems('nada', $config, $refs), 'Sin respuesta del revisor se entrega igual.');
    }

    public function testEmptyPlanFails(): void
    {
        $this->expectException(RuntimeException::class);
        AdDesigner::parse('nada', ['sticky']);
    }
}
