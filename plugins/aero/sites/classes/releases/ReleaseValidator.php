<?php namespace Aero\Sites\Classes\Releases;

/**
 * Contrato de plantilla: revisa sin IA lo que se va a servir. En lo generado con
 * IA el contrato es obligatorio; en lo subido por el cliente, lo que no rompe la
 * seguridad queda como aviso para no complicarle la vida.
 */
class ReleaseValidator
{
    public const EXTENSIONS = ['html', 'htm', 'css', 'js', 'json', 'svg', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'avif', 'ico', 'woff', 'woff2', 'txt', 'mp4', 'webm'];
    public const MAX_FILES = 300;
    public const MAX_BYTES = 15 * 1024 * 1024;

    /**
     * @param string $suffix sufijo con el que están guardados los archivos (ver Release::SUFFIX).
     * @return array{errors: string[], warnings: string[]}
     */
    public static function inspect(string $dir, string $source, string $suffix = ''): array
    {
        $errors = [];
        $warnings = [];
        $strict = $source === 'ai';

        if (!is_file($dir . '/index.html' . $suffix)) {
            return ['errors' => ['Falta el archivo index.html en la raíz.'], 'warnings' => []];
        }

        $code = '';
        foreach (\File::allFiles($dir) as $file) {
            $name = $suffix !== '' ? substr($file->getFilename(), 0, -strlen($suffix)) : $file->getFilename();
            if (in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['html', 'htm', 'css', 'js'], true) && $file->getSize() < 2 * 1024 * 1024) {
                $code .= "\n" . file_get_contents($file->getPathname());
            }
        }
        $index = file_get_contents($dir . '/index.html' . $suffix);

        if (preg_match('~["\'(=]\s*(?:https?:)?//[^/"\'\s)]+/backend\b|["\'(=]\s*/backend\b~i', $code)) {
            $errors[] = 'La página no puede enlazar ni llamar al panel (/backend).';
        }

        $external = preg_match('~<(?:script|img|iframe|source|video|audio)\b[^>]*\ssrc\s*=\s*["\']\s*(?:https?:)?//~i', $index)
            || preg_match('~<link\b(?=[^>]*rel\s*=\s*["\']?stylesheet)[^>]*href\s*=\s*["\']\s*(?:https?:)?//~i', $index)
            || preg_match('~(?:url\(\s*["\']?|@import\s+["\'])\s*(?:https?:)?//~i', $code);

        if ($external) {
            $message = 'Carga recursos de otros sitios: si esos sitios fallan, tu página se verá incompleta.';
            $strict ? $errors[] = 'No se permiten recursos externos (scripts, estilos, imágenes o fuentes de otros sitios).' : $warnings[] = $message;
        }

        if (preg_match('~<form\b[^>]*\saction\s*=\s*["\']\s*(?:https?:)?//~i', $index)) {
            $message = 'Hay un formulario que envía los datos a otro sitio.';
            $strict ? $errors[] = $message : $warnings[] = $message;
        }

        if (!preg_match('~data-aero\s*=\s*["\']contacto["\']~i', $index)) {
            $strict
                ? $errors[] = 'Falta el hueco del formulario de contacto (data-aero="contacto").'
                : $warnings[] = 'Sin formulario de contacto de la plataforma. Para recibir mensajes agrega <div data-aero="contacto"></div> donde quieras el formulario.';
        }

        if (!preg_match('~<meta[^>]+name\s*=\s*["\']viewport["\']~i', $index)) {
            $warnings[] = 'No declara «viewport»: puede verse mal en el celular.';
        }

        if ($notes = static::ownerNotes($index)) {
            $warnings[] = 'Quedaron notas internas que verían tus visitantes: «' . implode('», «', $notes) . '».';
        }

        return ['errors' => $errors, 'warnings' => $warnings];
    }

    /**
     * Frases a la vista que le hablan al dueño y no al visitante («reemplázalos antes de publicar»).
     *
     * @return string[]
     */
    public static function ownerNotes(string $html): array
    {
        $text = preg_replace(['~<!--.*?-->~s', '~<(script|style)\b.*?</\1>~is', '~</(?:p|h[1-6]|li|div|summary)>~i'], [' ', ' ', "\n"], $html);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
        $notes = [];

        foreach (preg_split('~\n+~', $text) as $line) {
            $line = trim(preg_replace('~\s+~u', ' ', $line));

            if (preg_match('~antes de publicar|reempl[aá]za(?:l[oa]s?|rse)\b|contenido demo\b|lorem ipsum~iu', $line)) {
                $notes[] = \Str::limit($line, 90);
            }
        }

        return array_slice(array_values(array_unique($notes)), 0, 8);
    }
}
