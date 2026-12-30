<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Controlli formali di partita IVA e codice fiscale italiani
 * (algoritmi di carattere di controllo pubblicati dall'Agenzia delle Entrate).
 */
final class ItalianFiscalId
{
    public static function normalizeVat(string $value): string
    {
        $value = strtoupper(preg_replace('/\s+/', '', $value) ?? '');
        if (str_starts_with($value, 'IT')) {
            $value = substr($value, 2);
        }

        return preg_replace('/\D+/', '', $value) ?? '';
    }

    public static function normalizeTaxCode(string $value): string
    {
        return strtoupper(preg_replace('/\s+/', '', $value) ?? '');
    }

    public static function isValidVat(string $value): bool
    {
        $vat = self::normalizeVat($value);
        if (preg_match('/^\d{11}$/', $vat) !== 1) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 10; $i++) {
            $n = (int) $vat[$i];
            if ($i % 2 === 1) {
                $n *= 2;
                if ($n > 9) {
                    $n -= 9;
                }
            }
            $sum += $n;
        }
        $check = (10 - ($sum % 10)) % 10;

        return $check === (int) $vat[10];
    }

    public static function isValidTaxCode(string $value): bool
    {
        $cf = self::normalizeTaxCode($value);
        if (preg_match('/^\d{11}$/', $cf) === 1) {
            return self::isValidVat($cf);
        }
        if (preg_match('/^[A-Z]{6}[0-9LMNPQRSTUV]{2}[ABCDEHLMPRST][0-9LMNPQRSTUV]{2}[A-Z][0-9LMNPQRSTUV]{3}[A-Z]$/', $cf) !== 1) {
            return false;
        }
        $odd = [
            '0' => 1, '1' => 0, '2' => 5, '3' => 7, '4' => 9, '5' => 13, '6' => 15, '7' => 17, '8' => 19, '9' => 21,
            'A' => 1, 'B' => 0, 'C' => 5, 'D' => 7, 'E' => 9, 'F' => 13, 'G' => 15, 'H' => 17, 'I' => 19, 'J' => 21,
            'K' => 2, 'L' => 4, 'M' => 18, 'N' => 20, 'O' => 11, 'P' => 3, 'Q' => 6, 'R' => 8, 'S' => 12, 'T' => 14,
            'U' => 16, 'V' => 10, 'W' => 22, 'X' => 25, 'Y' => 24, 'Z' => 23,
        ];
        $even = [
            '0' => 0, '1' => 1, '2' => 2, '3' => 3, '4' => 4, '5' => 5, '6' => 6, '7' => 7, '8' => 8, '9' => 9,
            'A' => 0, 'B' => 1, 'C' => 2, 'D' => 3, 'E' => 4, 'F' => 5, 'G' => 6, 'H' => 7, 'I' => 8, 'J' => 9,
            'K' => 10, 'L' => 11, 'M' => 12, 'N' => 13, 'O' => 14, 'P' => 15, 'Q' => 16, 'R' => 17, 'S' => 18, 'T' => 19,
            'U' => 20, 'V' => 21, 'W' => 22, 'X' => 23, 'Y' => 24, 'Z' => 25,
        ];
        $sum = 0;
        for ($i = 0; $i < 15; $i++) {
            $ch = $cf[$i];
            $sum += ($i % 2 === 0) ? ($odd[$ch] ?? 0) : ($even[$ch] ?? 0);
        }
        $expected = chr(($sum % 26) + ord('A'));

        return $expected === $cf[15];
    }

    public static function vatError(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (!self::isValidVat($value)) {
            return 'Partita IVA italiana non valida (formato o carattere di controllo).';
        }

        return '';
    }

    public static function taxCodeError(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (!self::isValidTaxCode($value)) {
            return 'Codice fiscale non valido (formato o carattere di controllo).';
        }

        return '';
    }
}
