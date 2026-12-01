<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class CommercialDoc extends UserScopedModel
{
    protected static string $table = 'commercial_docs';
    protected static array $fillable = [
        'user_id', 'household_id', 'kind', 'number', 'doc_date',
        'customer_name', 'customer_vat', 'customer_address',
        'status', 'currency', 'notes', 'lines_json', 'total_amount',
        'shared_with_family',
    ];

    public const KINDS = [
        'quote' => 'Preventivi',
        'order' => 'Ordini clienti',
        'invoice' => 'Fatture',
        'ddt' => 'DDT',
    ];

    public const MODULES = [
        'quote' => 'quotes',
        'order' => 'orders',
        'invoice' => 'invoices',
        'ddt' => 'ddt',
    ];

    public const SECTIONS = [
        'quote' => 'quotes',
        'order' => 'orders',
        'invoice' => 'invoices',
        'ddt' => 'ddt',
    ];

    public const PATHS = [
        'quote' => '/app/preventivi',
        'order' => '/app/ordini',
        'invoice' => '/app/fatture',
        'ddt' => '/app/ddt',
    ];

    /** @return list<array<string, mixed>> */
    public static function listed(string $kind, array $userIds, int $viewerId, array $filters = []): array
    {
        if ($userIds === []) {
            return [];
        }
        $sql = 'SELECT d.*, u.name AS owner_name
             FROM commercial_docs d
             LEFT JOIN users u ON u.id = d.user_id
             WHERE d.kind = ?
               AND d.user_id IN (' . self::inClause($userIds) . ')
               AND (d.user_id = ? OR d.shared_with_family = 1)';
        $params = [$kind, ...$userIds, $viewerId];
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $sql .= ' AND (
                LOWER(COALESCE(d.number, \'\')) LIKE ?
                OR LOWER(COALESCE(d.customer_name, \'\')) LIKE ?
                OR LOWER(COALESCE(d.notes, \'\')) LIKE ?
            )';
            $like = '%' . mb_strtolower($q) . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        $status = trim((string) ($filters['status'] ?? ''));
        if ($status !== '') {
            $sql .= ' AND d.status = ?';
            $params[] = $status;
        }
        $from = (string) ($filters['from'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) === 1) {
            $sql .= ' AND d.doc_date >= ?';
            $params[] = $from;
        }
        $to = (string) ($filters['to'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) === 1) {
            $sql .= ' AND d.doc_date <= ?';
            $params[] = $to;
        }
        $sql .= ' ORDER BY d.doc_date DESC, d.id DESC';

        return Database::fetchAll($sql, $params);
    }

    /** @return list<array<string, mixed>> */
    public static function decodeLines(mixed $json): array
    {
        if (is_array($json)) {
            return array_values($json);
        }
        $decoded = json_decode((string) $json, true);

        return is_array($decoded) ? array_values($decoded) : [];
    }

    /** @param list<array<string, mixed>> $lines */
    public static function encodeLines(array $lines): string
    {
        return json_encode(array_values($lines), JSON_UNESCAPED_UNICODE) ?: '[]';
    }

    /** @param list<array<string, mixed>> $lines */
    public static function sumLines(array $lines): float
    {
        $sum = 0.0;
        foreach ($lines as $row) {
            $qty = (float) ($row['qty'] ?? 0);
            $price = (float) ($row['price'] ?? 0);
            $sum += $qty * $price;
        }

        return round($sum, 2);
    }

    /** @param list<int> $ids */
    private static function inClause(array $ids): string
    {
        return implode(',', array_fill(0, count($ids), '?'));
    }
}
