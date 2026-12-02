<?php

declare(strict_types=1);

namespace App\Core;

final class RateLimiter
{
    public static function tooMany(string $key, int $max, int $windowSeconds): bool
    {
        $hits = self::hitsInWindow($key, $windowSeconds);
        if (count($hits) >= $max) {
            return true;
        }
        $hits[] = time();
        self::writeHits($key, $hits);
        return false;
    }

    /** Conta gli hit nella finestra senza incrementare. */
    public static function count(string $key, int $windowSeconds): int
    {
        return count(self::hitsInWindow($key, $windowSeconds));
    }

    /** @return list<int> */
    private static function hitsInWindow(string $key, int $windowSeconds): array
    {
        $dir = App::path('storage/ratelimit');
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $file = $dir . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.json';
        $now = time();
        $hits = [];
        if (is_file($file)) {
            $raw = (string) file_get_contents($file);
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $hits = array_values(array_filter($decoded, static fn ($t) => is_int($t) && $t > $now - $windowSeconds));
            }
        }

        return $hits;
    }

    /** @param list<int> $hits */
    private static function writeHits(string $key, array $hits): void
    {
        $dir = App::path('storage/ratelimit');
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $file = $dir . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.json';
        file_put_contents($file, json_encode(array_values($hits)), LOCK_EX);
    }

    public static function hit(string $key): void
    {
        self::tooMany($key, PHP_INT_MAX, 3600);
    }

    public static function remainingLock(string $key): int
    {
        $dir = App::path('storage/ratelimit');
        $file = $dir . DIRECTORY_SEPARATOR . hash('sha256', $key . ':lock') . '.json';
        if (!is_file($file)) {
            return 0;
        }
        $until = (int) file_get_contents($file);
        $left = $until - time();
        return $left > 0 ? $left : 0;
    }

    public static function lock(string $key, int $seconds, ?string $associatedIp = null): void
    {
        $dir = App::path('storage/ratelimit');
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $file = $dir . DIRECTORY_SEPARATOR . hash('sha256', $key . ':lock') . '.json';
        file_put_contents($file, (string) (time() + $seconds), LOCK_EX);
        if ($associatedIp !== null && $associatedIp !== '') {
            $meta = $dir . DIRECTORY_SEPARATOR . hash('sha256', $key . ':locked_ip') . '.json';
            file_put_contents($meta, $associatedIp, LOCK_EX);
        }
    }

    public static function lockedIp(string $key): ?string
    {
        $dir = App::path('storage/ratelimit');
        $file = $dir . DIRECTORY_SEPARATOR . hash('sha256', $key . ':locked_ip') . '.json';
        if (!is_file($file)) {
            return null;
        }
        $ip = trim((string) file_get_contents($file));
        return $ip !== '' ? $ip : null;
    }

    public static function clear(string $key): void
    {
        $dir = App::path('storage/ratelimit');
        foreach ([$key, $key . ':lock', $key . ':locked_ip'] as $item) {
            $file = $dir . DIRECTORY_SEPARATOR . hash('sha256', $item) . '.json';
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    /** Sblocca tentativi/lock di login (e 2FA collegata) per identità email/username e IP. */
    public static function clearLoginLock(string $realm, array $idents, ?string $fallbackIp = null, ?int $subjectId = null): void
    {
        $ips = [];
        if ($fallbackIp !== null && $fallbackIp !== '') {
            $ips[$fallbackIp] = true;
        }
        foreach ($idents as $ident) {
            if (!is_string($ident)) {
                continue;
            }
            $normalized = strtolower(trim($ident));
            if ($normalized === '') {
                continue;
            }
            $identKey = 'login:' . $realm . ':ident:' . $normalized;
            $lockedIp = self::lockedIp($identKey);
            if ($lockedIp !== null) {
                $ips[$lockedIp] = true;
            }
            self::clear($identKey);
        }
        foreach (array_keys($ips) as $ip) {
            self::clear('login:' . $realm . ':' . $ip);
            self::clear('2fa:' . $realm . ':ip:' . $ip);
        }
        if ($subjectId !== null && $subjectId > 0) {
            self::clear('2fa:' . $realm . ':' . $subjectId);
        }
    }

    public static function isLoginLocked(string $realm, array $idents, ?string $ip = null): bool
    {
        foreach ($idents as $ident) {
            if (!is_string($ident)) {
                continue;
            }
            $normalized = strtolower(trim($ident));
            if ($normalized === '') {
                continue;
            }
            if (self::remainingLock('login:' . $realm . ':ident:' . $normalized) > 0) {
                return true;
            }
        }
        if ($ip !== null && $ip !== '' && self::remainingLock('login:' . $realm . ':' . $ip) > 0) {
            return true;
        }
        return false;
    }
}
