<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Account extends UserScopedModel
{
    protected static string $table = 'accounts';
    protected static array $fillable = ['user_id', 'name', 'type', 'currency', 'opening_balance', 'balance_adjustment', 'color', 'is_archived'];

    public static function balance(int $id, int $userId, ?string $asOf = null, int $viewerId = 0): float
    {
        $account = self::findOwned($id, $userId);

        return (float) $account['opening_balance']
            + (float) ($account['balance_adjustment'] ?? 0)
            + self::movementDelta($id, $userId, $asOf, $viewerId);
    }

    /**
     * Salva saldo iniziale e saldo di oggi come valori distinti.
     * I movimenti restano: la differenza finisce in balance_adjustment.
     */
    public static function syncBalances(int $id, int $userId, float $opening, float $current, ?string $asOf = null): void
    {
        self::findOwned($id, $userId);
        $openingCents = self::cents($opening);
        $currentCents = self::cents($current);
        $deltaCents = self::cents(self::movementDelta($id, $userId, $asOf));
        self::updateById($id, [
            'opening_balance' => $openingCents / 100,
            'balance_adjustment' => ($currentCents - $openingCents - $deltaCents) / 100,
        ]);
    }

    public static function movementDelta(int $id, int $userId, ?string $asOf = null, int $viewerId = 0): float
    {
        $asOf ??= date('Y-m-d');
        $hidden = '';
        $hiddenParams = [];
        if ($viewerId > 0) {
            $hidden = ' AND (hide_from_family = 0 OR user_id = ?)';
            $hiddenParams = [$viewerId];
        }
        $row = Database::fetch(
            "SELECT
                COALESCE(SUM(CASE WHEN type = 'income' AND user_id = ? AND account_id = ? THEN amount ELSE 0 END), 0)
                - COALESCE(SUM(CASE WHEN type = 'expense' AND user_id = ? AND account_id = ? THEN amount ELSE 0 END), 0)
                - COALESCE(SUM(CASE WHEN type = 'savings' AND user_id = ? AND account_id = ? THEN amount ELSE 0 END), 0)
                + COALESCE(SUM(CASE WHEN type = 'withdrawal' AND COALESCE(to_cash, 0) = 0 AND user_id = ? AND account_id = ? THEN amount ELSE 0 END), 0)
                - COALESCE(SUM(CASE WHEN type = 'transfer' AND user_id = ? AND account_id = ? THEN amount ELSE 0 END), 0)
                + COALESCE(SUM(CASE WHEN type = 'transfer' AND transfer_to_account_id = ? THEN amount ELSE 0 END), 0) AS delta
             FROM transactions
             WHERE occurred_on <= ?
               AND ((user_id = ? AND account_id = ?) OR (type = 'transfer' AND transfer_to_account_id = ?)){$hidden}",
            [$userId, $id, $userId, $id, $userId, $id, $userId, $id, $userId, $id, $id, $asOf, $userId, $id, $id, ...$hiddenParams]
        );

        return (float) ($row['delta'] ?? 0);
    }

    private static function cents(float $amount): int
    {
        return (int) round($amount * 100);
    }

    public static function availableTotal(int $userId, ?string $asOf = null, int $viewerId = 0): float
    {
        $asOf ??= date('Y-m-d');
        $total = 0.0;
        foreach (self::forUser($userId) as $account) {
            if ((int) $account['is_archived'] === 1) {
                continue;
            }
            $total += self::balance((int) $account['id'], $userId, $asOf, $viewerId);
        }

        return $total;
    }

    public static function transactionCount(int $id, int $userId): int
    {
        $row = Database::fetch(
            'SELECT COUNT(*) AS c FROM transactions WHERE account_id = ? AND user_id = ?',
            [$id, $userId]
        );

        return (int) ($row['c'] ?? 0);
    }

    public static function deleteOwned(int $id, int $userId): void
    {
        self::findOwned($id, $userId);
        if (self::transactionCount($id, $userId) > 0) {
            throw new \RuntimeException('Questo conto ha dei movimenti. Elimina quei movimenti prima di cancellare il conto.');
        }
        $deleted = Database::execute('DELETE FROM ' . static::$table . ' WHERE id = ? AND user_id = ?', [$id, $userId]);
        if ($deleted < 1) {
            \App\Core\Response::abort(404, 'Risorsa non trovata.');
        }
    }
}
