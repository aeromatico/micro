<?php namespace Aero\Viral\Classes\Logo;

/** Las cuatro disposiciones: se componen aquí a partir del símbolo y del nombre ya dibujados. */
class Layout
{
    /** clave => [etiqueta, archivo en el kit] */
    public const ALL = [
        'left' => ['Icono a la izquierda', 'horizontal'],
        'top'  => ['Icono arriba', 'vertical'],
        'icon' => ['Solo icono', 'icono'],
        'text' => ['Solo texto', 'texto'],
    ];

    public static function key($value): string
    {
        return isset(self::ALL[(string) $value]) ? (string) $value : 'left';
    }

    public static function needsSymbol(string $layout): bool
    {
        return $layout !== 'text';
    }

    public static function needsWordmark(string $layout): bool
    {
        return $layout !== 'icon';
    }

    /** null si al concepto le falta una pieza para esa disposición. */
    public static function compose(string $layout, ?string $symbol, ?string $wordmark): ?string
    {
        if ($layout === 'icon') {
            return $symbol;
        }
        if (!$wordmark || ($layout !== 'text' && !$symbol)) {
            return null;
        }
        [$w, $h] = self::size($wordmark);
        $ratio = $w / $h;

        if ($layout === 'text') {
            $width = (int) round(150 * $ratio);

            return self::canvas($width + 56, 206, self::place($wordmark, 28, 28, $width, 150));
        }
        if ($layout === 'top') {
            $tw = (int) round(min(440, 100 * $ratio));
            $th = (int) round($tw / $ratio);
            $width = max(320, $tw + 56);

            return self::canvas($width, 28 + 220 + 26 + $th + 28, self::place($symbol, ($width - 220) / 2, 28, 220, 220) . self::place($wordmark, ($width - $tw) / 2, 274, $tw, $th));
        }
        $tw = (int) round(min(900, 120 * $ratio));
        $th = (int) round($tw / $ratio);

        return self::canvas(260 + $tw + 28, 256, self::place($symbol, 28, 28, 200, 200) . self::place($wordmark, 260, (256 - $th) / 2, $tw, $th));
    }

    /** @return array{0:float,1:float} ancho y alto del viewBox */
    protected static function size(string $svg): array
    {
        preg_match('/viewBox="([^"]+)"/', $svg, $m);
        $box = preg_split('/[\s,]+/', trim($m[1] ?? '0 0 1 1'));

        return [max(1, (float) ($box[2] ?? 1)), max(1, (float) ($box[3] ?? 1))];
    }

    protected static function place(string $svg, float $x, float $y, float $width, float $height): string
    {
        if (!preg_match('/^<svg xmlns="[^"]+"([^>]*)>(.*)<\/svg>$/s', $svg, $m)) {
            return '';
        }

        return '<svg x="' . $x . '" y="' . $y . '" width="' . $width . '" height="' . $height . '"' . $m[1] . '>' . $m[2] . '</svg>';
    }

    protected static function canvas(int $width, int $height, string $body): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $width . ' ' . $height . '">' . $body . '</svg>';
    }
}
