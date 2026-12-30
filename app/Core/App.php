<?php

declare(strict_types=1);

namespace App\Core;

final class App
{
    private static string $root = '';
    private static bool $booted = false;

    public static function boot(string $root): void
    {
        if (self::$booted) {
            return;
        }
        self::$root = rtrim($root, DIRECTORY_SEPARATOR);
        Env::load(self::$root);

        $debug = Env::bool('APP_DEBUG', false);
        ini_set('display_errors', $debug ? '1' : '0');
        error_reporting($debug ? E_ALL : E_ALL & ~E_NOTICE);
        ini_set('log_errors', '1');
        ini_set('error_log', self::path('storage/logs/php.log'));

        if (!Env::get('APP_KEY')) {
            $key = bin2hex(random_bytes(32));
            self::appendEnv('APP_KEY', $key);
            Env::load(self::$root);
        }

        date_default_timezone_set(Settings::get('timezone', 'Europe/Rome'));

        Session::start();
        Database::connect();
        Database::migrate();
        Settings::hydrate();
        \App\Services\Sdi\SdiConfig::ensureDefaults();

        self::$booted = true;
    }

    public static function root(): string
    {
        return self::$root;
    }

    public static function path(string $relative = ''): string
    {
        return $relative === ''
            ? self::$root
            : self::$root . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relative);
    }

    public static function url(string $path = '/'): string
    {
        $base = rtrim((string) Env::get('APP_URL', ''), '/');
        if ($base === '') {
            $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);
            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $base = ($https ? 'https://' : 'http://') . $host;
        }
        $path = '/' . ltrim($path, '/');
        return $path === '/' ? $base . '/' : $base . $path;
    }

    public static function isDebug(): bool
    {
        return Env::bool('APP_DEBUG', false);
    }

    private static function appendEnv(string $key, string $value): void
    {
        $file = self::path('.env');
        if (!is_file($file)) {
            return;
        }
        $contents = (string) file_get_contents($file);
        if (preg_match('/^' . preg_quote($key, '/') . '=/m', $contents)) {
            $contents = preg_replace('/^' . preg_quote($key, '/') . '=.*$/m', $key . '=' . $value, $contents) ?? $contents;
        } else {
            $contents .= PHP_EOL . $key . '=' . $value . PHP_EOL;
        }
        file_put_contents($file, $contents, LOCK_EX);
    }
}
