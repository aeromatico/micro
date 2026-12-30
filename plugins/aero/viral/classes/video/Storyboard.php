<?php namespace Aero\Viral\Classes\Video;

use Aero\Viral\Classes\Library\Library;
use Aero\Viral\Classes\ViralAi;
use RuntimeException;

/**
 * La IA solo escribe el guion gráfico (JSON): qué escenas van y en qué frase entran.
 * El dibujo lo hacen las plantillas fijas del motor (engine/engine.py).
 */
class Storyboard
{
    public const TYPES = ['photo', 'clip', 'brand', 'desktop', 'phone', 'records', 'steps', 'chat', 'stack', 'counter', 'network', 'grow', 'bars', 'wall', 'end', 'lamina',
        // Pizarra, collage y monigote (styles/<estilo>/catalog.txt)
        'titulo', 'idea', 'flujo', 'comparar', 'lista', 'cifra', 'foto', 'cierre', 'titular', 'recorte', 'mosaico', 'dato', 'cita', 'escena', 'dos', 'reaccion', 'hilo', 'tono', 'portada', 'puesto', 'split'];

    /** Estilos con carpeta propia. */
    public const LOOKS = ['pizarra', 'collage', 'monigote', 'chat', 'tipografia', 'top3'];

    protected const CATALOG = <<<'TXT'
Tipos de escena y sus campos (todos llevan "type", "at" = 1 a 3 palabras COPIADAS del guion donde empieza la escena, y "title" corto salvo brand y end):
- brand: chips (hasta 3 palabras). Solo como primera escena.
- photo: image (nombre de una imagen). Foto, producto, lugar o diseño a pantalla grande.
- clip: video (nombre de un video). Muestra un video del usuario.
- desktop: image (nombre de una captura de escritorio), focus (opcional: [{at,x,y,zoom}] sobre 1280x800).
- phone: images (1 o 2 capturas móviles), swap_at (frase).
- records: root, rows (hasta 4 de [tipo, nombre, valor]), end. Para mostrar registros o una tabla que conecta dos cosas.
- steps: items (3 de {at,title,text}). Un proceso en orden.
- chat: me, bot, site. Pedir algo a un asistente y ver el resultado.
- stack: items (hasta 4 nombres), label. Piezas que se apilan.
- counter: values (hasta 8 textos que crecen), note.
- network: apps (2), apps_at, hub, hub_at, people (3 nombres), people_at. Mensajería y equipo.
- grow: from, grow_at, parts (hasta 6). De algo simple a algo completo.
- bars: items (3 de {at,label}).
- wall: images (hasta 8 capturas de escritorio). Resumen visual.
- end: claim, highlight (palabra del claim a resaltar), cta, cta_at. Solo como última escena.
TXT;

