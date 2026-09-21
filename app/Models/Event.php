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

    /** @return list<array<string, mixed>> */
    public static function upcoming(int $userId, int $limit = 8): array
    {
        return Database::fetchAll(
            'SELECT * FROM events WHERE user_id = ? AND start_at >= ? ORDER BY start_at ASC LIMIT ' . (int) $limit,
            [$userId, date('Y-m-d H:i:s')]
        );
    }

    /** @return list<array<string, mixed>> */
    public static function inRange(int $userId, string $from, string $to): array
    {
        return Database::fetchAll(
            'SELECT * FROM events WHERE user_id = ? AND start_at >= ? AND start_at <= ? ORDER BY start_at ASC',
            [$userId, $from, $to]
        );
    }
}
