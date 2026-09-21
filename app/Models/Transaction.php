<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Transaction extends UserScopedModel
{
    protected static string $table = 'transactions';
    protected static array $fillable = [
        'user_id', 'account_id', 'category_id', 'member_id', 'type', 'amount', 'description', 'occurred_on',
    ];

    /** @return list<array<string, mixed>> */
    public static function recent(int $userId, int $limit = 12): array
    {
        return Database::fetchAll(
            'SELECT t.*, a.name AS account_name, c.name AS category_name
             FROM transactions t
             LEFT JOIN accounts a ON a.id = t.account_id
             LEFT JOIN categories c ON c.id = t.category_id
             WHERE t.user_id = ?
             ORDER BY t.occurred_on DESC, t.id DESC
             LIMIT ' . (int) $limit,
            [$userId]
        );
    }

    public static function sumForPeriod(int $userId, string $type, string $from, string $to): float
    {
        $row = Database::fetch(
            'SELECT COALESCE(SUM(amount), 0) AS total FROM transactions WHERE user_id = ? AND type = ? AND occurred_on >= ? AND occurred_on <= ?',
            [$userId, $type, $from, $to]
        );
        return (float) ($row['total'] ?? 0);
    }

    public static function spentInCategory(int $userId, int $categoryId, string $from, string $to): float
    {
        $row = Database::fetch(
            'SELECT COALESCE(SUM(amount), 0) AS total FROM transactions WHERE user_id = ? AND category_id = ? AND type = ? AND occurred_on >= ? AND occurred_on <= ?',
            [$userId, $categoryId, 'expense', $from, $to]
        );
        return (float) ($row['total'] ?? 0);
    }
}
