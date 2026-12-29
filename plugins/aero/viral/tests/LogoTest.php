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

    public function testPlanIsValidated(): void
    {
        $plan = LogoDesigner::parse(json_encode(['concepts' => ['no', ['ink' => 'red"/>', 'font' => '../x', 'colors' => ['#ff0000', 'url(x)'], 'keep_symbol' => 'si']]]), 3);

        $this->assertCount(1, $plan['concepts']);
        $this->assertSame('#1c1b1a', $plan['concepts'][0]['ink']);
        $this->assertSame('Montserrat', $plan['concepts'][0]['font']);
        $this->assertSame(['#ff0000'], $plan['concepts'][0]['colors']);
        $this->assertFalse($plan['concepts'][0]['keep_symbol']);
    }

    public function testWhiteBackgroundIsRemoved(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 2048 2048"><path d="M0 0 L2048 0 L2048 2048 L0 2048 Z" fill="rgb(255,255,255)"/><path d="M10 10h9v9z" fill="#c00"/></svg>';
        $clean = \Aero\Viral\Classes\Logo\Recraft::withoutBackground($svg);

        $this->assertStringNotContainsString('255,255,255', $clean);
        $this->assertStringContainsString('#c00', $clean);
    }

    public function testEachLayoutUsesOnlyItsPieces(): void
    {
        $symbol = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256"><circle cx="128" cy="128" r="90"/></svg>';
        $compose = [\Aero\Viral\Classes\Logo\Layout::class, 'compose'];

        $this->assertSame($symbol, $compose('icon', $symbol, null));
        $this->assertNull($compose('left', $symbol, null));
        $this->assertStringContainsString('<circle', $compose('top', $symbol, $symbol));
    }

    public function testPaletteRecolorsByLightnessAndKeepsWhite(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 9 9"><path d="M0 0h1z" fill="rgb(20,10,5)"/><path d="M1 1h1z" fill="#e07040"/><path d="M2 2h1z" fill="#ffffff"/></svg>';
        $out = \Aero\Viral\Classes\Logo\Palette::apply($svg, 'oceano');

        $this->assertStringContainsString('#0b2545', $out);
        $this->assertStringContainsString('#1c7ed6', $out);
        $this->assertStringContainsString('#ffffff', $out);
    }

    public function testDarkThemeInvertsNeutrals(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 9 9"><path d="M0 0h1z" fill="#101010"/><path d="M1 1h1z" fill="rgb(254,254,254)"/></svg>';
        $out = \Aero\Viral\Classes\Logo\Palette::apply($svg, null, 'dark');

        $this->assertStringContainsString('#f4f1ea', $out);
        $this->assertStringContainsString('#141218', $out);
        $this->assertStringContainsString('fill="#ffffff"', SvgSanitizer::mono($svg, '#000000'));
    }
}
