<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\App;
use App\Core\Database;
use App\Core\Response;

final class Transaction extends UserScopedModel
{
    protected static string $table = 'transactions';
    protected static array $fillable = [
        'user_id', 'account_id', 'category_id', 'member_id', 'type', 'amount', 'description', 'payment_method',
        'occurred_on', 'transfer_to_user_id', 'transfer_to_account_id', 'hide_from_family', 'to_cash',
        'commercial_doc_id', 'invoice_collection_id', 'job_id',
        'supplier_invoice_id', 'supplier_payment_id',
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

    /**
     * Spese dell'azienda nella stessa categoria, anche se ogni account ha il proprio elenco.
     *
     * @param list<int> $ids
     */
    public static function spentLikeCategory(array $ids, int $categoryId, string $from, string $to, int $viewerId = 0): float
    {
        if ($ids === []) {
            return 0.0;
        }
        $cat = Database::fetch('SELECT name FROM categories WHERE id = ?', [$categoryId]);
        $name = trim((string) ($cat['name'] ?? ''));
        if ($name === '') {
            return 0.0;
        }
        $row = Database::fetch(
            'SELECT COALESCE(SUM(t.amount), 0) AS total
             FROM transactions t
             INNER JOIN categories c ON c.id = t.category_id
             WHERE t.user_id IN (' . self::inClause($ids) . ')
               AND t.type = ?
               AND t.occurred_on >= ? AND t.occurred_on <= ?
               AND LOWER(c.name) = LOWER(?)' . self::familyVisible('t.', $viewerId)[0],
            [...$ids, 'expense', $from, $to, $name, ...self::familyVisible('t.', $viewerId)[1]]
        );

        return (float) ($row['total'] ?? 0);
    }

    public static function sumForUsers(array $ids, string $type, string $from, string $to, int $viewerId = 0, string $category = ''): float
    {
        if ($ids === []) {
            return 0.0;
        }
        $in = self::inClause($ids);
        [$visible, $visibleParams] = self::familyVisible('', $viewerId);
        [$categorySql, $categoryParams] = self::categoryFilter($category);
        $row = Database::fetch(
            "SELECT COALESCE(SUM(amount), 0) AS total FROM transactions WHERE user_id IN ($in) AND type = ? AND occurred_on >= ? AND occurred_on <= ?{$visible}{$categorySql}",
            [...$ids, $type, $from, $to, ...$visibleParams, ...$categoryParams]
        );
        return (float) ($row['total'] ?? 0);
    }

    /** @param list<int> $ids */
    public static function recentForUsers(array $ids, int $limit = 12, int $viewerId = 0): array
    {
        if ($ids === []) {
            return [];
        }
        $in = self::inClause($ids);
        [$visible, $visibleParams] = self::familyVisible('t.', $viewerId);
        return Database::fetchAll(
            "SELECT t.*, a.name AS account_name, c.name AS category_name, c.color AS category_color, u.name AS owner_name
             FROM transactions t
             LEFT JOIN accounts a ON a.id = t.account_id
             LEFT JOIN categories c ON c.id = t.category_id
             LEFT JOIN users u ON u.id = t.user_id
             WHERE t.user_id IN ($in){$visible}
             ORDER BY t.occurred_on DESC, t.id DESC
             LIMIT " . (int) $limit,
            [...$ids, ...$visibleParams]
        );
    }

    /**
     * @param list<int> $ids
     * @param array{type?:string,from?:string,to?:string,user_id?:int,q?:string,sort?:string,dir?:string,when?:string,today?:string,category?:string} $filters
     * @return list<array<string, mixed>>
     */
    public static function filtered(array $ids, array $filters, int $limit = 300, int $viewerId = 0): array
    {
        if ($ids === []) {
            return [];
        }
        $sql = 'SELECT t.*, a.name AS account_name, c.name AS category_name, u.name AS owner_name
                FROM transactions t
                LEFT JOIN accounts a ON a.id = t.account_id
                LEFT JOIN categories c ON c.id = t.category_id
                LEFT JOIN users u ON u.id = t.user_id
                WHERE (t.user_id IN (' . self::inClause($ids) . ') OR (t.type = \'transfer\' AND t.transfer_to_user_id IN (' . self::inClause($ids) . ')))';
        $params = [...$ids, ...$ids];
        [$visible, $visibleParams] = self::familyVisible('t.', $viewerId);
        $sql .= $visible;
        array_push($params, ...$visibleParams);
        if (($filters['type'] ?? '') === 'piggy') {
            $sql .= " AND t.type IN ('savings', 'withdrawal')";
        } elseif (in_array($filters['type'] ?? '', ['income', 'expense', 'transfer', 'savings', 'withdrawal'], true)) {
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
        $when = $filters['when'] ?? '';
        $today = $filters['today'] ?? date('Y-m-d');
        if ($when === 'previsti') {
            $sql .= ' AND t.occurred_on > ?';
            $params[] = $today;
        } elseif ($when === 'avvenuti') {
            $sql .= ' AND t.occurred_on <= ?';
            $params[] = $today;
        }
        $member = (int) ($filters['user_id'] ?? 0);
        if ($member > 0 && in_array($member, $ids, true)) {
            $sql .= ' AND (t.user_id = ? OR (t.type = \'transfer\' AND t.transfer_to_user_id = ?))';
            $params[] = $member;
            $params[] = $member;
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $sql .= ' AND t.description LIKE ?';
            $params[] = '%' . $q . '%';
        }
        [$categorySql, $categoryParams] = self::categoryFilter((string) ($filters['category'] ?? ''), 't');
        $sql .= $categorySql;
        array_push($params, ...$categoryParams);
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

    /**
     * Movimento visibile in prima nota: stesso ambito dell'elenco, con nomi di conto, categoria e autore.
     *
     * @return array<string, mixed>
     */
    public static function findVisible(int $id, int $viewerId): array
    {
        $ids = HouseholdAccess::visibleMemberIds($viewerId, 'transactions');
        if ($ids === []) {
            Response::abort(404, 'Movimento non trovato.');
        }
        $sql = 'SELECT t.*, a.name AS account_name, c.name AS category_name, u.name AS owner_name,
                       da.name AS transfer_account_name, du.name AS transfer_owner_name
                FROM transactions t
                LEFT JOIN accounts a ON a.id = t.account_id
                LEFT JOIN categories c ON c.id = t.category_id
                LEFT JOIN users u ON u.id = t.user_id
                LEFT JOIN accounts da ON da.id = t.transfer_to_account_id
                LEFT JOIN users du ON du.id = t.transfer_to_user_id
                WHERE t.id = ?
                  AND (t.user_id IN (' . self::inClause($ids) . ') OR (t.type = \'transfer\' AND t.transfer_to_user_id IN (' . self::inClause($ids) . ')))';
        $params = [$id, ...$ids, ...$ids];
        [$visible, $visibleParams] = self::familyVisible('t.', $viewerId);
        $sql .= $visible . ' LIMIT 1';
        array_push($params, ...$visibleParams);
        $row = Database::fetch($sql, $params);
        if ($row === null) {
            Response::abort(404, 'Movimento non trovato.');
        }
        $ownerId = (int) ($row['user_id'] ?? 0);
        $shared = HouseholdAccess::rowIsShared($row);
        if (!HouseholdAccess::canViewRecord($viewerId, $ownerId, 'transactions', $shared)) {
            $toUserId = (int) ($row['transfer_to_user_id'] ?? 0);
            $recipientOk = (string) ($row['type'] ?? '') === 'transfer'
                && $toUserId === $viewerId
                && in_array($toUserId, $ids, true);
            if (!$recipientOk) {
                Response::abort(404, 'Movimento non trovato.');
            }
        }

        return $row;
    }

    public static function globalSum(string $type, string $from, string $to): float
    {
        $row = Database::fetch(
            'SELECT COALESCE(SUM(amount), 0) AS total FROM transactions WHERE type = ? AND occurred_on >= ? AND occurred_on <= ?',
            [$type, $from, $to]
        );
        return (float) ($row['total'] ?? 0);
    }

    /** @return list<string> */
    public static function globalCategoryNames(): array
    {
        $rows = Database::fetchAll("SELECT DISTINCT name FROM categories WHERE TRIM(name) <> ''");
        $names = array_map(static fn (array $row): string => (string) $row['name'], $rows);
        usort($names, static fn (string $a, string $b): int => strcasecmp($a, $b));
        $missing = Database::fetch('SELECT 1 AS ok FROM transactions WHERE category_id IS NULL LIMIT 1');
        if ($missing !== null) {
            $names[] = 'Senza categoria';
        }

        return array_values(array_unique($names));
    }

    /**
     * @param list<string> $names
     * @return array{0:string,1:list<string>}
     */
    private static function categoryNameSql(array $names): array
    {
        if ($names === []) {
            return ['', []];
        }
        $placeholders = implode(',', array_fill(0, count($names), '?'));

        return [" AND COALESCE(c.name, 'Senza categoria') IN ($placeholders)", array_values($names)];
    }

    /** @param list<string> $names @return array{income:float,expense:float,income_count:int,expense_count:int} */
    public static function globalTotals(string $from, string $to, array $names = []): array
    {
        [$filter, $filterParams] = self::categoryNameSql($names);
        $row = Database::fetch(
            "SELECT
                COALESCE(SUM(CASE WHEN t.type = 'income' THEN t.amount ELSE 0 END), 0) AS income,
                COALESCE(SUM(CASE WHEN t.type = 'expense' THEN t.amount ELSE 0 END), 0) AS expense,
                COALESCE(SUM(CASE WHEN t.type = 'income' THEN 1 ELSE 0 END), 0) AS income_count,
                COALESCE(SUM(CASE WHEN t.type = 'expense' THEN 1 ELSE 0 END), 0) AS expense_count
             FROM transactions t
             LEFT JOIN categories c ON c.id = t.category_id
             WHERE t.occurred_on >= ? AND t.occurred_on <= ?{$filter}",
            [$from, $to, ...$filterParams]
        ) ?? [];

        return [
            'income' => (float) ($row['income'] ?? 0),
            'expense' => (float) ($row['expense'] ?? 0),
            'income_count' => (int) ($row['income_count'] ?? 0),
            'expense_count' => (int) ($row['expense_count'] ?? 0),
        ];
    }

    /** @return array{0:string,1:string}|null */
    public static function globalDateBounds(): ?array
    {
        $row = Database::fetch('SELECT MIN(occurred_on) AS min_d, MAX(occurred_on) AS max_d FROM transactions');
        if ($row === null || ($row['min_d'] ?? '') === '' || ($row['max_d'] ?? '') === '') {
            return null;
        }

        return [(string) $row['min_d'], (string) $row['max_d']];
    }

    /**
     * Serie globale senza alcun riferimento agli utenti.
     *
     * @param list<string> $names
     * @return list<array{key:string,label:string,income:float,expense:float}>
     */
    public static function globalSeries(string $from, string $to, string $grain, array $names = []): array
    {
        $len = match ($grain) {
            'day' => 10,
            'year' => 4,
            default => 7,
        };
        [$filter, $filterParams] = self::categoryNameSql($names);
        $rows = Database::fetchAll(
            "SELECT substr(t.occurred_on, 1, {$len}) AS bucket, t.type, COALESCE(SUM(t.amount), 0) AS total
             FROM transactions t
             LEFT JOIN categories c ON c.id = t.category_id
             WHERE t.occurred_on >= ? AND t.occurred_on <= ?{$filter}
             GROUP BY bucket, t.type",
            [$from, $to, ...$filterParams]
        );
        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row['bucket']][(string) $row['type']] = (float) $row['total'];
        }

        return self::fillSeries($map, $from, $to, $grain);
    }

    /**
     * @param list<int> $ids
     * @return list<array{key:string,label:string,income:float,expense:float}>
     */
    public static function seriesForUsers(array $ids, string $from, string $to, string $grain, int $viewerId = 0, string $category = ''): array
    {
        $map = [];
        if ($ids !== []) {
            $len = match ($grain) {
                'day' => 10,
                'year' => 4,
                default => 7,
            };
            [$visible, $visibleParams] = self::familyVisible('', $viewerId);
            [$categorySql, $categoryParams] = self::categoryFilter($category);
            $rows = Database::fetchAll(
                'SELECT substr(occurred_on, 1, ' . $len . ') AS bucket, type, COALESCE(SUM(amount), 0) AS total
                 FROM transactions
                 WHERE user_id IN (' . self::inClause($ids) . ') AND occurred_on >= ? AND occurred_on <= ?' . $visible . $categorySql . '
                 GROUP BY bucket, type',
                [...$ids, $from, $to, ...$visibleParams, ...$categoryParams]
            );
            foreach ($rows as $row) {
                $map[(string) $row['bucket']][(string) $row['type']] = (float) $row['total'];
            }
        }

        return self::fillSeries($map, $from, $to, $grain);
    }

    /**
     * @param array<string, array<string, float>> $map
     * @return list<array{key:string,label:string,income:float,expense:float}>
     */
    private static function fillSeries(array $map, string $from, string $to, string $grain): array
    {
        $months = [1 => 'Gen', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mag', 6 => 'Giu', 7 => 'Lug', 8 => 'Ago', 9 => 'Set', 10 => 'Ott', 11 => 'Nov', 12 => 'Dic'];
        $start = match ($grain) {
            'day' => $from,
            'year' => substr($from, 0, 4) . '-01-01',
            default => substr($from, 0, 7) . '-01',
        };
        $cursor = new \DateTimeImmutable($start);
        $end = new \DateTimeImmutable($to);
        $out = [];
        for ($guard = 0; $cursor <= $end && $guard < 400; $guard++) {
            if ($grain === 'day') {
                $key = $cursor->format('Y-m-d');
                $label = $cursor->format('d/m');
                $cursor = $cursor->modify('+1 day');
            } elseif ($grain === 'year') {
                $key = $cursor->format('Y');
                $label = $key;
                $cursor = $cursor->modify('+1 year');
            } else {
                $key = $cursor->format('Y-m');
                $label = ($months[(int) $cursor->format('n')] ?? $key) . ' ' . $cursor->format('y');
                $cursor = $cursor->modify('first day of next month');
            }
            $out[] = [
                'key' => $key,
                'label' => $label,
                'income' => $map[$key]['income'] ?? 0.0,
                'expense' => $map[$key]['expense'] ?? 0.0,
            ];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    /** @param list<string> $names @return list<array<string, mixed>> */
    public static function globalByCategory(string $type, string $from, string $to, array $names = []): array
    {
        [$filter, $filterParams] = self::categoryNameSql($names);

        return Database::fetchAll(
            "SELECT COALESCE(c.name, 'Senza categoria') AS name,
                    COALESCE(MAX(c.color), '#8A8178') AS color,
                    COALESCE(SUM(t.amount), 0) AS total
             FROM transactions t
             LEFT JOIN categories c ON c.id = t.category_id
             WHERE t.type = ? AND t.occurred_on >= ? AND t.occurred_on <= ?{$filter}
             GROUP BY COALESCE(c.name, 'Senza categoria')
             ORDER BY total DESC",
            [$type, $from, $to, ...$filterParams]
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
    public static function byCategory(array $ids, string $type, string $from, string $to, int $viewerId = 0, string $category = ''): array
    {
        if ($ids === []) {
            return [];
        }
        [$visible, $visibleParams] = self::familyVisible('t.', $viewerId);
        [$categorySql, $categoryParams] = self::categoryFilter($category, 't');

        return Database::fetchAll(
            "SELECT COALESCE(c.name, 'Senza categoria') AS name,
                    COALESCE(MAX(c.color), '#8A8178') AS color,
                    COALESCE(SUM(t.amount), 0) AS total
             FROM transactions t
             LEFT JOIN categories c ON c.id = t.category_id
             WHERE t.user_id IN (" . self::inClause($ids) . ") AND t.type = ? AND t.occurred_on >= ? AND t.occurred_on <= ?" . $visible . $categorySql . "
             GROUP BY COALESCE(c.name, 'Senza categoria')
             ORDER BY total DESC",
            [...$ids, $type, $from, $to, ...$visibleParams, ...$categoryParams]
        );
    }

    /**
     * Media degli ultimi mesi completi, per nome categoria.
     *
     * @param list<int> $ids
     * @return array<string, float>
     */
    public static function monthlyAverageByCategory(array $ids, string $type, string $today, int $months = 3, int $viewerId = 0, string $category = ''): array
    {
        if ($ids === [] || $months < 1) {
            return [];
        }
        $todayDate = new \DateTimeImmutable($today);
        $historyEnd = $todayDate->modify('first day of this month')->modify('-1 day');
        $historyStart = $historyEnd->modify('first day of this month')->modify('-' . ($months - 1) . ' months');
        [$visible, $visibleParams] = self::familyVisible('t.', $viewerId);
        [$categorySql, $categoryParams] = self::categoryFilter($category, 't');
        $rows = Database::fetchAll(
            "SELECT COALESCE(c.name, 'Senza categoria') AS name, COALESCE(SUM(t.amount), 0) AS total
             FROM transactions t
             LEFT JOIN categories c ON c.id = t.category_id
             WHERE t.user_id IN (" . self::inClause($ids) . ") AND t.type = ? AND t.occurred_on >= ? AND t.occurred_on <= ?" . $visible . $categorySql . "
             GROUP BY COALESCE(c.name, 'Senza categoria')",
            [...$ids, $type, $historyStart->format('Y-m-d'), $historyEnd->format('Y-m-d'), ...$visibleParams, ...$categoryParams]
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row['name']] = round((float) $row['total'] / $months, 2);
        }

        return $out;
    }

    /** @param list<int> $ids @return list<array<string, mixed>> */
    public static function byMember(array $ids, string $from, string $to, int $viewerId = 0, string $category = ''): array
    {
        if ($ids === []) {
            return [];
        }
        [$visible, $visibleParams] = self::familyVisible('t.', $viewerId);
        [$categorySql, $categoryParams] = self::categoryFilter($category, 't');

        return Database::fetchAll(
            "SELECT u.id, u.name,
                    COALESCE(SUM(CASE WHEN t.type = 'income' THEN t.amount ELSE 0 END), 0) AS income,
                    COALESCE(SUM(CASE WHEN t.type = 'expense' THEN t.amount ELSE 0 END), 0) AS expense
             FROM users u
             LEFT JOIN transactions t ON t.user_id = u.id AND t.occurred_on >= ? AND t.occurred_on <= ?" . $visible . $categorySql . "
             WHERE u.id IN (" . self::inClause($ids) . ")
             GROUP BY u.id, u.name
             ORDER BY u.name ASC",
            [$from, $to, ...$visibleParams, ...$categoryParams, ...$ids]
        );
    }

    /**
     * Spese e incassi già inseriti dopo oggi, più una stima per i mesi ancora scoperti.
     * La stima è la media degli ultimi mesi completi, senza contare due volte le spese già segnate.
     * Nel mese in corso la media vale solo per i giorni che restano.
     *
     * @param list<int> $ids
     * @return array{
     *   today:string,
     *   until:string,
     *   average:float,
     *   planned_expense:float,
     *   planned_income:float,
     *   extra:float,
     *   months:list<array{label:string,planned_expense:float,planned_income:float,estimate:float}>,
     *   upcoming:list<array<string,mixed>>
     * }
     */
    public static function forecast(array $ids, string $today, int $months = 6, int $historyMonths = 3, int $viewerId = 0, string $category = ''): array
    {
        $todayDate = new \DateTimeImmutable($today);
        $monthStart = $todayDate->modify('first day of this month');
        $horizonEnd = $monthStart->modify('+' . max(0, $months - 1) . ' months')->modify('last day of this month');
        $historyEnd = $monthStart->modify('-1 day');
        $historyStart = $historyEnd->modify('first day of this month')->modify('-' . max(0, $historyMonths - 1) . ' months');
        $average = 0.0;
        if ($historyMonths > 0) {
            $spent = self::sumForUsers($ids, 'expense', $historyStart->format('Y-m-d'), $historyEnd->format('Y-m-d'), $viewerId, $category);
            $average = $spent / $historyMonths;
        }

        $map = [];
        $upcoming = [];
        if ($ids !== []) {
            [$visible, $visibleParams] = self::familyVisible('', $viewerId);
            [$categorySql, $categoryParams] = self::categoryFilter($category);
            $rows = Database::fetchAll(
                'SELECT substr(occurred_on, 1, 7) AS ym, type, COALESCE(SUM(amount), 0) AS total
                 FROM transactions
                 WHERE user_id IN (' . self::inClause($ids) . ')
                   AND occurred_on > ? AND occurred_on <= ?' . $visible . $categorySql . '
                 GROUP BY ym, type',
                [...$ids, $today, $horizonEnd->format('Y-m-d'), ...$visibleParams, ...$categoryParams]
            );
            foreach ($rows as $row) {
                $map[(string) $row['ym']][(string) $row['type']] = (float) $row['total'];
            }
            [$rowVisible, $rowVisibleParams] = self::familyVisible('t.', $viewerId);
            [$rowCategorySql, $rowCategoryParams] = self::categoryFilter($category, 't');
            $upcoming = Database::fetchAll(
                'SELECT t.*, a.name AS account_name, c.name AS category_name, u.name AS owner_name
                 FROM transactions t
                 LEFT JOIN accounts a ON a.id = t.account_id
                 LEFT JOIN categories c ON c.id = t.category_id
                 LEFT JOIN users u ON u.id = t.user_id
                 WHERE t.user_id IN (' . self::inClause($ids) . ')
                   AND t.type IN (\'income\', \'expense\')
                   AND t.occurred_on > ? AND t.occurred_on <= ?' . $rowVisible . $rowCategorySql . '
                 ORDER BY t.occurred_on ASC, t.id ASC
                 LIMIT 8',
                [...$ids, $today, $horizonEnd->format('Y-m-d'), ...$rowVisibleParams, ...$rowCategoryParams]
            );
        }

        $labels = [1 => 'Gen', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mag', 6 => 'Giu', 7 => 'Lug', 8 => 'Ago', 9 => 'Set', 10 => 'Ott', 11 => 'Nov', 12 => 'Dic'];
        $monthsOut = [];
        $plannedExpense = 0.0;
        $plannedIncome = 0.0;
        $extra = 0.0;
        $cursor = $monthStart;
        for ($i = 0; $i < $months; $i++) {
            $ym = $cursor->format('Y-m');
            $expense = (float) ($map[$ym]['expense'] ?? 0.0);
            $income = (float) ($map[$ym]['income'] ?? 0.0);
            $baseline = $average;
            if ($i === 0) {
                $days = (int) $cursor->format('t');
                $gone = (int) $todayDate->format('j');
                $baseline = $days > 0 ? $average * max(0, $days - $gone) / $days : 0.0;
            }
            $estimate = max(0.0, $baseline - $expense);
            $plannedExpense += $expense;
            $plannedIncome += $income;
            $extra += $estimate;
            $monthsOut[] = [
                'label' => ($labels[(int) $cursor->format('n')] ?? $ym) . ' ' . $cursor->format('y'),
                'planned_expense' => $expense,
                'planned_income' => $income,
                'estimate' => $estimate,
            ];
            $cursor = $cursor->modify('first day of next month');
        }

        return [
            'today' => $todayDate->format('Y-m-d'),
            'until' => $horizonEnd->format('Y-m-d'),
            'average' => $average,
            'planned_expense' => $plannedExpense,
            'planned_income' => $plannedIncome,
            'extra' => $extra,
            'months' => $monthsOut,
            'upcoming' => $upcoming,
        ];
    }

    /**
     * Il salvadanaio non va mai in negativo: i versamenti dello stesso giorno coprono i prelievi di quel giorno.
     *
     * @param list<int> $ids
     * @param array{type:string,amount:float,occurred_on:string}|null $incoming
     */
    public static function piggyCovered(array $ids, int $viewerId, int $excludeId = 0, ?array $incoming = null): bool
    {
        if ($ids === []) {
            return $incoming === null || ($incoming['type'] ?? '') !== 'withdrawal';
        }
        [$visible, $visibleParams] = self::familyVisible('', $viewerId);
        $sql = 'SELECT id, type, amount, occurred_on FROM transactions
                WHERE user_id IN (' . self::inClause($ids) . ")
                  AND type IN ('savings', 'withdrawal')" . $visible;
        $params = [...$ids, ...$visibleParams];
        if ($excludeId > 0) {
            $sql .= ' AND id <> ?';
            $params[] = $excludeId;
        }
        $rows = Database::fetchAll($sql, $params);
        if ($incoming !== null && in_array($incoming['type'], ['savings', 'withdrawal'], true)) {
            $rows[] = [
                'id' => 0,
                'type' => $incoming['type'],
                'amount' => $incoming['amount'],
                'occurred_on' => $incoming['occurred_on'],
            ];
        }
        usort($rows, static function (array $a, array $b): int {
            $byDate = strcmp((string) $a['occurred_on'], (string) $b['occurred_on']);
            if ($byDate !== 0) {
                return $byDate;
            }
            $rank = static fn (array $row): int => ($row['type'] ?? '') === 'withdrawal' ? 1 : 0;
            $byRank = $rank($a) <=> $rank($b);
            if ($byRank !== 0) {
                return $byRank;
            }

            return ((int) ($a['id'] ?? 0)) <=> ((int) ($b['id'] ?? 0));
        });
        $cents = 0;
        foreach ($rows as $row) {
            $amount = (int) round(((float) $row['amount']) * 100);
            $cents += ($row['type'] ?? '') === 'withdrawal' ? -$amount : $amount;
            if ($cents < 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * Un movimento nascosto resta visibile solo a chi lo ha registrato.
     *
     * @return array{0:string,1:list<int>}
     */
    private static function familyVisible(string $alias, int $viewerId): array
    {
        if ($viewerId <= 0) {
            return ['', []];
        }
        // Il referente vede anche i movimenti nascosti dei sottoutenti.
        if (Household::isOwner($viewerId)) {
            return ['', []];
        }

        return [' AND (' . $alias . 'hide_from_family = 0 OR ' . $alias . 'user_id = ?)', [$viewerId]];
    }

    /** @param list<int> $ids */
    private static function inClause(array $ids): string
    {
        return implode(',', array_fill(0, count($ids), '?'));
    }

    /**
     * Stesso nome, anche se ogni componente ha la propria categoria.
     *
     * @return array{0:string,1:list<string>}
     */
    private static function categoryFilter(string $category, string $alias = ''): array
    {
        $category = trim($category);
        if ($category === '') {
            return ['', []];
        }
        $prefix = $alias === '' ? '' : $alias . '.';
        if (mb_strtolower($category) === 'senza categoria') {
            return [' AND ' . $prefix . 'category_id IS NULL AND ' . $prefix . "type <> 'transfer'", []];
        }

        return [
            ' AND ' . $prefix . 'category_id IN (SELECT id FROM categories WHERE LOWER(name) = LOWER(?))',
            [$category],
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function attachments(int $transactionId): array
    {
        return Database::fetchAll(
            'SELECT * FROM transaction_attachments WHERE transaction_id = ? ORDER BY id ASC',
            [$transactionId]
        );
    }

    /**
     * @param array{path:string,mime:string,size:int,original:string} $file
     */
    public static function addAttachment(int $transactionId, int $userId, array $file): int
    {
        return Database::insert(
            'INSERT INTO transaction_attachments (transaction_id, user_id, original_name, path, mime, size_bytes)
             VALUES (?, ?, ?, ?, ?, ?)',
            [
                $transactionId,
                $userId,
                mb_substr((string) ($file['original'] ?? 'file'), 0, 240),
                (string) $file['path'],
                mb_substr((string) ($file['mime'] ?? ''), 0, 120),
                (int) ($file['size'] ?? 0),
            ]
        );
    }

    public static function deleteAttachmentOwned(int $attachmentId, int $userId): void
    {
        $row = Database::fetch(
            'SELECT a.id, a.path, a.user_id AS uploader_id, t.user_id AS tx_owner
             FROM transaction_attachments a
             INNER JOIN transactions t ON t.id = a.transaction_id
             WHERE a.id = ? LIMIT 1',
            [$attachmentId]
        );
        if ($row === null) {
            Response::abort(404, 'Allegato non trovato.');
        }
        $owner = (int) ($row['tx_owner'] ?? 0);
        $uploader = (int) ($row['uploader_id'] ?? 0);
        if ($owner !== $userId
            && $uploader !== $userId
            && !HouseholdAccess::isPrincipalOf($userId, $owner)
        ) {
            Response::abort(403, 'Non puoi eliminare questo allegato.');
        }
        Database::execute('DELETE FROM transaction_attachments WHERE id = ?', [$attachmentId]);
        self::unlinkUpload((string) ($row['path'] ?? ''));
    }

    public static function deleteAttachmentsForTransaction(int $transactionId): void
    {
        $rows = Database::fetchAll(
            'SELECT id, path FROM transaction_attachments WHERE transaction_id = ?',
            [$transactionId]
        );
        Database::execute('DELETE FROM transaction_attachments WHERE transaction_id = ?', [$transactionId]);
        foreach ($rows as $row) {
            self::unlinkUpload((string) ($row['path'] ?? ''));
        }
    }

    public static function deleteAttachmentsForUser(int $userId): void
    {
        $rows = Database::fetchAll(
            'SELECT id, path FROM transaction_attachments WHERE user_id = ?',
            [$userId]
        );
        Database::execute('DELETE FROM transaction_attachments WHERE user_id = ?', [$userId]);
        foreach ($rows as $row) {
            self::unlinkUpload((string) ($row['path'] ?? ''));
        }
    }

    private static function unlinkUpload(string $path): void
    {
        if (!str_starts_with($path, '/uploads/')) {
            return;
        }
        $full = App::path('public' . $path);
        $real = realpath($full);
        $root = realpath(App::path('public/uploads'));
        if ($real === false || $root === false || !is_file($real) || !str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
            return;
        }
        @unlink($real);
    }
}
