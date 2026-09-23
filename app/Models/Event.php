<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Event extends UserScopedModel
{
    protected static string $table = 'events';
    protected static array $fillable = [
        'user_id', 'member_id', 'title', 'description', 'location', 'start_at', 'end_at', 'all_day', 'color',
    ];

    /**
     * @param list<int> $userIds
     * @return list<array<string, mixed>>
     */
    public static function upcoming(array $userIds, int $limit = 8): array
    {
        if ($userIds === []) {
            return [];
        }

        return Database::fetchAll(
            'SELECT e.*, u.name AS owner_name
             FROM events e
             LEFT JOIN users u ON u.id = e.user_id
             WHERE e.user_id IN (' . self::inClause($userIds) . ') AND e.start_at >= ?
             ORDER BY e.start_at ASC
             LIMIT ' . (int) $limit,
            [...$userIds, date('Y-m-d H:i:s')]
        );
    }

    /**
     * @param list<int> $userIds
     * @return list<array<string, mixed>>
     */
    public static function inRange(array $userIds, string $from, string $to): array
    {
        if ($userIds === []) {
            return [];
        }

        return Database::fetchAll(
            'SELECT e.*, u.name AS owner_name
             FROM events e
             LEFT JOIN users u ON u.id = e.user_id
             WHERE e.user_id IN (' . self::inClause($userIds) . ') AND e.start_at >= ? AND e.start_at <= ?
             ORDER BY e.start_at ASC',
            [...$userIds, $from, $to]
        );
    }

    /** @param list<int> $ids */
    private static function inClause(array $ids): string
    {
        return implode(',', array_fill(0, count($ids), '?'));
    }
}
