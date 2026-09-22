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

    public static function sumForUsers(array $ids, string $type, string $from, string $to): float
    {
        if ($ids === []) {
            return 0.0;
        }
        $in = self::inClause($ids);
        $row = Database::fetch(
            "SELECT COALESCE(SUM(amount), 0) AS total FROM transactions WHERE user_id IN ($in) AND type = ? AND occurred_on >= ? AND occurred_on <= ?",
            [...$ids, $type, $from, $to]
        );
        return (float) ($row['total'] ?? 0);
    }

    /** @param list<int> $ids */
    public static function recentForUsers(array $ids, int $limit = 12): array
    {
        if ($ids === []) {
            return [];
        }
        $in = self::inClause($ids);
        return Database::fetchAll(
            "SELECT t.*, a.name AS account_name, c.name AS category_name, c.color AS category_color, u.name AS owner_name
             FROM transactions t
             LEFT JOIN accounts a ON a.id = t.account_id
             LEFT JOIN categories c ON c.id = t.category_id
             LEFT JOIN users u ON u.id = t.user_id
             WHERE t.user_id IN ($in)
             ORDER BY t.occurred_on DESC, t.id DESC
             LIMIT " . (int) $limit,
            $ids
        );
    }

    /**
     * @param list<int> $ids
     * @param array{type?:string,from?:string,to?:string,user_id?:int,q?:string,sort?:string,dir?:string} $filters
     * @return list<array<string, mixed>>
     */
    public static function filtered(array $ids, array $filters, int $limit = 300): array
    {
        if ($ids === []) {
            return [];
        }
        $params = $ids;
        $sql = 'SELECT t.*, a.name AS account_name, c.name AS category_name, u.name AS owner_name
                FROM transactions t
                LEFT JOIN accounts a ON a.id = t.account_id
                LEFT JOIN categories c ON c.id = t.category_id
                LEFT JOIN users u ON u.id = t.user_id
                WHERE t.user_id IN (' . self::inClause($ids) . ')';
        if (in_array($filters['type'] ?? '', ['income', 'expense'], true)) {
            $sql .= ' AND t.type = ?';
            $params[] = $filters['type'];
        }
        if (($filters['from'] ?? '') !== '') {
            $sql .= ' AND t.occurred_on >= ?';
            $params[] = $filters['from'];
        }
        if (($filters['to'] ?? '') !== '') {
            $sql .= ' AND t.occurred_on <= ?';
            $params[] = $filters['to'];
        }
        $member = (int) ($filters['user_id'] ?? 0);
        if ($member > 0 && in_array($member, $ids, true)) {
            $sql .= ' AND t.user_id = ?';
            $params[] = $member;
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $sql .= ' AND t.description LIKE ?';
            $params[] = '%' . $q . '%';
        }
        $columns = [
            'occurred_on' => 't.occurred_on',
            'description' => 't.description',
            'owner' => 'u.name',
            'account' => 'a.name',
            'amount' => 't.amount',
        ];
        $sort = $columns[$filters['sort'] ?? ''] ?? 't.occurred_on';
        $dir = ($filters['dir'] ?? '') === 'asc' ? 'ASC' : 'DESC';
        $sql .= ' ORDER BY ' . $sort . ' ' . $dir . ', t.id DESC LIMIT ' . (int) $limit;
        return Database::fetchAll($sql, $params);
    }

    public static function globalSum(string $type, string $from, string $to): float
    {
        $row = Database::fetch(
            'SELECT COALESCE(SUM(amount), 0) AS total FROM transactions WHERE type = ? AND occurred_on >= ? AND occurred_on <= ?',
            [$type, $from, $to]
        );
        return (float) ($row['total'] ?? 0);
    }

    /** @return list<array<string, mixed>> */
    public static function globalByCategory(string $type, string $from, string $to): array
    {
        return Database::fetchAll(
            "SELECT COALESCE(c.name, 'Senza categoria') AS name,
                    COALESCE(MAX(c.color), '#8A8178') AS color,
                    COALESCE(SUM(t.amount), 0) AS total
             FROM transactions t
             LEFT JOIN categories c ON c.id = t.category_id
             WHERE t.type = ? AND t.occurred_on >= ? AND t.occurred_on <= ?
             GROUP BY COALESCE(c.name, 'Senza categoria')
             ORDER BY total DESC",
            [$type, $from, $to]
        );
    }

    /** @param list<int> $ids @return list<array{ym:string,label:string,income:float,expense:float}> */
    public static function monthly(array $ids, int $months = 6): array
    {
        $start = date('Y-m-01', strtotime('-' . ($months - 1) . ' months') ?: time());
        $map = [];
        if ($ids !== []) {
            $rows = Database::fetchAll(
                'SELECT substr(occurred_on, 1, 7) AS ym, type, COALESCE(SUM(amount), 0) AS total
                 FROM transactions
                 WHERE user_id IN (' . self::inClause($ids) . ') AND occurred_on >= ?
                 GROUP BY ym, type',
                [...$ids, $start]
            );
            foreach ($rows as $row) {
                $map[$row['ym']][$row['type']] = (float) $row['total'];
            }
        }
        $labels = [1 => 'Gen', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mag', 6 => 'Giu', 7 => 'Lug', 8 => 'Ago', 9 => 'Set', 10 => 'Ott', 11 => 'Nov', 12 => 'Dic'];
        $out = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $stamp = strtotime("-$i months") ?: time();
            $ym = date('Y-m', $stamp);
            $out[] = [
                'ym' => $ym,
                'label' => $labels[(int) date('n', $stamp)] ?? $ym,
                'income' => $map[$ym]['income'] ?? 0.0,
                'expense' => $map[$ym]['expense'] ?? 0.0,
            ];
        }
        return $out;
    }

    /** @param list<int> $ids @return list<array<string, mixed>> */
    public static function byCategory(array $ids, string $type, string $from, string $to): array
    {
        if ($ids === []) {
            return [];
        }
        return Database::fetchAll(
            "SELECT COALESCE(c.name, 'Senza categoria') AS name,
                    COALESCE(MAX(c.color), '#8A8178') AS color,
                    COALESCE(SUM(t.amount), 0) AS total
             FROM transactions t
             LEFT JOIN categories c ON c.id = t.category_id
             WHERE t.user_id IN (" . self::inClause($ids) . ") AND t.type = ? AND t.occurred_on >= ? AND t.occurred_on <= ?
             GROUP BY COALESCE(c.name, 'Senza categoria')
             ORDER BY total DESC
             LIMIT 8",
            [...$ids, $type, $from, $to]
        );
    }

    /** @param list<int> $ids @return list<array<string, mixed>> */
    public static function byMember(array $ids, string $from, string $to): array
    {
        if ($ids === []) {
            return [];
        }
        return Database::fetchAll(
            "SELECT u.id, u.name,
                    COALESCE(SUM(CASE WHEN t.type = 'income' THEN t.amount ELSE 0 END), 0) AS income,
                    COALESCE(SUM(CASE WHEN t.type = 'expense' THEN t.amount ELSE 0 END), 0) AS expense
             FROM users u
             LEFT JOIN transactions t ON t.user_id = u.id AND t.occurred_on >= ? AND t.occurred_on <= ?
             WHERE u.id IN (" . self::inClause($ids) . ')
             GROUP BY u.id, u.name
             ORDER BY u.name ASC',
            [$from, $to, ...$ids]
        );
    }

    /** @param list<int> $ids */
    private static function inClause(array $ids): string
    {
        return implode(',', array_fill(0, count($ids), '?'));
    }
}
