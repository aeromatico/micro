<?php namespace Aero\Viral\Classes\Logo;

/**
 * Alfabeto geométrico propio, de trazo uniforme, para componer el nombre en el modo normal:
 * el modelo barato no sabe dibujar letras y aquí el nombre sale siempre bien escrito.
 * Línea base en y=0; minúsculas hasta -100, mayúsculas y ascendentes hasta -144.
 */
class Lettering
{
    protected const O = 'M0 -50A50 50 0 1 0 100 -50A50 50 0 1 0 0 -50';
    protected const CAP_O = 'M0 -72A72 72 0 1 0 144 -72A72 72 0 1 0 0 -72';

    /** carácter => [ancho, trazado] */
    protected static function glyphs(): array
    {
        return [
            'a' => [100, self::O . 'M100 -100V0'], 'b' => [100, 'M0 -144V0' . self::O], 'c' => [86, 'M85 -85A50 50 0 1 0 85 -15'],
            'd' => [100, self::O . 'M100 -144V0'], 'e' => [100, 'M0 -50H100A50 50 0 1 0 85 -15'], 'f' => [60, 'M60 -144A30 30 0 0 0 30 -114V0M0 -100H60'],
            'g' => [100, self::O . 'M100 -100V5A45 42 0 0 1 20 34'], 'h' => [80, 'M0 -144V0M0 -60A40 40 0 0 1 80 -60V0'], 'i' => [0, 'M0 -100V0M0 -136V-135'],
            'j' => [34, 'M34 -100V22A26 26 0 0 1 0 45M34 -136V-135'], 'k' => [75, 'M0 -144V0M68 -100L0 -42M24 -62L75 0'], 'l' => [0, 'M0 -144V0'],
            'm' => [144, 'M0 -100V0M0 -64A36 36 0 0 1 72 -64V0M72 -64A36 36 0 0 1 144 -64V0'], 'n' => [80, 'M0 -100V0M0 -60A40 40 0 0 1 80 -60V0'],
            'o' => [100, self::O], 'p' => [100, 'M0 -100V46' . self::O], 'q' => [100, self::O . 'M100 -100V46'], 'r' => [56, 'M0 -100V0M0 -52A48 48 0 0 1 56 -98'],
            's' => [70, 'M64 -86C50 -106 4 -104 4 -76C4 -50 70 -56 70 -27C70 4 16 8 0 -14'], 't' => [58, 'M24 -132V-30A30 30 0 0 0 56 0M0 -100H54'],
            'u' => [80, 'M0 -100V-40A40 40 0 0 0 80 -40M80 -100V0'], 'v' => [84, 'M0 -100L42 0L84 -100'], 'w' => [128, 'M0 -100L32 0L64 -100L96 0L128 -100'],
            'x' => [78, 'M0 -100L78 0M78 -100L0 0'], 'y' => [84, 'M0 -100L43 0M84 -100L23 46'], 'z' => [76, 'M0 -100H76L0 0H76'],
            'A' => [110, 'M0 0L55 -144L110 0M21 -50H89'], 'B' => [86, 'M0 0V-144H45A35 35 0 0 1 45 -74H0M45 -74A37 37 0 0 1 45 0H0'],
            'C' => [124, 'M123 -123A72 72 0 1 0 123 -21'], 'D' => [112, 'M0 0V-144H40A72 72 0 0 1 40 0Z'], 'E' => [84, 'M84 -144H0V0H84M0 -74H72'],
            'F' => [84, 'M84 -144H0V0M0 -74H72'], 'G' => [144, 'M123 -123A72 72 0 1 0 144 -72H90'], 'H' => [100, 'M0 -144V0M100 -144V0M0 -72H100'],
            'I' => [0, 'M0 -144V0'], 'J' => [64, 'M64 -144V-34A32 34 0 0 1 0 -34'], 'K' => [96, 'M0 -144V0M90 -144L0 -55M36 -90L96 0'],
            'L' => [80, 'M0 -144V0H80'], 'M' => [130, 'M0 0V-144L65 -52L130 -144V0'], 'N' => [106, 'M0 0V-144L106 0V-144'], 'O' => [144, self::CAP_O],
            'P' => [88, 'M0 0V-144H48A40 40 0 0 1 48 -64H0'], 'Q' => [146, self::CAP_O . 'M96 -46L146 4'], 'R' => [92, 'M0 0V-144H48A40 40 0 0 1 48 -64H0M46 -64L92 0'],
            'S' => [94, 'M86 -124C68 -152 4 -152 4 -108C4 -68 94 -80 94 -37C94 8 22 10 0 -20'], 'T' => [100, 'M0 -144H100M50 -144V0'],
            'U' => [108, 'M0 -144V-54A54 54 0 0 0 108 -54V-144'], 'V' => [116, 'M0 -144L58 0L116 -144'], 'W' => [168, 'M0 -144L42 0L84 -144L126 0L168 -144'],
            'X' => [104, 'M0 -144L104 0M104 -144L0 0'], 'Y' => [110, 'M0 -144L55 -72L110 -144M55 -72V0'], 'Z' => [104, 'M0 -144H104L0 0H104'],
            '0' => [90, 'M0 -99A45 45 0 0 1 90 -99V-45A45 45 0 0 1 0 -45Z'], '1' => [50, 'M6 -110L50 -144V0'],
            '2' => [90, 'M4 -104C10 -158 92 -156 88 -101C86 -68 28 -40 0 0H90'], '3' => [90, 'M6 -144H80L38 -88C70 -94 90 -72 90 -45C90 8 18 14 0 -24'],
            '4' => [94, 'M68 0V-144L0 -42H94'], '5' => [90, 'M80 -144H14L8 -78C36 -104 90 -96 90 -47C90 8 18 14 0 -22'],
            '6' => [90, 'M74 -144L12 -73M0 -45A45 45 0 1 0 90 -45A45 45 0 1 0 0 -45'], '7' => [90, 'M0 -144H90L34 0'],
            '8' => [90, 'M14 -109A31 35 0 1 0 76 -109A31 35 0 1 0 14 -109M0 -37A45 37 0 1 0 90 -37A45 37 0 1 0 0 -37'],
            '9' => [90, 'M0 -99A45 45 0 1 0 90 -99A45 45 0 1 0 0 -99M78 -71L16 0'],
            '&' => [90, 'M90 0L20 -88C-2 -118 14 -144 40 -144C72 -144 74 -104 40 -86C-12 -60 -8 0 38 0C62 0 80 -20 88 -55'],
            '.' => [0, 'M0 -2V-1'], '-' => [46, 'M0 -55H46'], "'" => [0, 'M0 -144V-112'], '!' => [0, 'M0 -144V-46M0 -2V-1'],
        ];
    }

