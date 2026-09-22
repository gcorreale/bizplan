<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Banner extends Model
{
    protected static string $table = 'banners';

    /** @var list<string> */
    protected static array $fillable = [
        'name', 'position', 'image_path', 'target_url', 'alt_text', 'is_active', 'starts_at', 'ends_at',
    ];

    /** @return array<string, string> */
    public static function positions(): array
    {
        return [
            'public_top' => 'Sito pubblico, sotto il menu',
            'public_bottom' => 'Sito pubblico, sopra il footer',
            'app_top' => 'Area utenti, sopra ogni pagina',
            'auth_side' => 'Accesso e registrazione',
        ];
    }

    /** @return array<string, mixed>|null */
    public static function pick(string $position): ?array
    {
        if (!isset(self::positions()[$position])) {
            return null;
        }
        $today = date('Y-m-d');
        return Database::fetch(
            'SELECT * FROM banners
             WHERE position = ? AND is_active = 1 AND image_path != \'\'
               AND (starts_at IS NULL OR starts_at = \'\' OR starts_at <= ?)
               AND (ends_at IS NULL OR ends_at = \'\' OR ends_at >= ?)
             ORDER BY RANDOM() LIMIT 1',
            [$position, $today, $today]
        );
    }

    public static function track(int $id, string $type): void
    {
        if (!in_array($type, ['impression', 'click'], true)) {
            return;
        }
        Database::insert(
            'INSERT INTO banner_events (banner_id, event_type) VALUES (?, ?)',
            [$id, $type]
        );
    }

    public static function urlAllowed(string $url): bool
    {
        if ($url === '' || preg_match('/[\r\n\0]/', $url)) {
            return false;
        }
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            return true;
        }
        return (bool) preg_match('#^https?://#i', $url);
    }

    /** @param array<string, mixed> $banner */
    public static function isLive(array $banner): bool
    {
        if ((int) ($banner['is_active'] ?? 0) !== 1) {
            return false;
        }
        $today = date('Y-m-d');
        $start = (string) ($banner['starts_at'] ?? '');
        $end = (string) ($banner['ends_at'] ?? '');
        if ($start !== '' && $start > $today) {
            return false;
        }
        if ($end !== '' && $end < $today) {
            return false;
        }
        return true;
    }

    /** @return list<array<string, mixed>> */
    public static function withStats(?string $position = null): array
    {
        $sql = 'SELECT b.*,
            (SELECT COUNT(*) FROM banner_events e WHERE e.banner_id = b.id AND e.event_type = \'impression\') AS impressions,
            (SELECT COUNT(*) FROM banner_events e WHERE e.banner_id = b.id AND e.event_type = \'click\') AS clicks
            FROM banners b';
        $params = [];
        if ($position !== null && isset(self::positions()[$position])) {
            $sql .= ' WHERE b.position = ?';
            $params[] = $position;
        }
        $sql .= ' ORDER BY b.id DESC';
        return Database::fetchAll($sql, $params);
    }

    /** @return array<string, array{impressions: int, clicks: int, active: int}> */
    public static function positionStats(): array
    {
        $stats = [];
        foreach (self::positions() as $key => $label) {
            $stats[$key] = ['label' => $label, 'impressions' => 0, 'clicks' => 0, 'active' => 0];
        }
        $rows = Database::fetchAll(
            'SELECT b.position, e.event_type, COUNT(*) AS total
             FROM banner_events e
             INNER JOIN banners b ON b.id = e.banner_id
             GROUP BY b.position, e.event_type'
        );
        foreach ($rows as $row) {
            $position = (string) $row['position'];
            if (!isset($stats[$position])) {
                continue;
            }
            if ($row['event_type'] === 'impression') {
                $stats[$position]['impressions'] = (int) $row['total'];
            }
            if ($row['event_type'] === 'click') {
                $stats[$position]['clicks'] = (int) $row['total'];
            }
        }
        $active = Database::fetchAll('SELECT position, COUNT(*) AS total FROM banners WHERE is_active = 1 GROUP BY position');
        foreach ($active as $row) {
            $position = (string) $row['position'];
            if (isset($stats[$position])) {
                $stats[$position]['active'] = (int) $row['total'];
            }
        }
        return $stats;
    }

    /** @return list<array{day: string, impressions: int, clicks: int}> */
    public static function daily(int $id, int $days = 14): array
    {
        $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days')) . ' 00:00:00';
        $rows = Database::fetchAll(
            'SELECT date(created_at) AS day,
                SUM(CASE WHEN event_type = \'impression\' THEN 1 ELSE 0 END) AS impressions,
                SUM(CASE WHEN event_type = \'click\' THEN 1 ELSE 0 END) AS clicks
             FROM banner_events
             WHERE banner_id = ? AND created_at >= ?
             GROUP BY day',
            [$id, $from]
        );
        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row['day']] = $row;
        }
        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $day = date('Y-m-d', strtotime('-' . $i . ' days'));
            $out[] = [
                'day' => $day,
                'impressions' => (int) ($map[$day]['impressions'] ?? 0),
                'clicks' => (int) ($map[$day]['clicks'] ?? 0),
            ];
        }
        return $out;
    }

    public static function deleteById(int $id): void
    {
        Database::execute('DELETE FROM banner_events WHERE banner_id = ?', [$id]);
        parent::deleteById($id);
    }
}
