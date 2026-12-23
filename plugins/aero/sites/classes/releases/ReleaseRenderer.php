<?php namespace Aero\Sites\Classes\Releases;

use Aero\Sites\Models\ContactConfig;
use Aero\Sites\Models\Release;
use Aero\Sites\Models\Tenant;

/**
 * Convierte el index.html de una versión en la portada: apunta sus rutas
 * relativas a los archivos de la versión y rellena los huecos data-aero con lo
 * real del tenant.
 */
class ReleaseRenderer
{
    public static function html(Release $release, Tenant $tenant): string
    {
        $file = $release->file('index.html');
        if (!is_file($file)) {
            return '';
        }

        $html = static::rewriteUrls((string) file_get_contents($file), $release);

        return static::fillSlots($html, $tenant);
    }

    public static function assetBase(Release $release): string
    {
        return '/_sitio/' . $release->id . '/' . $release->key . '/';
    }

    public static function rewriteUrls(string $html, Release $release): string
    {
        $base = static::assetBase($release);
        $fix = function (string $url) use ($base, $release): string {
            $url = trim($url);

            if (preg_match('~^(?:\./)?index\.html?(#.*)?$~i', $url, $m)) {
                return '/' . ($m[1] ?? '');
            }
            // Anclas, consultas, esquemas (https:, mailto:, data:) y protocolo relativo quedan igual.
            if ($url === '' || preg_match('~^(?:#|\?|//|[a-z][a-z0-9+.\-]*:)~i', $url)) {
                return $url;
            }
            // Una ruta absoluta solo se toma del sitio subido si el archivo existe ahí.
            if (str_starts_with($url, '/')) {
                $path = strtok(ltrim($url, '/'), '?#');
                return $path !== false && !str_contains($path, '..') && is_file($release->file($path)) ? $base . ltrim($url, '/') : $url;
            }

            return $base . preg_replace('~^\./~', '', $url);
        };

        $html = preg_replace_callback(
            '~(\s(?:src|href|poster|data-src)\s*=\s*)(["\'])(.*?)\2~is',
            fn ($m) => $m[1] . $m[2] . $fix($m[3]) . $m[2],
            $html
        );

        $html = preg_replace_callback(
            '~(\s(?:srcset|imagesrcset)\s*=\s*)(["\'])(.*?)\2~is',
            function ($m) use ($fix) {
                $parts = array_map(function ($part) use ($fix) {
                    $pieces = preg_split('~\s+~', trim($part), 2);
                    $pieces[0] = $fix($pieces[0]);
                    return implode(' ', $pieces);
                }, explode(',', $m[3]));

                return $m[1] . $m[2] . implode(', ', $parts) . $m[2];
            },
            $html
        );

        return preg_replace_callback(
            '~url\(\s*(["\']?)(?!data:)([^"\')]+)\1\s*\)~i',
            fn ($m) => 'url(' . $m[1] . $fix($m[2]) . $m[1] . ')',
            $html
        );
    }

    public static function fillSlots(string $html, Tenant $tenant): string
    {
        $contact = ContactConfig::where('tenant_id', $tenant->id)->first();

        // <x data-aero="nombre" ...></x> vacío: se rellena conservando la etiqueta y sus clases.
        return preg_replace_callback(
            '~(<([a-z][a-z0-9]*)\b[^>]*\sdata-aero\s*=\s*["\'](contacto|whatsapp|menu)["\'][^>]*>)(.*?)(</\2>)~is',
            function ($m) use ($tenant, $contact) {
                [$all, $open, $tag, $slot, $inner, $close] = $m;

                if ($slot === 'contacto') {
                    $enabled = !$contact || ($contact->contact_enabled && ($contact->form_enabled ?? true));
                    return $open . ($enabled ? static::contactForm() : '') . $close;
                }

                if ($slot === 'whatsapp') {
                    $link = $contact?->whatsapp_link;
                    if (!$link) {
                        return '';
                    }
                    if (strtolower($tag) === 'a') {
                        $open = preg_replace('~\shref\s*=\s*(["\']).*?\1~i', '', $open);
                        $open = substr($open, 0, -1) . ' href="' . e($link) . '" rel="noopener">';
                        return $open . (trim($inner) !== '' ? $inner : 'WhatsApp') . $close;
                    }
                    return $open . '<a href="' . e($link) . '" rel="noopener">Escríbenos por WhatsApp</a>' . $close;
                }

                $links = '';
                foreach ($tenant->pages()->published()->where('slug', '!=', '')->where('show_in_menu', true)->orderBy('sort_order')->get() as $page) {
                    $links .= '<a href="/' . e($page->slug) . '">' . e($page->title) . '</a>';
                }

                return $open . $inner . $links . $close;
            },
            $html
        );
    }

    protected static function contactForm(): string
    {
        return <<<'HTML'
<form method="post" action="/_sitio/contacto" data-aero-form>
<label>Nombre <input type="text" name="nombre" autocomplete="name" required maxlength="100"></label>
<label>Teléfono <input type="tel" name="telefono" autocomplete="tel" required maxlength="30"></label>
<label>Mensaje <textarea name="mensaje" rows="4" required minlength="5" maxlength="2000"></textarea></label>
<input type="text" name="sitio_web" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px">
<button type="submit">Enviar</button>
<p data-aero-aviso role="status"></p>
</form>
<script>
(function(){var f=document.currentScript.previousElementSibling;f.addEventListener('submit',function(e){e.preventDefault();
var b=f.querySelector('button[type=submit]'),a=f.querySelector('[data-aero-aviso]');b.disabled=true;a.textContent='Enviando…';
fetch(f.action,{method:'POST',body:new FormData(f),headers:{Accept:'application/json'}}).then(function(r){return r.json().then(function(d){return{ok:r.ok,d:d}})})
.then(function(x){a.textContent=x.d.message;if(x.ok)f.reset()}).catch(function(){a.textContent='No se pudo enviar. Intenta otra vez.'}).then(function(){b.disabled=false})})})();
</script>
HTML;
    }
}