    protected const ACCENTED = ['á' => ['a', '´'], 'é' => ['e', '´'], 'í' => ['i', '´'], 'ó' => ['o', '´'], 'ú' => ['u', '´'], 'ü' => ['u', '¨'], 'ñ' => ['n', '~'],
        'Á' => ['A', '´'], 'É' => ['E', '´'], 'Í' => ['I', '´'], 'Ó' => ['O', '´'], 'Ú' => ['U', '´'], 'Ü' => ['U', '¨'], 'Ñ' => ['N', '~']];

    public static function supports(string $text): bool
    {
        $glyphs = self::glyphs();

        return collect(mb_str_split($text))->every(static fn ($c) => $c === ' ' || isset($glyphs[$c]) || isset(self::ACCENTED[$c]));
    }

    /** @return array{0:string, 1:float} trazados del texto y su ancho */
    public static function paths(string $text): array
    {
        $glyphs = self::glyphs();
        $out = '';
        $x = 0;
        foreach (mb_str_split(trim($text)) as $char) {
            if ($char === ' ') {
                $x += 40;
                continue;
            }
            [$base, $mark] = self::ACCENTED[$char] ?? [$char, null];
            [$width, $d] = $glyphs[$base];
            if ($mark) {
                $d = str_replace('M0 -136V-135', '', $d); // la í no lleva punto
                $c = $width / 2;
                $y = ctype_upper($base) ? -168 : -124;
                $d .= match ($mark) {
                    '´' => 'M' . ($c - 8) . ' ' . $y . 'L' . ($c + 20) . ' ' . ($y - 24),
                    '¨' => 'M' . ($c - 20) . ' ' . ($y - 8) . 'v1M' . ($c + 20) . ' ' . ($y - 8) . 'v1',
                    '~' => 'M' . ($c - 30) . ' ' . $y . 'q15 -22 30 -10t30 -10',
                };
            }
            $out .= '<path transform="translate(' . $x . ' 0)" d="' . $d . '"/>';
            $x += $width + 42;
        }

        return [$out, max(0, $x - 42)];
    }

    /** Símbolo + nombre en horizontal, alto 256. */
    public static function lockup(string $symbol, string $name, string $ink): string
    {
        preg_match('/^<svg xmlns="[^"]+"([^>]*)>(.*)<\/svg>$/s', $symbol, $m);
        [, $attributes, $body] = $m + [1 => ' viewBox="0 0 256 256"', 2 => ''];
        [$letters, $width] = self::paths($name);
        $scale = 0.68;
        $total = (int) ceil(276 + $width * $scale + 40);

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $total . ' 256">'
            . '<svg x="28" y="28" width="200" height="200"' . $attributes . '>' . $body . '</svg>'
            . '<g transform="translate(276 177) scale(' . $scale . ')" fill="none" stroke="' . $ink . '" stroke-width="17" stroke-linecap="round" stroke-linejoin="round">' . $letters . '</g></svg>';
    }
}
