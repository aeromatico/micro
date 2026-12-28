<?php namespace Aero\Viral\Classes\Logo;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/** PNG con el Chrome que ya usa el render de video. */
class LogoRender
{
    public static function chrome(): string
    {
        $home = getenv('HOME') ?: '/home/www';

        return collect(File::glob($home . '/.cache/hyperframes/chrome/chrome-headless-shell/*/chrome-headless-shell-linux64/chrome-headless-shell'))->sort()->last()
            ?? throw new RuntimeException('No está instalado el navegador para dibujar los PNG.');
    }

    /** Captura una página local (sin scripts ni red) con fondo transparente. */
    public static function page(string $html, string $target, int $width, int $height): void
    {
        $file = $target . '.html';
        File::put($file, '<!doctype html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src data:; style-src \'unsafe-inline\'">'
            . '<style>html,body{margin:0;padding:0}img{display:block}</style>' . $html);
        $result = Process::timeout(60)->run([self::chrome(), '--headless', '--no-sandbox', '--disable-gpu', '--hide-scrollbars',
            '--default-background-color=00000000', "--window-size={$width},{$height}", "--screenshot={$target}", 'file://' . $file]);
        File::delete($file);
        if (!is_file($target)) {
            throw new RuntimeException('No se pudo dibujar el PNG: ' . mb_substr($result->errorOutput(), -200));
        }
    }

    public static function img(string $svg, int $width, int $height): string
    {
        return '<img width="' . $width . '" height="' . $height . '" style="object-fit:contain" src="data:image/svg+xml;base64,' . base64_encode($svg) . '">';
    }
}
