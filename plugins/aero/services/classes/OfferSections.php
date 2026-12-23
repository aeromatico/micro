<?php namespace Aero\Services\Classes;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Convierte el HTML de una oferta (una <section> por bloque, como lo arma
 * OfferBuilder) en datos planos, para que otro sitio lo dibuje con su diseño.
 *
 * Tipos: intro (título y texto), notice (destacado sin título), cards, usecases,
 * faq y text. La sección «Documentación» se omite: la ficha ya manda sus enlaces.
 */
class OfferSections
{
    public static function parse(string $html): array
    {
        if (trim($html) === '') {
            return [];
        }

        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>');
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($doc);
        $out = [];

        foreach ($xpath->query('//body/section') as $section) {
            $block = self::block($xpath, $section);

            if ($block) {
                $out[] = $block;
            }
        }

        return $out;
    }

    protected static function block(DOMXPath $xpath, DOMElement $section): ?array
    {
        $text = fn ($node) => $node ? trim(preg_replace('/\s+/u', ' ', $node->textContent)) : '';
        $first = fn (string $query, DOMElement $in) => $xpath->query($query, $in)->item(0);
        $all = fn (string $query) => iterator_to_array($xpath->query($query, $section));

        $title = $text($first('./h2', $section));

        if ($title === 'Documentación') {
            return null;
        }

        if ($h1 = $first('./h1', $section)) {
            return ['type' => 'intro', 'title' => $text($h1), 'lead' => $text($first('./p', $section)), 'items' => []];
        }

        if ($details = $all('.//details')) {
            return ['type' => 'faq', 'title' => $title, 'lead' => '', 'items' => array_map(fn ($d) => [
                'title' => $text($first('./summary', $d)),
                'text'  => implode("\n", array_map($text, iterator_to_array($xpath->query('./p|./ul/li', $d)))),
            ], $details)];
        }

        if ($cases = $all('.//li[@data-usecase]')) {
            return ['type' => 'usecases', 'title' => $title, 'lead' => $text($first('./p', $section)), 'items' => array_map(function ($li) use ($text, $first, $xpath) {
                $strong = $text($first('./strong', $li));

                // Otra forma de la oferta: título en un <p> y debajo «Problema» / «Con X».
                if ($strong === '' && ($parts = array_map($text, iterator_to_array($xpath->query('./p', $li))))) {
                    return ['title' => array_shift($parts), 'text' => implode("\n", $parts)];
                }

                return [
                    'title' => rtrim($strong, ':'),
                    'text'  => trim(mb_substr($text($li), mb_strlen($strong))),
                ];
            }, $cases)];
        }

        if ($cards = $all('./div/div[h3]')) {
            return ['type' => 'cards', 'title' => $title, 'lead' => $text($first('./p', $section)), 'items' => array_map(fn ($c) => [
                'title' => $text($first('./h3', $c)),
                'text'  => $text($first('./p', $c)),
            ], $cards)];
        }

        $paragraphs = array_map($text, $all('.//p'));

        if (!$paragraphs) {
            return null;
        }

        return $title === ''
            ? ['type' => 'notice', 'title' => array_shift($paragraphs), 'lead' => implode("\n", $paragraphs), 'items' => []]
            : ['type' => 'text', 'title' => $title, 'lead' => implode("\n", $paragraphs), 'items' => []];
    }
}
