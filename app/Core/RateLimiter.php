<?php

declare(strict_types=1);

namespace App\Core;

final class RateLimiter
{
    public static function tooMany(string $key, int $max, int $windowSeconds): bool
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
        if (count($hits) >= $max) {
            return true;
        }
        $hits[] = $now;
        file_put_contents($file, json_encode($hits), LOCK_EX);
        return false;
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

    public static function lock(string $key, int $seconds): void
    {
        $dir = App::path('storage/ratelimit');
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $file = $dir . DIRECTORY_SEPARATOR . hash('sha256', $key . ':lock') . '.json';
        file_put_contents($file, (string) (time() + $seconds), LOCK_EX);
    }

    public static function clear(string $key): void
    {
        $dir = App::path('storage/ratelimit');
        foreach ([$key, $key . ':lock'] as $item) {
            $file = $dir . DIRECTORY_SEPARATOR . hash('sha256', $item) . '.json';
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }
}
