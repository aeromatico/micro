<?php namespace Aero\Viral\Classes\Mia;

use Aero\Viral\Classes\Video\VideoBilling;
use Aero\Viral\Models\Opportunity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Yaml\Yaml;

/**
 * Lo que Mia sabe de viral. Cada área es un archivo `mia/<área>.md` (cabecera YAML + manual): un generador nuevo
 * se le enseña agregando su archivo, sin tocar código. Los precios salen de Créditos → Acciones («viral.*»)
 * y los campos los lee del propio formulario (ver Form).
 */
class Guide
{
    /** @return array<string, array{nombre:string,url:string,modo:string,saludo:string,atajos:array,manual:string}> */
    public static function areas(): array
    {
        $areas = [];
        foreach (File::glob(plugins_path('aero/viral/mia/*.md')) as $file) {
            if (preg_match('/\A---\n(.*?)\n---\n(.*)\z/s', str_replace("\r", '', File::get($file)), $m)) {
                $areas[basename($file, '.md')] = Yaml::parse($m[1]) + ['modo' => 'asistente', 'orden' => 99, 'atajos' => [], 'manual' => trim($m[2])];
            }
        }
        uasort($areas, static fn ($a, $b) => $a['orden'] <=> $b['orden']);

        return $areas;
    }

    /** Lo que necesita la tarjeta de la página. */
    public static function card(string $area): ?array
    {
        $data = self::areas()[$area] ?? null;

        return $data ? ['area' => $area, 'name' => $data['nombre'], 'dock' => $data['modo'] === 'orquestador', 'hello' => $data['saludo'], 'starters' => $data['atajos']] : null;
    }

    /** Instrucciones iguales para todas las áreas y personas: así el proveedor aprovecha la entrada repetida. */
    public static function system(): string
    {
        $manuals = '';
        foreach (self::areas() as $key => $area) {
            $manuals .= "\n\n<manual area=\"{$key}\" pagina=\"{$area['url']}\" modo=\"{$area['modo']}\">\n# {$area['nombre']}\n{$area['manual']}\n</manual>";
        }

        return File::get(plugins_path('aero/viral/classes/mia/instrucciones.md'))
            . "\n\n# Información comercial\n" . self::commercial()
            . "\n\n# Manuales de cada área" . $manuals
            . "\n\n# Guías de los estilos de Videos IA\n" . self::styles();
    }

    public static function commercial(): string
    {
        $lines = [];
        $price = VideoBilling::price();
        if (VideoBilling::available()) {
            try {
                $actions = \Aero\Credits\Models\CreditAction::with('creditType')->where('code', 'like', 'viral.%')->orderBy('id')->get();
            } catch (\RuntimeException) {
                $actions = []; // plugin presente pero sin instalar
            }
            foreach ($actions as $action) {
                if (!$action->is_active || !$action->creditType || $action->default_cost <= 0) {
                    continue;
                }
                $bs = \Aero\Credits\Classes\Money::format($action->default_cost * $action->creditType->priceUnits(), 2, 'ceil');
                $lines[] = "- {$action->public_label}" . (str_ends_with($action->code, '.turbo') && !str_contains(mb_strtolower($action->public_label), 'turbo') ? ' en modo Turbo' : '') . ": {$action->default_cost} {$action->creditType->label} {$action->unit} (unos Bs {$bs})";
            }
        }
        $out = $lines ? "Precios vigentes:\n" . implode("\n", $lines) . "\nVideos IA cuesta lo mismo en Normal y en Turbo.\n" : "Los precios no están disponibles ahora mismo.\n";
        try {
            $coin = \Aero\Viral\Classes\Topup::coin();
        } catch (\RuntimeException) {
            $coin = null; // plugin presente pero sin instalar
        }
        if ($coin) {
            $amounts = \Aero\Viral\Classes\Topup::amounts($coin['code']);
            $out .= 'Recargas en /creditos: ' . implode('; ', array_map(static fn ($bs, $coins) => "Bs {$bs} = {$coins} monedas", array_keys($amounts), $amounts))
                . '; o el monto que quiera, en Bs enteros, desde Bs ' . \Aero\Viral\Classes\Topup::min() . '. Cada moneda cuesta ' . str_replace(' c/u', '', $coin['price']) . ".\n";
        }

        return $out
            . "- Conversar contigo es gratis: no gasta monedas.\n"
            . "- Llenar el formulario tampoco gasta. Se cobra solo al pulsar el botón de generar, y para eso hace falta una cuenta (se crea ahí mismo, sin perder lo escrito).\n"
            . "- La misma billetera sirve para todos los generadores.\n"
            . "- Si algo no se puede producir, las monedas se devuelven solas.\n"
            . "- Si el resultado salió bien y se pide un cambio, es un pedido nuevo y se paga.\n"
            . "- Se recarga con QR en /creditos. Los movimientos están en /panel, pestaña «Saldo y cobros».\n"
            . "- No hay videos gratis de prueba.\n"
            . '- Al publicar una oportunidad, la marca paga el monto del creador más ' . (float) Opportunity::FEE_PERCENT . " % de gestión.\n"
            . "- Lo que no esté aquí (vencimientos, facturas, reembolsos, contacto) no lo sabes: dilo así.";
    }

    /** Los estilos con carpeta propia ya traen su guía y la lista de lo que saben dibujar. */
    protected static function styles(): string
    {
        return implode("\n\n", array_map(
            static function ($file) {
                $catalog = dirname($file) . '/catalog.txt';
                $draws = is_file($catalog) && preg_match('/^(Iconos disponibles|Tipos).*/ms', File::get($catalog), $m) ? "\n**Lo único que puede verse en pantalla** (referencia interna, no la cites):\n" . trim($m[0]) : '';

                return trim(preg_replace('/^Terminal:.*$/m', '', File::get($file))) . $draws;
            },
            File::glob(plugins_path('aero/viral/styles/*/GUIDE.md'))
        ));
    }
}
