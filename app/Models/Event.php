<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Event extends UserScopedModel
{
    protected static string $table = 'events';
    protected static array $fillable = [
        'user_id', 'member_id', 'interested_user_id', 'shared_with_family',
        'title', 'description', 'location', 'start_at', 'end_at', 'all_day', 'color',
        'remind_before_minutes',
    ];

    /**
     * I propri avvenimenti si vedono sempre. Quelli degli altri solo se condivisi.
     *
     * @param list<int> $userIds
     * @return list<array<string, mixed>>
     */
    public static function upcoming(array $userIds, int $viewerId, int $limit = 8): array
    {
        if ($userIds === []) {
            return [];
        }

        return Database::fetchAll(
            'SELECT e.*, u.name AS owner_name, iu.name AS interested_name
             FROM events e
             LEFT JOIN users u ON u.id = e.user_id
             LEFT JOIN users iu ON iu.id = e.interested_user_id
             WHERE e.user_id IN (' . self::inClause($userIds) . ')
               AND (e.user_id = ? OR e.shared_with_family = 1)
               AND e.start_at >= ?
             ORDER BY e.start_at ASC
             LIMIT ' . (int) $limit,
            [...$userIds, $viewerId, date('Y-m-d H:i:s')]
        );
    }

    /**
     * @param list<int> $userIds
     * @return list<array<string, mixed>>
     */
    public static function inRange(array $userIds, string $from, string $to, int $viewerId): array
    {
        if ($userIds === []) {
            return [];
        }

        return Database::fetchAll(
            'SELECT e.*, u.name AS owner_name, iu.name AS interested_name
             FROM events e
             LEFT JOIN users u ON u.id = e.user_id
             LEFT JOIN users iu ON iu.id = e.interested_user_id
             WHERE e.user_id IN (' . self::inClause($userIds) . ')
               AND (e.user_id = ? OR e.shared_with_family = 1)
               AND e.start_at >= ? AND e.start_at <= ?
             ORDER BY e.start_at ASC',
            [...$userIds, $viewerId, $from, $to]
        );
    }

    /** @param list<int> $ids */
    private static function inClause(array $ids): string
    {
        return implode(',', array_fill(0, count($ids), '?'));
    }
}
