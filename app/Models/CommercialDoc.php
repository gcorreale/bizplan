<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class CommercialDoc extends UserScopedModel
{
    protected static string $table = 'commercial_docs';
    protected static array $fillable = [
        'user_id', 'household_id', 'kind', 'invoice_type', 'number', 'doc_date',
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

    public const INVOICE_TYPES = [
        'fiscale' => 'Fattura fiscale',
        'proforma' => 'Pro forma',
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
        $invoiceType = trim((string) ($filters['invoice_type'] ?? ''));
        if ($kind === 'invoice' && array_key_exists($invoiceType, self::INVOICE_TYPES)) {
            $sql .= ' AND COALESCE(NULLIF(d.invoice_type, \'\'), \'fiscale\') = ?';
            $params[] = $invoiceType;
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

    public static function normalizeInvoiceType(string $kind, string $type): string
    {
        if ($kind !== 'invoice') {
            return '';
        }

        return array_key_exists($type, self::INVOICE_TYPES) ? $type : 'fiscale';
    }

    public static function invoiceTypeLabel(array $doc): string
    {
        if ((string) ($doc['kind'] ?? '') !== 'invoice') {
            return '';
        }
        $type = self::normalizeInvoiceType('invoice', (string) ($doc['invoice_type'] ?? 'fiscale'));

        return self::INVOICE_TYPES[$type];
    }

    public static function isProforma(array $doc): bool
    {
        return (string) ($doc['kind'] ?? '') === 'invoice'
            && self::normalizeInvoiceType('invoice', (string) ($doc['invoice_type'] ?? '')) === 'proforma';
    }

    public static function isFiscal(array $doc): bool
    {
        return (string) ($doc['kind'] ?? '') === 'invoice'
            && self::normalizeInvoiceType('invoice', (string) ($doc['invoice_type'] ?? 'fiscale')) === 'fiscale';
    }

    public static function nextNumber(int $householdId, string $kind, string $invoiceType = 'fiscale'): string
    {
        $year = date('Y');
        if ($kind === 'invoice') {
            $type = self::normalizeInvoiceType('invoice', $invoiceType);
            $prefix = $type === 'proforma' ? ('PF/' . $year . '/') : ('FT/' . $year . '/');
        } else {
            $map = ['quote' => 'PR/', 'order' => 'OR/', 'ddt' => 'DDT/'];
            $prefix = ($map[$kind] ?? 'DOC/') . $year . '/';
            $type = '';
        }

        $sql = 'SELECT number FROM commercial_docs WHERE household_id = ? AND kind = ? AND number LIKE ?';
        $params = [$householdId, $kind, $prefix . '%'];
        if ($kind === 'invoice') {
            $sql .= ' AND COALESCE(NULLIF(invoice_type, \'\'), \'fiscale\') = ?';
            $params[] = $type;
        }
        $max = 0;
        foreach (Database::fetchAll($sql, $params) as $row) {
            if (preg_match('/\/(\d+)\s*$/', (string) ($row['number'] ?? ''), $m) === 1) {
                $max = max($max, (int) $m[1]);
            }
        }

        return $prefix . str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
    }

    /**
     * Crea una fattura fiscale a partire da una pro forma.
     *
     * @param array<string, mixed> $proforma
     * @return array<string, mixed>
     */
    public static function convertProformaToFiscal(array $proforma, int $userId): array
    {
        if (!self::isProforma($proforma)) {
            throw new \RuntimeException('Solo le fatture pro forma si possono convertire.');
        }
        $hid = (int) ($proforma['household_id'] ?? Household::ensure($userId));
        $proNumber = trim((string) ($proforma['number'] ?? ''));
        if ($proNumber === '') {
            $proNumber = '#' . (int) ($proforma['id'] ?? 0);
        }
        $proDate = (string) ($proforma['doc_date'] ?? date('Y-m-d'));
        $ts = strtotime($proDate) ?: time();
        $saldo = 'Saldo fattura proforma n. ' . $proNumber . ' del ' . date('d/m/Y', $ts);
        $notes = trim((string) ($proforma['notes'] ?? ''));
        $notes = $notes === '' ? $saldo : ($notes . "\n" . $saldo);

        $id = self::create([
            'user_id' => $userId,
            'household_id' => $hid,
            'kind' => 'invoice',
            'invoice_type' => 'fiscale',
            'number' => self::nextNumber($hid, 'invoice', 'fiscale'),
            'doc_date' => date('Y-m-d'),
            'customer_name' => (string) ($proforma['customer_name'] ?? ''),
            'customer_vat' => (string) ($proforma['customer_vat'] ?? ''),
            'customer_address' => (string) ($proforma['customer_address'] ?? ''),
            'status' => 'bozza',
            'currency' => (string) ($proforma['currency'] ?? 'EUR'),
            'notes' => mb_substr($notes, 0, 4000),
            'lines_json' => (string) ($proforma['lines_json'] ?? '[]'),
            'total_amount' => (float) ($proforma['total_amount'] ?? 0),
            'shared_with_family' => (int) ($proforma['shared_with_family'] ?? 1) === 1 ? 1 : 0,
        ]);

        return self::findOwned($id, $userId);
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
