<?php namespace Aero\Viral\Tests;

use Aero\Viral\Classes\Logo\LogoDesigner;
use Aero\Viral\Classes\Logo\SvgSanitizer;
use PluginTestCase;
use RuntimeException;

class LogoTest extends PluginTestCase
{
    public function testSanitizerKeepsOnlyDrawing(): void
    {
        $out = SvgSanitizer::clean('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256" onload="x()"><script>alert(1)</script>'
            . '<image href="https://evil.test/a.png"/><foreignObject><div/></foreignObject><style>*{}</style><a href="javascript:x"><path d="M0 0"/></a>'
            . '<path d="M1 1h9" fill="url(https://evil.test/#a)" stroke="#000" onclick="x()"/><circle r="5" fill="url(#g)"/></svg>');

        $this->assertDoesNotMatchRegularExpression('/script|onload|onclick|image|foreignObject|style|javascript|evil|<a /i', $out);
        $this->assertStringContainsString('d="M1 1h9"', $out);
        $this->assertStringContainsString('url(#g)', $out);
    }

    public function testRejectsEntities(): void
    {
        $this->expectException(RuntimeException::class);
        SvgSanitizer::clean('<!DOCTYPE svg [<!ENTITY a "b">]><svg viewBox="0 0 1 1">&a;</svg>');
    }

    public function testInvalidConceptsAreDropped(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256"><path d="M0 0h9v9z" fill="#c00"/></svg>';
        $result = LogoDesigner::parse(json_encode(['concepts' => [['symbol' => 'no', 'lockup' => $svg], ['name' => 'A', 'symbol' => $svg, 'lockup' => $svg]]]), 3);

        $this->assertCount(1, $result['concepts']);
        $this->assertStringContainsString('fill="#000000"', SvgSanitizer::mono($svg, '#000000'));
    }

    public function testNormalModeWritesTheNameItself(): void
    {
        $this->assertTrue(\Aero\Viral\Classes\Logo\Lettering::supports('Illimani Café Ñandú 24'));
        $this->assertFalse(\Aero\Viral\Classes\Logo\Lettering::supports('日本'));

        $symbol = '<svg viewBox="0 0 256 256"><circle cx="128" cy="128" r="90" fill="#c00"/></svg>';
        $result = LogoDesigner::parse(json_encode(['concepts' => [['symbol' => $symbol, 'ink' => 'red"/>']]]), 3, 'Café');

        $this->assertStringContainsString('stroke="#1c1b1a"', $result['concepts'][0]['lockup']);
        $this->assertStringContainsString('<circle', SvgSanitizer::clean($result['concepts'][0]['lockup']));
    }
}
