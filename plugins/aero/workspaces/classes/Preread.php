<?php namespace Aero\Workspaces\Classes;

/**
 * Lo que casi siempre haría falta buscar para una pregunta de «cómo se hace», leído
 * ANTES de llamar al modelo: los mejores artículos de la ayuda y el formulario del que
 * hablan. Ahorra dos vueltas (buscar y abrir). Si la pregunta no es de ayuda, no agrega nada.
 */
class Preread
{
    public const TITLE = '# Documentación de Market sobre lo que pregunta';

    /** Puntaje mínimo por palabra de la pregunta: por debajo, el parecido es casualidad. */
    protected const MIN_SCORE = 5.5;
    protected const DOC_CHARS = 5000;
    protected const FORM_CHARS = 7000;

    public static function for(string $question, int $tenantId, ?int $userId, ?string $openForm = null): string
    {
        if (!class_exists(\Aero\Help\Classes\Search::class) || mb_strlen($question) > 300) {
            return '';
        }

        $words = count(\Aero\Help\Classes\Search::tokens($question));
        $hits = $words ? \Aero\Help\Classes\Search::run($question, 4) : [];
        $best = $hits[0]['score'] ?? 0;

        if (!$words || $best / $words < static::MIN_SCORE) {
            return '';
        }

        $parts = [];
        $screens = [];

        foreach ($hits as $hit) {
            // Lejos del mejor resultado ya es otro tema.
            if ($hit['score'] < $best * 0.45) {
                continue;
            }

            $read = $hit['kind'] === 'guide' ? $hit : HelpTools::read(['ref' => $hit['kind'] . ':' . $hit['id']], $tenantId);

            if (isset($read['error'])) {
                continue;
            }

            $text = (string) json_encode($read, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            $path = null;

            if (preg_match('/Controlador:\s*Aero\\\\+(\w+)\\\\+Controllers\\\\+(\w+)/', $text, $m)) {
                $screens[] = $path = strtolower("{$m[1]}/{$m[2]}");
            }

            // Las guías solo aportan un enlace; de texto bastan los dos mejores.
            if ($hit['kind'] !== 'guide' && count($parts) < 2) {
                $away = $path && !PanelMap::label($tenantId, $userId, $path);
                $parts[] = [$away, ($away ? '(Pantalla que aún no aparece en su menú; si la nombras, dile de qué depende según este texto) ' : '') . mb_substr(static::plain($text), 0, static::DOC_CHARS)];
            }
        }

        if (!$parts) {
            return '';
        }

        // Primero lo que esta persona sí puede abrir.
        usort($parts, fn ($a, $b) => $a[0] <=> $b[0]);
        $parts = array_column($parts, 1);

        return "\n\n" . static::TITLE . "\n"
            . 'Pasos, botones y campos salen de aquí. Si la pregunta puede ser dos cosas, explica la que está en su menú y ofrece la otra como opción. '
            . "Alcanza para explicar los pasos; usa tus herramientas de ayuda solo si trata de otro tema.\n"
            . implode("\n", $parts) . static::screens(array_values(array_unique($screens)), $tenantId, $userId, $openForm);
    }

    /** Quita lo que solo le sirve a quien programa: así no termina en la respuesta. */
    protected static function plain(string $text): string
    {
        $text = preg_replace('/\b(?:Controlador|Modelo|Permisos?):\s*[`*]*aero[\w.\\\\]+[`*]*/iu', '', $text) ?? $text;
        $text = preg_replace('/`?\baero\.\w+\.\w+`?/u', 'el permiso correspondiente', $text) ?? $text;

        return preg_replace('/\bAero\.(\w+)/u', '$1', $text) ?? $text;
    }

    /** Las secciones del menú de esta persona que tocan el tema, y el formulario de la primera pantalla que sí tiene. */
    protected static function screens(array $paths, int $tenantId, ?int $userId, ?string $openForm): string
    {
        $plugins = array_unique(array_map(fn ($p) => strtok($p, '/'), $paths));
        $lines = array_filter(explode("\n", PanelMap::text($tenantId, $userId)), function ($line) use ($plugins) {
            foreach ($plugins as $plugin) {
                if (str_contains($line, "({$plugin}/")) {
                    return true;
                }
            }

            return false;
        });

        $out = $lines ? "\nSu menú para este tema, como «Nombre (ruta)»; enlaza con `[Nombre](panel:ruta)`:\n" . implode("\n", $lines) : '';
        $mine = null;

        foreach ($paths as $path) {
            if (PanelMap::label($tenantId, $userId, $path)) {
                $mine ??= $path;
            }
        }

        return $out . ($mine && $mine !== $openForm ? static::form($mine, $tenantId, $userId) : '');
    }

    /** Campos de un formulario, tal como los daría `panel_form` (vacío si no tiene o no puede abrirlo). */
    public static function form(string $path, int $tenantId, ?int $userId): string
    {
        $form = HelpTools::form(['screen' => $path], $tenantId, ['user_id' => $userId]);

        return empty($form['fields']) ? '' : "\nFormulario de `{$path}` (resultado de `panel_form`): "
            . mb_substr((string) json_encode($form, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, static::FORM_CHARS);
    }
}
