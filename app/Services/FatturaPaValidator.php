<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;

final class FatturaPaValidator
{
    public static function schemaPath(): string
    {
        return App::path('resources/fatturapa/Schema_VFPR12_v1.2.3.local.xsd');
    }

    public static function officialSchemaPath(): string
    {
        return App::path('resources/fatturapa/Schema_VFPR12_v1.2.3.xsd');
    }

    /**
     * @return array{ok:bool,errors:list<string>}
     */
    public static function validate(string $xml): array
    {
        $schema = self::schemaPath();
        if (!is_file($schema)) {
            return ['ok' => false, 'errors' => ['Schema XSD FatturaPA non trovato.']];
        }
        $dom = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $loaded = $dom->loadXML($xml);
        if (!$loaded) {
            $errors = self::collectErrors();
            libxml_use_internal_errors($prev);

            return ['ok' => false, 'errors' => $errors !== [] ? $errors : ['XML non ben formato.']];
        }
        $ok = $dom->schemaValidate($schema);
        $errors = self::collectErrors();
        libxml_use_internal_errors($prev);
        if ($ok) {
            return ['ok' => true, 'errors' => []];
        }

        return ['ok' => false, 'errors' => $errors !== [] ? $errors : ['XML non conforme allo schema FatturaPA.']];
    }

    /** @return list<string> */
    private static function collectErrors(): array
    {
        $out = [];
        foreach (libxml_get_errors() as $error) {
            $msg = trim($error->message);
            if ($msg === '') {
                continue;
            }
            $out[] = 'Riga ' . $error->line . ': ' . $msg;
        }
        libxml_clear_errors();

        return $out;
    }
}