    /** @param string|null $dir carpeta de las imágenes, para que la IA las vea y no elija solo por el nombre */
    public static function write(string $script, array $config, ?string $dir = null): array
    {
        $images = '';
        foreach ((array) ($config['images'] ?? []) as $name => $image) {
            $images .= "- {$name}: " . ($image['desc'] ?? '') . "\n";
        }

        $system = "Eres director de arte de videos verticales de 1080x1920. Devuelves SOLO JSON: {\"scenes\":[...]}.\n"
            . self::CATALOG . "\nReglas: una escena cada 2 a 5 segundos de guion; los \"at\" van en el orden en que se dicen; "
            . "usa solo recursos de la lista (si está vacía, no uses photo, clip, desktop, phone ni wall); desktop y phone son SOLO para capturas de pantalla, las demás imágenes van con photo y los videos con clip; muestra todos los videos; no inventes precios, cifras ni funciones que el guion no diga; textos en el idioma del guion y muy cortos.";
        $user = 'Marca: ' . ($config['brand']['name'] ?? '') . "\nEstilo pedido: " . ($config['instructions'] ?? '')
            . "\nRecursos disponibles:\n" . ($images ?: "(ninguna)\n") . "\nGuion:\n" . $script;

        // Estilo ilustrado: las láminas van a pantalla completa, sin gráficos inventados.
        if (($config['look'] ?? null) === 'lamina') {
            $system = "Eres montajista de un relato ilustrado. Devuelves SOLO JSON: {\"scenes\":[...]}. Único tipo permitido: "
                . "{\"type\":\"lamina\",\"image\":nombre,\"at\":1 a 3 palabras COPIADAS del guion donde entra,\"title\":opcional,\"music\":opcional}. "
                . "Para un video usa \"video\" en vez de \"image\". Usa todos los recursos, una vez cada uno y en el orden de la lista. "
                . "title solo en la primera lámina si el guion dice lugar o año. music:true únicamente en la primera aparición del objeto importante y en la última lámina.";
        }

        if (in_array($config['look'] ?? null, self::LOOKS, true)) {
            $system = file_get_contents(plugins_path('aero/viral/styles/' . $config['look'] . '/catalog.txt'));
        }

        if (($config['layout'] ?? null) === 'split') {
            $system .= "\nFormato de pantalla dividida: la mitad de abajo muestra las fotos del usuario y tus escenas se ven encogidas arriba. "
                . "Añade a cada escena \"fotos\": [1 a 3 nombres de imágenes de la lista] que acompañen lo que se dice; no hagas escenas solo para mostrar fotos; textos aún más cortos.";
        }

        $names = array_keys((array) ($config['images'] ?? []));
        // Hay estilos que son solo texto (tipografía): ahí no se pueden mostrar salvo en pantalla dividida.
        $shows = $names && (($config['layout'] ?? null) === 'split' || preg_match('/\bimages?\b/', $system));
        if ($shows) {
            $system .= "\nEl usuario subió esos recursos para que se vean: usa TODOS los que quepan, cada uno en la frase que mejor le corresponde. "
                . "Su descripción la escribió él: si dice cuándo o cómo usarlo, es una orden. Si no caben todos, primero los que traen indicación.";
        }
        $content = $shows && $dir ? self::look($user, (array) $config['images'], $dir) : $user;
        $messages = [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $content]];
        $mode = $config['mode'] ?? 'normal';
        $text = ViralAi::ask($mode, $messages, 8000, 150);
        $scenes = self::parse($text);

        if ($shows && $missing = self::unused($scenes, $names)) {
            // Una segunda vuelta solo para lo que se quedó fuera; si no mejora, vale la primera.
            try {
                $again = self::parse(ViralAi::ask($mode, [...$messages, ['role' => 'assistant', 'content' => $text], ['role' => 'user',
                    'content' => 'No usaste ' . implode(', ', $missing) . '. Rehaz el JSON completo incluyéndolos donde mejor acompañen lo que se dice, sin quitar los demás ni cambiar las reglas. Deja fuera solo lo que de verdad no quepa.']], 8000, 150));
                count(self::unused($again, $names)) < count($missing) && $scenes = $again;
            } catch (RuntimeException $e) {
                \Log::warning('Viral videos: no se pudo completar el uso de recursos: ' . $e->getMessage());
            }
        }

        return $scenes;
    }

    /** Recursos que ninguna escena muestra. */
    public static function unused(array $scenes, array $names): array
    {
        $json = json_encode($scenes);

        return array_values(array_filter($names, static fn ($name) => !str_contains($json, '"' . $name . '"')));
    }

    /** El pedido con las imágenes a la vista, cada una con su nombre delante. */
    protected static function look(string $user, array $images, string $dir): array
    {
        $content = [['type' => 'text', 'text' => $user]];
        foreach ($images as $name => $image) {
            $file = $dir . '/' . ($image['file'] ?? '');
            $uri = str_starts_with($name, 'imagen') && is_file($file) ? Library::preview((string) file_get_contents($file), 448) : null;
            if ($uri) {
                array_push($content, ['type' => 'text', 'text' => "{$name}:"], ['type' => 'image_url', 'image_url' => ['url' => $uri]]);
            }
        }

        return $content;
    }

    public static function parse(string $text): array
    {
        $json = preg_match('/\{.*\}/s', $text, $m) ? json_decode($m[0], true) : null;
        $scenes = array_values(array_filter((array) ($json['scenes'] ?? []), static fn ($s) => is_array($s) && in_array($s['type'] ?? null, self::TYPES, true)));
        if (count($scenes) < 2) {
            throw new RuntimeException('La IA no devolvió un guion gráfico válido. Vuelve a intentarlo.');
        }

        return array_slice($scenes, 0, 30);
    }
}
