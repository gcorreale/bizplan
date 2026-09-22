<?php

declare(strict_types=1);

namespace App\Core;

final class Consent
{
    public static function hasChoice(): bool
    {
        return self::raw() !== null;
    }

    public static function allows(string $category): bool
    {
        if ($category === 'necessary') {
            return true;
        }
        $choice = self::raw();
        if ($choice === null) {
            return false;
        }
        return !empty($choice[$category]);
    }

    public static function store(bool $analytics, bool $profiling): void
    {
        $secure = Env::bool('SESSION_SECURE', false)
            || ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'));
        setcookie('fp_consent', ($analytics ? '1' : '0') . '.' . ($profiling ? '1' : '0'), [
            'expires' => time() + 180 * 86400,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE['fp_consent'] = ($analytics ? '1' : '0') . '.' . ($profiling ? '1' : '0');
        Database::insert(
            'INSERT INTO cookie_choices (analytics, profiling) VALUES (?, ?)',
            [$analytics ? 1 : 0, $profiling ? 1 : 0]
        );
    }

    /** @return array{analytics: int, profiling: int, total: int} */
    public static function stats(): array
    {
        $row = Database::fetch(
            'SELECT COUNT(*) AS total,
                SUM(CASE WHEN analytics = 1 AND profiling = 1 THEN 1 ELSE 0 END) AS all_yes,
                SUM(CASE WHEN analytics = 0 AND profiling = 0 THEN 1 ELSE 0 END) AS all_no,
                SUM(analytics) AS analytics,
                SUM(profiling) AS profiling
             FROM cookie_choices'
        ) ?? [];
        return [
            'total' => (int) ($row['total'] ?? 0),
            'all_yes' => (int) ($row['all_yes'] ?? 0),
            'all_no' => (int) ($row['all_no'] ?? 0),
            'analytics' => (int) ($row['analytics'] ?? 0),
            'profiling' => (int) ($row['profiling'] ?? 0),
        ];
    }

    /** @return array{analytics: bool, profiling: bool}|null */
    private static function raw(): ?array
    {
        $value = $_COOKIE['fp_consent'] ?? '';
        if (!is_string($value) || !preg_match('/^[01]\.[01]$/', $value)) {
            return null;
        }
        [$analytics, $profiling] = explode('.', $value);
        return ['analytics' => $analytics === '1', 'profiling' => $profiling === '1'];
    }
}
