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

    public function testEmptyPlanFails(): void
    {
        $this->expectException(RuntimeException::class);
        AdDesigner::parse('nada', ['sticky']);
    }
}
