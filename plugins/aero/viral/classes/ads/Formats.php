<?php namespace Aero\Viral\Classes\Ads;

use Illuminate\Support\Facades\File;

/**
 * Formatos de anuncio tomados de la biblioteca de la skill (skills/ad-design). Solo los que no fabrican
 * reseñas, chats, comentarios, prensa ni cifras.
 */
class Formats
{
    /** clave => [nombre, descripción corta, plantilla de la skill, necesita foto] */
    public const ALL = [
        'typography'  => ['Tipografía gigante', 'La frase es la protagonista', 'T33', false],
        'billboard'   => ['Cartel en la calle', 'Como publicidad real', 'T30', false],
        'receipt'     => ['Recibo de compra', 'Todo lo que incluye', 'T26', false],
        'sticky'      => ['Nota adhesiva', 'Cercano, escrito a mano', 'T7', false],
        'letterboard' => ['Pizarra de letras', 'Cálido y casero', 'T10', false],
        'notes'       => ['Lista en el celular', 'Como una nota personal', 'T1', false],
        'checklist'   => ['Lista de problemas', 'Y tu solución', 'T32', false],
        'flow'        => ['Antes y ahora', 'El camino largo y el corto', 'T18', false],
        'features'    => ['Producto explicado', 'Flechas y detalles', 'T9', true],
        'desk'        => ['Escritorio visto de arriba', 'Tu producto en el día a día', 'T36', true],
        'museum'      => ['Pieza de museo', 'Tu producto como obra', 'T39', true],
    ];

    public const RATIOS = [
        '4:5'  => ['Publicación vertical', '1024x1280'],
        '1:1'  => ['Cuadrado', '1024x1024'],
        '9:16' => ['Historia / Reel', '1152x2048'],
        '16:9' => ['Horizontal: web y YouTube', '2048x1152'],
    ];

    public static function ratio($value): string
    {
        return is_string($value) && isset(self::RATIOS[$value]) ? $value : '4:5';
    }

    public static function key($value): ?string
    {
        return is_string($value) && isset(self::ALL[$value]) ? $value : null;
    }

    /** @return string[] tres formatos: tres veces el elegido, o tres distintos al azar. */
    public static function pick(?string $format, bool $hasPhoto): array
    {
        if ($format) {
            return [$format, $format, $format];
        }
        $pool = array_keys(array_filter(self::ALL, static fn ($f) => $hasPhoto || !$f[3]));
        shuffle($pool);

        return array_slice($pool, 0, 3);
    }

    /** El texto de la plantilla tal como viene en la skill. */
    public static function template(string $key): string
    {
        $library = File::get(plugins_path('aero/viral/skills/ad-design/references/prompt-library.md'));
        preg_match('/^## ' . self::ALL[$key][2] . ' — .*?(?=^## |\z)/ms', $library, $m);

        return trim($m[0] ?? '');
    }
}
