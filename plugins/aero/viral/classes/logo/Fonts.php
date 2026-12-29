<?php namespace Aero\Viral\Classes\Logo;

use ApplicationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

/** Tipografía del nombre: una de Google o la del usuario, convertida a trazados. */
class Fonts
{
    /** Preseleccionadas para logos (comprobadas en Google Fonts): familia => peso. */
    public const GOOGLE = [
        'Montserrat' => 700, 'Poppins' => 600, 'Raleway' => 700, 'Oswald' => 600, 'Bebas Neue' => 400,
        'Archivo Black' => 400, 'Playfair Display' => 700, 'Cormorant Garamond' => 700, 'DM Serif Display' => 400, 'Quicksand' => 700,
        'Fredoka' => 600, 'Pacifico' => 400, 'Caveat' => 700, 'Space Grotesk' => 700, 'Inter' => 700,
        'Outfit' => 700, 'Manrope' => 800, 'Sora' => 700, 'Urbanist' => 800, 'Plus Jakarta Sans' => 800,
        'Lexend' => 700, 'Figtree' => 800, 'Nunito' => 800, 'Rubik' => 700, 'Work Sans' => 700,
        'Jost' => 600, 'Questrial' => 400, 'Comfortaa' => 700, 'Varela Round' => 400, 'M PLUS Rounded 1c' => 800,
        'Josefin Sans' => 700, 'Tenor Sans' => 400, 'Syne' => 800, 'Unbounded' => 700, 'Orbitron' => 700,
        'Exo 2' => 700, 'Audiowide' => 400, 'Michroma' => 400, 'Oxanium' => 700, 'Chakra Petch' => 700,
        'Rajdhani' => 700, 'Saira Condensed' => 700, 'Barlow Condensed' => 700, 'Anton' => 400, 'League Spartan' => 800,
        'Kanit' => 700, 'Prompt' => 700, 'Titan One' => 400, 'Lilita One' => 400, 'Luckiest Guy' => 400,
        'Bungee' => 400, 'Righteous' => 400, 'Alfa Slab One' => 400, 'Bowlby One SC' => 400, 'Russo One' => 400,
        'Passion One' => 700, 'Baloo 2' => 800, 'Chewy' => 400, 'Paytone One' => 400, 'Sniglet' => 800,
        'Lobster' => 400, 'Lobster Two' => 700, 'Dancing Script' => 700, 'Great Vibes' => 400, 'Satisfy' => 400,
        'Kaushan Script' => 400, 'Sacramento' => 400, 'Courgette' => 400, 'Yellowtail' => 400, 'Cookie' => 400,
        'Allura' => 400, 'Parisienne' => 400, 'Permanent Marker' => 400, 'Amatic SC' => 700, 'Shadows Into Light' => 400,
        'Gochi Hand' => 400, 'Lora' => 700, 'Merriweather' => 700, 'Libre Baskerville' => 700, 'EB Garamond' => 700,
        'Crimson Pro' => 700, 'Fraunces' => 700, 'Prata' => 400, 'Marcellus' => 400, 'Cinzel' => 700,
        'Cinzel Decorative' => 700, 'Italiana' => 400, 'Bodoni Moda' => 700, 'Abril Fatface' => 400, 'Yeseva One' => 400,
        'Zilla Slab' => 700, 'Arvo' => 700, 'Roboto Slab' => 700, 'Bitter' => 700, 'Josefin Slab' => 700,
        'Spectral' => 700, 'Forum' => 400, 'Gloock' => 400, 'Young Serif' => 400, 'Instrument Serif' => 400,
        'Limelight' => 400, 'Monoton' => 400, 'Poiret One' => 400, 'Fjalla One' => 400, 'Teko' => 600,
        'Staatliches' => 400, 'Bangers' => 400, 'Press Start 2P' => 400, 'Major Mono Display' => 400, 'Black Ops One' => 400,
    ];

    /**
     * Solo guarda la fuente en $dir/font.bin: la web no puede ejecutar programas (proc_open está
     * desactivado en PHP-FPM), así que los trazados los hace el proceso que diseña, con outline().
     *
     * @return array|null null = automática; si no {source, family}
     */
    public static function fromRequest(array $input, $file, string $dir): ?array
    {
        $choice = (string) ($input['font'] ?? '');
        if ($choice === '' || $choice === 'auto') {
            return null;
        }
        $target = $dir . '/font.bin';
        if ($choice === 'upload') {
            if (!$file instanceof UploadedFile || !$file->isValid() || $file->getSize() > 5 * 1024 * 1024) {
                throw new ApplicationException('Sube tu fuente en TTF u OTF, de hasta 5 MB.');
            }
            $magic = (string) file_get_contents($file->getRealPath(), false, null, 0, 4);
            if (!in_array($magic, ["\x00\x01\x00\x00", 'OTTO', 'true', 'ttcf'], true)) {
                throw new ApplicationException('Ese archivo no es una fuente TTF u OTF.');
            }
            File::copy($file->getRealPath(), $target);
            $family = mb_substr(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 0, 60);
        } else {
            $family = $choice === 'other' ? trim((string) ($input['font_family'] ?? '')) : $choice;
            File::put($target, self::google($family));
        }

        return ['source' => $choice === 'upload' ? 'upload' : 'google', 'family' => $family];
    }

    /** Descarga de Google Fonts; el host es fijo y el nombre solo admite letras, números y espacios. */
    protected static function google(string $family): string
    {
        if (!preg_match('/^[A-Za-z0-9 ]{2,40}$/', $family)) {
            throw new ApplicationException('Escribe el nombre de la fuente tal como sale en Google Fonts.');
        }
        $weights = array_filter([self::GOOGLE[$family] ?? 700, null], null);
        $weights[] = null; // algunas familias solo tienen un peso
        foreach ($weights as $w) {
            // Con un agente sin navegador, Google entrega TTF.
            $css = Http::withUserAgent('curl/8')->timeout(20)->get('https://fonts.googleapis.com/css2', ['family' => $family . ($w ? ':wght@' . $w : '')]);
            if ($css->successful() && preg_match('#url\((https://fonts\.gstatic\.com/[^)]+\.(?:ttf|otf))\)#', $css->body(), $m)) {
                $font = Http::timeout(30)->get($m[1]);
                if ($font->successful()) {
                    return $font->body();
                }
            }
        }

        throw new ApplicationException("No encontramos «{$family}» en Google Fonts.");
    }

    /** @return array{d:string, box:array} */
    public static function outline(string $font, string $text): array
    {
        $result = Process::timeout(30)->run(['python3', '-I', plugins_path('aero/viral/scripts/outline.py'), storage_path('app/viral-library/pylib'), $font, $text]);
        $data = json_decode($result->output(), true);
        if (isset($data['missing'])) {
            throw new ApplicationException('Esa fuente no tiene estos caracteres del nombre: ' . $data['missing']);
        }
        if (!$result->successful() || empty($data['d']) || strlen($data['d']) > 70000) {
            throw new ApplicationException('No pudimos usar esa fuente. Prueba con otra.');
        }

        return ['d' => $data['d'], 'box' => array_map('intval', $data['box'])];
    }

    public static function wordmark(array $font, string $ink): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="' . implode(' ', array_map('intval', $font['box'])) . '">'
            . '<path fill="' . $ink . '" d="' . htmlspecialchars($font['d'], ENT_QUOTES | ENT_XML1) . '"/></svg>';
    }
}
