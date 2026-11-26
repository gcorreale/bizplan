<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Deadline extends UserScopedModel
{
    protected static string $table = 'deadlines';
    protected static array $fillable = [
        'user_id', 'title', 'description', 'due_on', 'amount', 'color',
        'is_active', 'alert_muted', 'shared_with_family', 'remind_before_minutes',
    ];

    /**
     * @param list<int> $userIds
     * @return list<array<string, mixed>>
     */
    public static function listed(array $userIds, int $viewerId, bool $includeInactive = true): array
    {
        if ($userIds === []) {
            return [];
        }
        $active = $includeInactive ? '' : ' AND d.is_active = 1';

        return Database::fetchAll(
            'SELECT d.*, u.name AS owner_name
             FROM deadlines d
             LEFT JOIN users u ON u.id = d.user_id
             WHERE d.user_id IN (' . self::inClause($userIds) . ')
               AND (d.user_id = ? OR d.shared_with_family = 1)' . $active . '
             ORDER BY d.is_active DESC, d.due_on ASC, d.id ASC',
            [...$userIds, $viewerId]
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
            'SELECT d.*, u.name AS owner_name
             FROM deadlines d
             LEFT JOIN users u ON u.id = d.user_id
             WHERE d.user_id IN (' . self::inClause($userIds) . ')
               AND (d.user_id = ? OR d.shared_with_family = 1)
               AND d.is_active = 1
               AND d.due_on >= ? AND d.due_on <= ?
             ORDER BY d.due_on ASC, d.id ASC',
            [...$userIds, $viewerId, $from, $to]
        );
    }

    /**
     * Scadenze attive il cui reminder è scattato (o già passate), non silenziate.
     *
     * @param list<int> $userIds
     * @return list<array<string, mixed>>
     */
    public static function alerting(array $userIds, int $viewerId, string $today, int $soonDays = 7): array
    {
        if ($userIds === []) {
            return [];
        }
        $until = (new \DateTimeImmutable($today))->modify('+' . max(0, $soonDays) . ' days')->format('Y-m-d');
        $rows = Database::fetchAll(
            'SELECT d.*, u.name AS owner_name
             FROM deadlines d
             LEFT JOIN users u ON u.id = d.user_id
             WHERE d.user_id IN (' . self::inClause($userIds) . ')
               AND (d.user_id = ? OR d.shared_with_family = 1)
               AND d.is_active = 1
               AND d.alert_muted = 0
               AND d.due_on <= ?
             ORDER BY d.due_on ASC, d.id ASC',
            [...$userIds, $viewerId, $until]
        );
        $now = time();
        $out = [];
        foreach ($rows as $row) {
            $due = strtotime((string) $row['due_on'] . ' 00:00:00') ?: 0;
            $remindAt = $due - (remind_before_normalize($row['remind_before_minutes'] ?? 0) * 60);
            if ($now >= $remindAt) {
                $out[] = $row;
            }
        }

        return $out;
    }

    /** @param list<int> $ids */
    private static function inClause(array $ids): string
    {
        return implode(',', array_fill(0, count($ids), '?'));
    }
}
