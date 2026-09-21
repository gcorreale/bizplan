<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Account extends UserScopedModel
{
    protected static string $table = 'accounts';
    protected static array $fillable = ['user_id', 'name', 'type', 'currency', 'opening_balance', 'color', 'is_archived'];

    public static function balance(int $id, int $userId): float
    {
        $account = self::findOwned($id, $userId);
        $row = Database::fetch(
            "SELECT
                COALESCE(SUM(CASE WHEN type = 'income' THEN amount WHEN type = 'transfer_in' THEN amount ELSE 0 END), 0)
                - COALESCE(SUM(CASE WHEN type = 'expense' THEN amount WHEN type = 'transfer_out' THEN amount ELSE 0 END), 0) AS delta
             FROM transactions WHERE user_id = ? AND account_id = ?",
            [$userId, $id]
        );
        return (float) $account['opening_balance'] + (float) ($row['delta'] ?? 0);
    }
}
