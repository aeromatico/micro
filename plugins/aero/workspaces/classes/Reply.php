<?php namespace Aero\Workspaces\Classes;

use Aero\Workspaces\Models\Staff;

/**
 * La respuesta de un agente trae, al final, líneas que la pantalla dibuja como
 * botones y tarjetas en vez de texto:
 *
 *   >> opciones: Crear mi portada | Ver cuánto cuesta
 *   >> agente: hugo | Trabaja los títulos para que te encuentren en Google
 *
 * Aquí se separan del texto y se validan: un agente que no existe no se muestra.
 */
class Reply
{
    public const MAX_OPTIONS = 4;
    public const MAX_AGENTS = 2;
    protected const LINE = '/^[ \t>*_`-]*>>[ \t*_]*(opci[oó]n(?:es)?|agentes?)[ \t*_]*:[ \t*_]*(.*?)[ \t*_`]*$/miu';

    /** @return array{text: string, options: string[], agents: array<int, array{slug: string, reason: string}>} */
    public static function parse(string $raw): array
    {
        $options = [];
        $agents = [];

        $text = preg_replace_callback(static::LINE, function ($m) use (&$options, &$agents) {
            $parts = array_values(array_filter(array_map(fn ($p) => trim($p, " \t\"«»[]"), explode('|', $m[2])), fn ($p) => $p !== ''));

            if (str_starts_with(mb_strtolower($m[1]), 'agente')) {
                if ($parts) {
                    $agents[] = ['slug' => mb_strtolower(ltrim($parts[0], '#@')), 'reason' => mb_substr($parts[1] ?? '', 0, 160)];
                }
            }
            else {
                $options = array_merge($options, $parts);
            }

            return '';
        }, $raw) ?? $raw;

        $options = array_values(array_unique(array_filter($options, fn ($o) => mb_strlen($o) <= 90)));

        return [
            'text'    => trim(preg_replace("/\n{3,}/", "\n\n", $text)),
            'options' => array_slice($options, 0, static::MAX_OPTIONS),
            'agents'  => static::known($agents),
        ];
    }

    /** Vuelve a escribir las líneas: el modelo ve en su historial lo que ofreció. */
    public static function trailer(array $meta): string
    {
        $lines = array_map(fn ($a) => ">> agente: {$a['slug']} | {$a['reason']}", (array) ($meta['agents'] ?? []));

        if (!empty($meta['options'])) {
            $lines[] = '>> opciones: ' . implode(' | ', $meta['options']);
        }

        return $lines ? "\n\n" . implode("\n", $lines) : '';
    }

    protected static function known(array $agents): array
    {
        if (!$agents) {
            return [];
        }

        $valid = Staff::active()->where('is_orchestrator', false)->whereIn('slug', array_column($agents, 'slug'))->pluck('slug')->all();

        return array_slice(array_values(array_filter(collect($agents)->unique('slug')->all(), fn ($a) => in_array($a['slug'], $valid, true))), 0, static::MAX_AGENTS);
    }
}
