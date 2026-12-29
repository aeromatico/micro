<?php namespace Aero\Viral\Classes\Logo;

use DOMDocument;
use DOMElement;
use RuntimeException;

/** El SVG lo escribe un modelo (a partir de texto de un usuario): solo pasa lo que dibuja. */
class SvgSanitizer
{
    protected const ELEMENTS = ['svg', 'g', 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon', 'defs', 'linearGradient', 'radialGradient', 'stop', 'clipPath', 'mask', 'title'];

    protected const ATTRIBUTES = ['id', 'viewBox', 'width', 'height', 'd', 'fill', 'fill-rule', 'fill-opacity', 'clip-rule', 'clip-path', 'mask', 'stroke', 'stroke-width',
        'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'stroke-opacity', 'opacity', 'transform', 'cx', 'cy', 'r', 'rx', 'ry', 'x', 'y', 'x1', 'y1', 'x2', 'y2',
        'points', 'offset', 'stop-color', 'stop-opacity', 'gradientUnits', 'gradientTransform', 'fx', 'fy', 'maskUnits', 'clipPathUnits', 'preserveAspectRatio'];

    public static function clean(string $svg): string
    {
        $svg = trim(preg_replace('/^\s*<\?xml[^>]*\?>/', '', $svg));
        if (strlen($svg) > 300000 || stripos($svg, '<!DOCTYPE') !== false || stripos($svg, '<!ENTITY') !== false) {
            throw new RuntimeException('SVG no admitido.');
        }
        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $ok = $svg !== '' && $doc->loadXML($svg, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $ok ? $doc->documentElement : null;
        if (!$root || $root->localName !== 'svg' || !preg_match('/^[\d.\-\s,]+$/', $root->getAttribute('viewBox'))) {
            throw new RuntimeException('El SVG no es válido.');
        }
        self::scrub($root);

        $body = '';
        foreach ($root->childNodes as $child) {
            $body .= $doc->saveXML($child);
        }
        $attributes = '';
        foreach ($root->attributes as $a) {
            if (!in_array($a->nodeName, ['width', 'height'], true)) {
                $attributes .= ' ' . $a->nodeName . '="' . htmlspecialchars($a->value, ENT_QUOTES | ENT_XML1) . '"';
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg"' . $attributes . '>' . $body . '</svg>';
    }

    protected static function scrub(DOMElement $node): void
    {
        foreach (iterator_to_array($node->attributes) as $a) {
            $value = $a->value;
            $bad = !in_array($a->nodeName, self::ATTRIBUTES, true)
                || (stripos($value, 'url') !== false && !preg_match('/^url\(#[\w\-]+\)$/', trim($value)))
                || preg_match('/javascript:|data:|\\\\|&|</i', $value);
            if ($bad) {
                $node->removeAttributeNode($a);
            }
        }
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMElement && $child->namespaceURI === $node->namespaceURI && in_array($child->nodeName, self::ELEMENTS, true)) {
                self::scrub($child);
            } elseif (!($child->nodeType === XML_TEXT_NODE && $node->nodeName === 'title')) {
                $node->removeChild($child);
            }
        }
    }

    /** Versión a una tinta (negro o blanco): sustituye todos los colores, conserva «none» y las máscaras. */
    public static function mono(string $svg, string $color): string
    {
        $doc = new DOMDocument();
        $doc->loadXML($svg, LIBXML_NONET);
        $root = $doc->documentElement;
        if (!$root->hasAttribute('fill')) {
            $root->setAttribute('fill', $color);
        }
        foreach ($doc->getElementsByTagName('*') as $node) {
            for ($p = $node; $p instanceof DOMElement; $p = $p->parentNode) {
                if ($p->nodeName === 'mask') {
                    continue 2;
                }
            }
            foreach (['fill', 'stroke', 'stop-color'] as $name) {
                if ($node->hasAttribute($name) && $node->getAttribute($name) !== 'none') {
                    // Un blanco sobre color es un hueco: en una tinta se invierte.
                    $light = preg_match('/^(#fff(fff)?|white|rgb\(\s*2[45]\d\s*,\s*2[45]\d\s*,\s*2[45]\d\s*\))$/i', $node->getAttribute($name)) && $node !== $root;
                    $node->setAttribute($name, $light ? ($color === '#ffffff' ? '#000000' : '#ffffff') : $color);
                }
            }
        }

        return $doc->saveXML($root);
    }
}
