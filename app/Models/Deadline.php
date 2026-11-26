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
        'payment_method', 'installment_number', 'installment_total', 'recipient',
        'payer_mode', 'payer_user_id', 'payer_other',
        'is_completed', 'prevent_auto_complete',
    ];

    /**
     * @param list<int> $userIds
     * @param array{recipient?:string,payer?:string,month?:string,include_inactive?:bool,status?:string} $filters
     * @return list<array<string, mixed>>
     */
    public static function listed(array $userIds, int $viewerId, bool $includeInactive = true, array $filters = []): array
    {
        if ($userIds === []) {
            return [];
        }
        $active = ($filters['include_inactive'] ?? $includeInactive) ? '' : ' AND d.is_active = 1';
        $sql = 'SELECT d.*, u.name AS owner_name
             FROM deadlines d
             LEFT JOIN users u ON u.id = d.user_id
             LEFT JOIN users pu ON pu.id = d.payer_user_id
             WHERE d.user_id IN (' . self::inClause($userIds) . ')
               AND (d.user_id = ? OR d.shared_with_family = 1)' . $active;
        $params = [...$userIds, $viewerId];
        $recipient = trim((string) ($filters['recipient'] ?? ''));
        if ($recipient !== '') {
            $sql .= ' AND LOWER(COALESCE(d.recipient, \'\')) LIKE ?';
            $params[] = '%' . mb_strtolower($recipient) . '%';
        }
        $payer = trim((string) ($filters['payer'] ?? ''));
        if ($payer !== '') {
            $needle = mb_strtolower($payer);
            if ($needle === 'altro') {
                $sql .= ' AND d.payer_mode = \'other\'';
            } elseif (in_array($needle, ['io', 'me'], true)) {
                $sql .= ' AND d.payer_mode = \'self\'';
            } else {
                $like = '%' . $needle . '%';
                $sql .= ' AND (
                    (d.payer_mode = \'other\' AND LOWER(COALESCE(d.payer_other, \'\')) LIKE ?)
                    OR (d.payer_mode = \'self\' AND LOWER(COALESCE(u.name, \'\')) LIKE ?)
                    OR (d.payer_mode = \'member\' AND LOWER(COALESCE(pu.name, \'\')) LIKE ?)
                )';
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
            }
        }
        $month = (string) ($filters['month'] ?? '');
        if (preg_match('/^\d{4}-\d{2}$/', $month) === 1) {
            $from = $month . '-01';
            $to = (new \DateTimeImmutable($from))->modify('last day of this month')->format('Y-m-d');
            $sql .= ' AND d.due_on >= ? AND d.due_on <= ?';
            $params[] = $from;
            $params[] = $to;
        }
        $status = (string) ($filters['status'] ?? '');
        if ($status === 'open') {
            $sql .= ' AND d.is_completed = 0 AND d.is_active = 1';
        } elseif ($status === 'completed') {
            $sql .= ' AND d.is_completed = 1';
        } elseif ($status === 'inactive') {
            $sql .= ' AND d.is_active = 0';
        }
        $sql .= ' ORDER BY d.is_completed ASC, d.is_active DESC, d.due_on ASC, d.id ASC';

        return Database::fetchAll($sql, $params);
    }

    /**
     * Il giorno dopo la scadenza, marca come completata (se non riaperta a mano).
     *
     * @param list<int> $userIds
     */
    public static function autoCompletePast(array $userIds, string $today): int
    {
        if ($userIds === []) {
            return 0;
        }

        return Database::execute(
            'UPDATE deadlines
             SET is_completed = 1, alert_muted = 1, updated_at = ?
             WHERE user_id IN (' . self::inClause($userIds) . ')
               AND is_completed = 0
               AND prevent_auto_complete = 0
               AND is_active = 1
               AND due_on < ?',
            [date('Y-m-d H:i:s'), ...$userIds, $today]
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
               AND d.is_completed = 0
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
               AND d.is_completed = 0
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

    /**
     * Somma importi delle scadenze attive nel mese (YYYY-MM).
     *
     * @param list<int> $userIds
     * @return array{total:float,count:int,with_amount:int}
     */
    public static function monthTotal(array $userIds, int $viewerId, string $month): array
    {
        if ($userIds === [] || !preg_match('/^\d{4}-\d{2}$/', $month)) {
            return ['total' => 0.0, 'count' => 0, 'with_amount' => 0];
        }
        $from = $month . '-01';
        $to = (new \DateTimeImmutable($from))->modify('last day of this month')->format('Y-m-d');
        $rows = self::inRange($userIds, $from, $to, $viewerId);
        $total = 0.0;
        $withAmount = 0;
        foreach ($rows as $row) {
            if ($row['amount'] === null || $row['amount'] === '') {
                continue;
            }
            $total += (float) $row['amount'];
            $withAmount++;
        }

        return [
            'total' => $total,
            'count' => count($rows),
            'with_amount' => $withAmount,
        ];
    }

    /** @param list<int> $ids */
    private static function inClause(array $ids): string
    {
        return implode(',', array_fill(0, count($ids), '?'));
    }
}
