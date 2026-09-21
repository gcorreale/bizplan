<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Visit extends Model
{
    protected static string $table = 'visits';
    protected static array $fillable = ['path', 'method', 'ip_hash', 'user_agent', 'referer', 'user_id', 'visited_at'];

    public static function record(array $data): void
    {
        self::create($data);
    }

    public static function countSince(string $since): int
    {
        $row = Database::fetch('SELECT COUNT(*) AS c FROM visits WHERE visited_at >= ?', [$since]);
        return (int) ($row['c'] ?? 0);
    }

    /** @return list<array<string, mixed>> */
    public static function byDay(int $days = 14): array
    {
        $since = date('Y-m-d H:i:s', strtotime('-' . $days . ' days'));
        $driver = Database::driver();
        if ($driver === 'mysql') {
            $sql = "SELECT DATE(visited_at) AS day, COUNT(*) AS total FROM visits WHERE visited_at >= ? GROUP BY DATE(visited_at) ORDER BY day ASC";
        } else {
            $sql = "SELECT DATE(visited_at) AS day, COUNT(*) AS total FROM visits WHERE visited_at >= ? GROUP BY DATE(visited_at) ORDER BY day ASC";
        }
        return Database::fetchAll($sql, [$since]);
    }

    /** @return list<array<string, mixed>> */
    public static function topPages(int $limit = 10): array
    {
        return Database::fetchAll(
            'SELECT path, COUNT(*) AS total FROM visits GROUP BY path ORDER BY total DESC LIMIT ' . (int) $limit
        );
    }

    public static function uniqueIps(string $since): int
    {
        $row = Database::fetch('SELECT COUNT(DISTINCT ip_hash) AS c FROM visits WHERE visited_at >= ?', [$since]);
        return (int) ($row['c'] ?? 0);
    }
}
