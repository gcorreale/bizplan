<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Contact;

final class ContactCsvImport
{
    /**
     * @return array{imported:int,skipped:int,errors:list<string>}
     */
    public static function import(int $userId, string $csv, bool $shared = false): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;
        $lines = preg_split('/\r\n|\n|\r/', $csv) ?: [];
        if ($lines === []) {
            return ['imported' => 0, 'skipped' => 0, 'errors' => ['File CSV vuoto.']];
        }
        $headerLine = (string) array_shift($lines);
        $delim = str_contains($headerLine, ';') ? ';' : ',';
        $header = str_getcsv($headerLine, $delim);
        $map = [];
        foreach ($header as $i => $name) {
            $map[self::normHeader((string) $name)] = $i;
        }
        $imported = 0;
        $skipped = 0;
        $errors = [];
        foreach ($lines as $n => $line) {
            $line = trim((string) $line);
            if ($line === '') {
                continue;
            }
            $cols = str_getcsv($line, str_contains($line, ';') ? ';' : ',');
            $get = static function (string $key) use ($map, $cols): string {
                $i = $map[$key] ?? null;
                if ($i === null) {
                    return '';
                }

                return trim((string) ($cols[$i] ?? ''));
            };
            $company = $get('ragione_sociale') ?: $get('company') ?: $get('denominazione');
            $first = $get('nome') ?: $get('first_name');
            $last = $get('cognome') ?: $get('last_name');
            if ($company === '' && $first === '' && $last === '') {
                $skipped++;
                $errors[] = 'Riga ' . ($n + 2) . ': manca denominazione o nome.';
                continue;
            }
            $vat = $get('partita_iva') ?: $get('piva') ?: $get('vat');
            $cf = $get('codice_fiscale') ?: $get('cf');
            $country = strtoupper($get('nazione') ?: $get('country') ?: 'IT') ?: 'IT';
            if ($vat !== '' && $country === 'IT' && !ItalianFiscalId::isValidVat($vat)) {
                $skipped++;
                $errors[] = 'Riga ' . ($n + 2) . ': partita IVA non valida.';
                continue;
            }
            if ($cf !== '' && !ItalianFiscalId::isValidTaxCode($cf)) {
                $skipped++;
                $errors[] = 'Riga ' . ($n + 2) . ': codice fiscale non valido.';
                continue;
            }
            $type = strtolower($get('tipo') ?: $get('subject_type') ?: 'company');
            if (!in_array($type, ['company', 'private', 'pa', 'azienda', 'privato'], true)) {
                $type = 'company';
            }
            $type = match ($type) {
                'azienda' => 'company',
                'privato' => 'private',
                default => $type,
            };
            $street = $get('indirizzo') ?: $get('address');
            $cap = $get('cap') ?: $get('postal_code');
            $city = $get('comune') ?: $get('city');
            $prov = strtoupper($get('provincia') ?: $get('province'));
            $display = $company !== '' ? $company : trim($first . ' ' . $last);
            Contact::create([
                'user_id' => $userId,
                'first_name' => $first,
                'last_name' => $last,
                'company' => $company,
                'display_as' => $display,
                'file_as_mode' => $company !== '' ? 'company' : 'last_first',
                'address' => trim($street . ' ' . $cap . ' ' . $city),
                'address_street' => $street,
                'postal_code' => $cap,
                'city' => $city,
                'province' => $prov,
                'country' => $country,
                'email' => $get('email'),
                'pec' => $get('pec'),
                'subject_type' => $type,
                'vat_number' => ItalianFiscalId::normalizeVat($vat),
                'tax_code' => ItalianFiscalId::normalizeTaxCode($cf),
                'sdi_code' => strtoupper($get('codice_sdi') ?: $get('sdi') ?: $get('codice_destinatario')),
                'shared_with_family' => $shared ? 1 : 0,
            ]);
            $imported++;
        }

        return ['imported' => $imported, 'skipped' => $skipped, 'errors' => $errors];
    }

    private static function normHeader(string $name): string
    {
        $name = strtolower(trim($name));
        $name = str_replace([' ', '-', '.'], '_', $name);

        return $name;
    }
}
