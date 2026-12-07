<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Response;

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

    /** @var array<string, string> */
    public const UNITS = [
        'Pz' => 'Pz',
        'Lt' => 'Lt',
        'Kg' => 'Kg',
        'Q.li' => 'Q.li',
        'Mq' => 'Mq',
        'Mc' => 'Mc',
    ];

    /** @return list<array<string, mixed>> */
    public static function listed(string $kind, array $userIds, int $viewerId, array $filters = []): array
    {
        if ($userIds === []) {
            return [];
        }
        [$visSql, $visParams] = HouseholdAccess::ownOrSharedSql('d.user_id', 'd.shared_with_family', $viewerId);
        $sql = 'SELECT d.*, u.name AS owner_name
             FROM commercial_docs d
             LEFT JOIN users u ON u.id = d.user_id
             WHERE d.kind = ?
               AND d.user_id IN (' . self::inClause($userIds) . ')' . $visSql;
        $params = [$kind, ...$userIds, ...$visParams];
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

    public static function normalizeUnit(string $unit): string
    {
        $unit = trim($unit);
        if (array_key_exists($unit, self::UNITS)) {
            return $unit;
        }
        $map = [
            'n' => 'Pz', 'pz' => 'Pz', 'pezzi' => 'Pz',
            'l' => 'Lt', 'lt' => 'Lt', 'litri' => 'Lt',
            'kg' => 'Kg',
            'q.li' => 'Q.li', 'qli' => 'Q.li', 'q.li.' => 'Q.li',
            'mq' => 'Mq', 'm2' => 'Mq', 'm²' => 'Mq',
            'mc' => 'Mc', 'm3' => 'Mc', 'm³' => 'Mc',
        ];
        $key = mb_strtolower($unit);

        return $map[$key] ?? 'Pz';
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

    /** @return array<string, mixed> */
    public static function findAccessible(
        int $id,
        int $userId,
        string $section,
        string $action = HouseholdAccess::ACTION_VIEW
    ): array {
        $row = Database::fetch('SELECT * FROM commercial_docs WHERE id = ? LIMIT 1', [$id]);
        if ($row === null) {
            Response::abort(404, 'Documento non trovato.');
        }
        $ownerId = (int) ($row['user_id'] ?? 0);
        $shared = (int) ($row['shared_with_family'] ?? 0) === 1;
        $ok = $action === HouseholdAccess::ACTION_EDIT
            ? HouseholdAccess::canEditRecord($userId, $ownerId, $section, $shared)
            : HouseholdAccess::canViewRecord($userId, $ownerId, $section, $shared);
        if ($ok) {
            return $row;
        }
        if (HouseholdAccess::canViewRecord($userId, $ownerId, $section, $shared)) {
            Response::abort(403, 'Non hai il permesso su questo documento.');
        }
        Response::abort(404, 'Documento non trovato.');
    }

    /**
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

    /**
     * @param array<string, mixed> $quote
     * @return array<string, mixed>
     */
    public static function convertQuoteToInvoice(array $quote, int $userId): array
    {
        if ((string) ($quote['kind'] ?? '') !== 'quote') {
            throw new \RuntimeException('Solo i preventivi si possono convertire in fattura.');
        }
        $hid = (int) ($quote['household_id'] ?? Household::ensure($userId));
        $quoteNumber = trim((string) ($quote['number'] ?? ''));
        if ($quoteNumber === '') {
            $quoteNumber = '#' . (int) ($quote['id'] ?? 0);
        }
        $quoteDate = (string) ($quote['doc_date'] ?? date('Y-m-d'));
        $ts = strtotime($quoteDate) ?: time();
        $note = 'Da preventivo n. ' . $quoteNumber . ' del ' . date('d/m/Y', $ts);
        $notes = trim((string) ($quote['notes'] ?? ''));
        $notes = $notes === '' ? $note : ($notes . "\n" . $note);

        $id = self::create([
            'user_id' => $userId,
            'household_id' => $hid,
            'kind' => 'invoice',
            'invoice_type' => 'fiscale',
            'number' => self::nextNumber($hid, 'invoice', 'fiscale'),
            'doc_date' => date('Y-m-d'),
            'customer_name' => (string) ($quote['customer_name'] ?? ''),
            'customer_vat' => (string) ($quote['customer_vat'] ?? ''),
            'customer_address' => (string) ($quote['customer_address'] ?? ''),
            'status' => 'bozza',
            'currency' => (string) ($quote['currency'] ?? 'EUR'),
            'notes' => mb_substr($notes, 0, 4000),
            'lines_json' => (string) ($quote['lines_json'] ?? '[]'),
            'total_amount' => (float) ($quote['total_amount'] ?? 0),
            'shared_with_family' => (int) ($quote['shared_with_family'] ?? 1) === 1 ? 1 : 0,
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

    /** @param array<string, mixed> $row */
    public static function lineNet(array $row): float
    {
        return round(((float) ($row['qty'] ?? 0)) * ((float) ($row['price'] ?? 0)), 2);
    }

    /** @param array<string, mixed> $row */
    public static function lineVat(array $row): float
    {
        $vat = (float) ($row['vat'] ?? 0);

        return round(self::lineNet($row) * ($vat / 100), 2);
    }

    /**
     * @param list<array<string, mixed>> $lines
     * @return array{net:float,vat:float,gross:float}
     */
    public static function totals(array $lines): array
    {
        $net = 0.0;
        $vat = 0.0;
        foreach ($lines as $row) {
            $net += self::lineNet($row);
            $vat += self::lineVat($row);
        }
        $net = round($net, 2);
        $vat = round($vat, 2);

        return [
            'net' => $net,
            'vat' => $vat,
            'gross' => round($net + $vat, 2),
        ];
    }

    /** @param list<array<string, mixed>> $lines */
    public static function sumLines(array $lines): float
    {
        return self::totals($lines)['net'];
    }

    /** @param list<int> $ids */
    private static function inClause(array $ids): string
    {
        return implode(',', array_fill(0, count($ids), '?'));
    }
}
