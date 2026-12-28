<?php namespace Aero\Viral\Classes\Logo;

use DOMDocument;

/** Escalas de color predefinidas. Se aplican sobre el SVG, así el color sale exacto y cambiarlo no redibuja. */
class Palette
{
    /** clave => [etiqueta, oscuro (nombre y masa principal), acento, claro] */
    public const ALL = [
        'terracota' => ['Terracota', '#3b1f17', '#c4572f', '#e9a87c'],
        'oceano'    => ['Océano', '#0b2545', '#1c7ed6', '#74c0fc'],
        'bosque'    => ['Bosque', '#173d2a', '#2f9e63', '#a9d18e'],
        'uva'       => ['Uva', '#2b1a4a', '#7048e8', '#c0a9f5'],
        'cereza'    => ['Cereza', '#3d0c1c', '#d6204e', '#ff8fa8'],
        'sol'       => ['Sol', '#3a2a05', '#f08c00', '#ffd43b'],
        'turquesa'  => ['Turquesa', '#0d3b3e', '#0ca5a0', '#8ce0d5'],
        'dorado'    => ['Dorado', '#1f1a12', '#b08a3e', '#dcc48a'],
        'neon'      => ['Neón', '#14102b', '#ff2e88', '#19d3da'],
        'mono'      => ['Blanco y negro', '#141414', '#4a4a4a', '#9a9a9a'],
    ];

    public static function key($value): ?string
    {
        return isset(self::ALL[(string) $value]) ? (string) $value : null;
    }

    /** @return string[] oscuro, acento, claro */
    public static function colors(string $key): array
    {
        return array_slice(self::ALL[$key], 1);
    }

    /** Sustituye los colores del símbolo por los de la escala según su claridad; el blanco se respeta. */
    public static function apply(string $svg, string $key): string
    {
        [$dark, $accent, $light] = self::colors($key);
        $doc = new DOMDocument();
        $doc->loadXML($svg, LIBXML_NONET);
        $found = [];
        foreach ($doc->getElementsByTagName('*') as $node) {
            foreach (['fill', 'stroke', 'stop-color'] as $name) {
                $luma = self::luma($node->getAttribute($name));
                if ($luma !== null) {
                    $found[] = [$node, $name, $luma];
                }
            }
        }
        // Los tonos casi iguales cuentan como uno solo.
        $levels = array_column($found, 2);
        sort($levels);
        $groups = [];
        foreach ($levels as $l) {
            if (!$groups || $l - end($groups) > 18) {
                $groups[] = $l;
            }
        }
        $targets = count($groups) === 1 ? [$accent] : [$dark, $accent, $light];
        foreach ($found as [$node, $name, $l]) {
            $rank = count(array_filter($groups, static fn ($g) => $g <= $l)) - 1;
            $node->setAttribute($name, $targets[min($rank, count($targets) - 1)]);
        }

        return $doc->saveXML($doc->documentElement);
    }

    /** Claridad 0–255; null si no es un color sólido o es blanco. */
    protected static function luma(string $color): ?float
    {
        $color = strtolower(str_replace(' ', '', $color));
        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $color, $m)) {
            $rgb = array_map(static fn ($c) => hexdec($c . $c), array_slice($m, 1));
        } elseif (preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/', $color, $m)) {
            $rgb = array_map('hexdec', array_slice($m, 1));
        } elseif (preg_match('/^rgb\((\d+),(\d+),(\d+)\)$/', $color, $m)) {
            $rgb = array_map('intval', array_slice($m, 1));
        } else {
            return null;
        }

        return min($rgb) > 235 ? null : 0.299 * $rgb[0] + 0.587 * $rgb[1] + 0.114 * $rgb[2];
    }
}
