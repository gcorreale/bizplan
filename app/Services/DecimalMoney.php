<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Aritmetica decimale per importi fiscali (bcmath). Nessun float nei calcoli.
 */
final class DecimalMoney
{
    public static function of(mixed $value, int $scale = 8): string
    {
        if (is_int($value)) {
            return bcadd((string) $value, '0', $scale);
        }
        $raw = trim((string) $value);
        $raw = str_replace(["\u{00A0}", ' ', '€'], '', $raw);
        $raw = str_replace('−', '-', $raw);
        if ($raw === '' || $raw === '-' || $raw === ',') {
            return bcadd('0', '0', $scale);
        }
        if (str_contains($raw, ',')) {
            $raw = str_replace('.', '', $raw);
            $raw = str_replace(',', '.', $raw);
        }
        if (!is_numeric($raw)) {
            return bcadd('0', '0', $scale);
        }

        return bcadd($raw, '0', $scale);
    }

    public static function add(string $a, string $b, int $scale = 8): string
    {
        return bcadd(self::of($a, $scale), self::of($b, $scale), $scale);
    }

    public static function sub(string $a, string $b, int $scale = 8): string
    {
        return bcsub(self::of($a, $scale), self::of($b, $scale), $scale);
    }

    public static function mul(string $a, string $b, int $scale = 8): string
    {
        return bcmul(self::of($a, $scale), self::of($b, $scale), $scale);
    }

    public static function div(string $a, string $b, int $scale = 8): string
    {
        $den = self::of($b, $scale);
        if (bccomp($den, '0', $scale) === 0) {
            return bcadd('0', '0', $scale);
        }

        return bcdiv(self::of($a, $scale), $den, $scale);
    }

    /** Arrotondamento half-up al centesimo, come richiesto dalle specifiche (centesimo di euro). */
    public static function round2(string $value): string
    {
        $n = self::of($value, 8);
        $sign = bccomp($n, '0', 8) < 0 ? '-' : '';
        $abs = ltrim($n, '-');
        $scaled = bcmul($abs, '100', 8);
        $truncated = bcadd($scaled, '0', 0);
        $fraction = bcsub($scaled, $truncated, 8);
        if (bccomp($fraction, '0.5', 8) >= 0) {
            $truncated = bcadd($truncated, '1', 0);
        }

        return $sign . bcdiv($truncated, '100', 2);
    }

    public static function cmp(string $a, string $b, int $scale = 2): int
    {
        return bccomp(self::of($a, $scale), self::of($b, $scale), $scale);
    }

    public static function isZero(string $value, int $scale = 2): bool
    {
        return self::cmp($value, '0', $scale) === 0;
    }

    public static function amount2(string $value): string
    {
        return self::round2($value);
    }

    public static function amount8(string $value): string
    {
        $n = self::of($value, 8);
        $trimmed = rtrim(rtrim($n, '0'), '.');
        if (!str_contains($trimmed, '.')) {
            return $trimmed . '.00';
        }
        $dec = strlen(substr(strrchr($trimmed, '.') ?: '', 1));
        if ($dec < 2) {
            return $trimmed . str_repeat('0', 2 - $dec);
        }

        return $trimmed;
    }

    public static function qty(string $value): string
    {
        return self::amount8($value);
    }

    public static function rate(string $value): string
    {
        return self::round2($value);
    }

    public static function toFloat(string $value): float
    {
        return (float) self::round2($value);
    }
}
