<?php

declare(strict_types=1);

namespace App\Core;

final class GeoIp
{
    public static function country(string $ip): string
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return '';
        }
        if (strlen($packed) === 16 && str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
            $packed = substr($packed, 12);
        }
        if (strlen($packed) === 4) {
            if (self::isPrivateV4($packed)) {
                return '';
            }

            return self::search('ipv4', $packed, 4);
        }
        if (self::isPrivateV6($packed)) {
            return '';
        }

        return self::search('ipv6', substr($packed, 0, 8), 8);
    }

    private static function search(string $name, string $key, int $keyLen): string
    {
        $file = self::binary($name);
        if ($file === null) {
            return '';
        }
        $record = ($keyLen * 2) + 2;
        $size = (int) filesize($file);
        if ($size < $record) {
            return '';
        }
        $fh = fopen($file, 'rb');
        if ($fh === false) {
            return '';
        }
        $count = intdiv($size, $record);
        $lo = 0;
        $hi = $count - 1;
        $found = '';
        while ($lo <= $hi) {
            $mid = intdiv($lo + $hi, 2);
            fseek($fh, $mid * $record);
            $row = fread($fh, $record);
            if (!is_string($row) || strlen($row) < $record) {
                break;
            }
            $start = substr($row, 0, $keyLen);
            $end = substr($row, $keyLen, $keyLen);
            if ($key < $start) {
                $hi = $mid - 1;
            } elseif ($key > $end) {
                $lo = $mid + 1;
            } else {
                $found = substr($row, $keyLen * 2, 2);
                break;
            }
        }
        fclose($fh);

        return preg_match('/^[a-z]{2}$/', $found) ? $found : '';
    }

    private static function binary(string $name): ?string
    {
        $gz = App::path('database/geo/' . $name . '.bin.gz');
        $bin = App::path('storage/cache/' . $name . '.bin');
        if (is_file($bin) && (!is_file($gz) || filemtime($bin) >= filemtime($gz))) {
            return $bin;
        }
        if (!is_file($gz)) {
            return is_file($bin) ? $bin : null;
        }
        $raw = @gzdecode((string) file_get_contents($gz));
        if (!is_string($raw) || $raw === '') {
            return is_file($bin) ? $bin : null;
        }
        $dir = dirname($bin);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        if (@file_put_contents($bin, $raw) !== false && is_file($bin)) {
            return $bin;
        }
        // Se storage/cache non è scrivibile (aaPanel), usa un file temporaneo.
        $tmp = sys_get_temp_dir() . '/familyplan-' . $name . '.bin';
        if ((!is_file($tmp) || filemtime($tmp) < filemtime($gz)) && @file_put_contents($tmp, $raw) === false) {
            return null;
        }

        return is_file($tmp) ? $tmp : null;
    }

    private static function isPrivateV4(string $packed): bool
    {
        $n = unpack('N', $packed)[1];

        return ($n >= 0x0A000000 && $n <= 0x0AFFFFFF)
            || ($n >= 0xAC100000 && $n <= 0xAC1FFFFF)
            || ($n >= 0xC0A80000 && $n <= 0xC0A8FFFF)
            || ($n >= 0x7F000000 && $n <= 0x7FFFFFFF);
    }

    private static function isPrivateV6(string $packed): bool
    {
        return $packed === inet_pton('::1') || str_starts_with($packed, "\xfe\x80") || str_starts_with($packed, "\xfc") || str_starts_with($packed, "\xfd");
    }
}
