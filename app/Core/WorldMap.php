<?php

declare(strict_types=1);

namespace App\Core;

final class WorldMap
{
    /**
     * @param array<string, int> $counts
     */
    public static function html(array $counts, string $selected, string $baseHref): string
    {
        $file = App::path('public/assets/img/world-map.svg');
        $raw = (string) file_get_contents($file);
        $raw = preg_replace('/<!DOCTYPE[^>]*>/', '', $raw) ?? $raw;
        $dom = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($raw, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if (!$loaded) {
            return '';
        }
        $svg = $dom->documentElement;
        if (!$svg instanceof \DOMElement) {
            return '';
        }
        $svg->removeAttribute('width');
        $svg->removeAttribute('height');
        $svg->setAttribute('class', 'visit-map-svg');
        $svg->setAttribute('role', 'img');
        $svg->setAttribute('aria-label', 'Mappa dei paesi');

        $max = 1;
        foreach ($counts as $total) {
            $max = max($max, (int) $total);
        }
        $nodes = [];
        foreach ($dom->getElementsByTagName('*') as $node) {
            if (!$node instanceof \DOMElement) {
                continue;
            }
            $id = strtolower($node->getAttribute('id'));
            if (preg_match('/^[a-z]{2}$/', $id)) {
                $nodes[] = $node;
            }
        }
        foreach ($nodes as $node) {
            $code = strtolower($node->getAttribute('id'));
            $total = (int) ($counts[$code] ?? 0);
            $class = 'map-country';
            if ($selected === $code) {
                $class .= ' is-on';
            } elseif ($total > 0) {
                $class .= ' is-l' . max(1, (int) ceil($total / $max * 4));
            }
            $href = $selected === $code ? $baseHref : self::withCountry($baseHref, $code);
            $link = $dom->createElementNS('http://www.w3.org/2000/svg', 'a');
            $link->setAttribute('href', $href);
            $link->setAttributeNS('http://www.w3.org/1999/xlink', 'xlink:href', $href);
            $link->setAttribute('class', $class);
            $title = $dom->createElementNS('http://www.w3.org/2000/svg', 'title');
            $title->textContent = CountryNames::label($code) . ' · ' . $total . ($total === 1 ? ' visita' : ' visite');
            $parent = $node->parentNode;
            if ($parent === null) {
                continue;
            }
            $parent->replaceChild($link, $node);
            $link->appendChild($title);
            $link->appendChild($node);
        }

        return $dom->saveXML($svg) ?: '';
    }

    private static function withCountry(string $baseHref, string $code): string
    {
        $join = str_contains($baseHref, '?') ? '&' : '?';

        return $baseHref . $join . 'paese=' . rawurlencode($code);
    }
}
