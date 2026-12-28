<?php namespace Aero\Sites\Classes;

use Aero\Sites\Models\Appearance;
use Event;

/**
 * Overrides de títulos del panel (Ajustes → Apariencia del panel).
 * Regla única: campo vacío = no se emite nada y queda el original.
 */
class PanelAppearance
{
    /** Textos originales del menú (antes de reemplazarlos), para el formulario. */
    protected static array $menuOriginals = [];

    public static function boot(): void
    {
        // Prioridad negativa: corre después de los plugins que tocan el menú.
        Event::listen('backend.menu.extendItems', function ($manager) {
            try {
                static::applyToMenu($manager);
            }
            catch (\Throwable $e) {
                \Log::warning('PanelAppearance menú: ' . $e->getMessage());
            }
        }, -100);

        Event::listen('backend.layout.extendHead', function ($controller, $context = 'default') {
            if ($context !== 'default') {
                return '';
            }

            try {
                return static::headTags();
            }
            catch (\Throwable $e) {
                \Log::warning('PanelAppearance estilos: ' . $e->getMessage());
                return '';
            }
        }, -100);
    }

    public static function textKey(string $original): string
    {
        return 't_' . substr(md5($original), 0, 12);
    }

    /** Reemplazos del menú ya resueltos: ['Original' => 'Nuevo']. */
    protected static array $menuMatched = [];

    /** ['Texto original' => 'Texto nuevo'], solo los que tienen reemplazo. */
    public static function dictionary(): array
    {
        if (Appearance::get('menu_texts')) {
            \BackendMenu::listMainMenuItems();
        }

        $map = static::$menuMatched;

        foreach ((array) Appearance::get('texts', []) as $row) {
            $from = trim((string) ($row['from'] ?? ''));
            $to = trim((string) ($row['to'] ?? ''));
            if ($from !== '' && $to !== '') {
                $map[$from] = $to;
            }
        }

        return $map;
    }

    protected static function applyToMenu($manager): void
    {
        $items = \Closure::bind(fn () => $this->items, $manager, get_class($manager))();
        $texts = (array) Appearance::get('menu_texts', []);

        foreach ($items as $main) {
            static::replaceLabel($main, $texts, 'Menú principal');
            foreach ((array) $main->sideMenu as $side) {
                static::replaceLabel($side, $texts, 'Submenús');
            }
        }
    }

    protected static function replaceLabel($item, array $texts, string $group): void
    {
        $original = trim((string) trans((string) $item->label));
        if ($original === '') {
            return;
        }

        static::$menuOriginals[$group][$original] = true;

        $new = trim((string) ($texts[static::textKey($original)] ?? ''));
        if ($new !== '') {
            $item->label = static::$menuMatched[$original] = $new;
        }
    }

    /** ['Menú principal' => ['Panel', …], 'Submenús' => […]] */
    public static function menuOriginals(): array
    {
        \BackendMenu::listMainMenuItems();

        $main = array_keys(static::$menuOriginals['Menú principal'] ?? []);
        $side = array_diff(array_keys(static::$menuOriginals['Submenús'] ?? []), $main);
        sort($side);

        return ['Menú principal' => $main, 'Submenús' => array_values($side)];
    }

    public static function headTags(): string
    {
        $tags = '';

        if (($font = static::fontName()) !== null && $font !== 'system-ui') {
            $tags .= '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family='
                . str_replace(' ', '+', $font) . ':wght@400;500;600;700&display=swap">';
        }

        if (($css = static::css()) !== '') {
            $tags .= '<style id="aero-appearance">' . $css . '</style>';
        }

        if ($map = static::dictionary()) {
            $path = plugins_path('aero/sites/assets/js/panel-texts.js');
            $tags .= '<script type="application/json" id="aero-panel-texts">'
                . json_encode($map, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE)
                . '</script><script src="' . \Url::asset('/plugins/aero/sites/assets/js/panel-texts.js')
                . '?v=' . filemtime($path) . '" defer></script>';
        }

        return $tags;
    }

    public static function css(): string
    {
        $page = ':is(#layout-body h1, #layout-body h2, #layout-body h3, #layout-body h4, .modal-title)';
        $css = '';

        $all = [];
        if ($font = static::fontName()) {
            $all[] = 'font-family:' . ($font === 'system-ui' ? 'system-ui' : "'{$font}',sans-serif") . '!important';
        }
        if (in_array($weight = (string) Appearance::get('heading_weight'), ['300', '400', '500', '600', '700', '800'], true)) {
            $all[] = "font-weight:{$weight}!important";
        }
        if (in_array($case = (string) Appearance::get('heading_transform'), ['none', 'uppercase', 'capitalize', 'lowercase'], true)) {
            $all[] = "text-transform:{$case}!important";
        }
        if (($spacing = static::number('heading_spacing', -0.1, 0.4)) !== null) {
            $all[] = "letter-spacing:{$spacing}em!important";
        }
        if ($all) {
            $css .= $page . '{' . implode(';', $all) . '}';
        }

        foreach (['h1', 'h2', 'h3', 'h4'] as $tag) {
            if (($size = static::number("{$tag}_size", 10, 64)) !== null) {
                $css .= "#layout-body {$tag}{font-size:{$size}px!important;line-height:1.3!important}";
            }
        }

        foreach (['light', 'dark'] as $mode) {
            if ($color = static::color("heading_color_{$mode}")) {
                $css .= "html[data-bs-theme=\"{$mode}\"] {$page}{color:{$color}!important}";
            }
        }

        // Rótulos: secciones del menú, cabeceras de tabla y de tableros.
        $labels = 'html[data-bs-theme] :is(#layout-body table.data thead th, #layout-body table.data thead th a, '
            . '#layout-body table.data thead th span, nav.layout-sidenav li.section-title .nav-label, '
            . '.mm-group-title, .report-widget > h3)';
        $rules = [];
        if (in_array($case = (string) Appearance::get('label_transform'), ['none', 'uppercase', 'capitalize', 'lowercase'], true)) {
            $rules[] = "text-transform:{$case}!important";
        }
        if (($size = static::number('label_size', 9, 20)) !== null) {
            $rules[] = "font-size:{$size}px!important";
        }
        if ($color = static::color('label_color')) {
            $rules[] = "color:{$color}!important";
        }
        if ($rules) {
            $css .= $labels . '{' . implode(';', $rules) . '}';
        }

        return $css;
    }

    public static function fontName(): ?string
    {
        $font = trim((string) (Appearance::get('heading_font_custom') ?: Appearance::get('heading_font')));

        return preg_match('/^[A-Za-z0-9][A-Za-z0-9 \-]{1,40}$/', $font) ? $font : null;
    }

    protected static function number(string $key, float $min, float $max): ?float
    {
        $value = str_replace(',', '.', trim((string) Appearance::get($key)));

        return is_numeric($value) && $value >= $min && $value <= $max ? (float) $value : null;
    }

    protected static function color(string $key): ?string
    {
        $value = trim((string) Appearance::get($key));

        return preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value) ? $value : null;
    }
}
