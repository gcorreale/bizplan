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
        'status', 'currency', 'notes', 'notes_print_visible', 'lines_json', 'total_amount',
        'shared_with_family',
        'einvoice_attach_pdf', 'einvoice_pa', 'recipient_code', 'pec',
        'vat_collectability', 'issued_following', 'payment_method', 'bank_name',
        'iban', 'beneficiary_name', 'document_type', 'extra_attributes',
        'pension_fund_percent', 'withholding_percent',
        'contact_id', 'customer_tax_code', 'customer_subject_type',
        'customer_first_name', 'customer_last_name',
        'customer_street', 'customer_street_number', 'customer_cap', 'customer_city',
        'customer_province', 'customer_country',
        'issued_at', 'issued_by', 'xml_progressivo', 'sdi_status', 'collection_status',
        'related_invoice_id', 'related_invoice_number', 'related_invoice_date',
        'stamp_duty', 'payment_due_on', 'payment_installments_json',
        'pension_fund_type', 'pension_fund_vat', 'withholding_type', 'withholding_reason',
        'fiscal_snapshot_json',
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
    public const DOCUMENT_TYPES = [
        'TD01' => 'TD01 Fattura',
        'TD02' => 'TD02 Acconto/anticipo su fattura',
        'TD03' => 'TD03 Acconto/anticipo su parcella',
        'TD04' => 'TD04 Nota di credito',
        'TD05' => 'TD05 Nota di debito',
        'TD06' => 'TD06 Parcella',
        'TD24' => 'TD24 Fattura differita',
        'TD25' => 'TD25 Fattura differita (art. 21 c.4 lett. b)',
    ];

    /** @var array<string, string> */
    public const VAT_COLLECTABILITY = [
        '' => 'Non specificata',
        'I' => 'Immediata',
        'D' => 'Differita',
        'S' => 'Scissione dei pagamenti',
    ];

    /** @var array<string, string> */
    public const ISSUED_FOLLOWING = [
        '' => 'Non specificato',
        'ordine' => 'Ordine',
        'contratto' => 'Contratto',
        'convenzione' => 'Convenzione',
        'ricezione' => 'Ricezione',
        'fattura' => 'Fattura collegata',
    ];

    /** @var array<string, string> */
    public const PAYMENT_METHODS = [
        '' => 'Non specificato',
        'Contanti' => 'Contanti',
        'Bonifico' => 'Bonifico',
        'Carta' => 'Carta',
        'Assegno' => 'Assegno',
        'RID' => 'RID',
        'PayPal' => 'PayPal',
        'Altro' => 'Altro',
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

    public static function isIssued(array $doc): bool
    {
        if (!self::isFiscal($doc)) {
            return false;
        }
        if (trim((string) ($doc['issued_at'] ?? '')) !== '') {
            return true;
        }
        $status = (string) ($doc['status'] ?? '');

        return $status !== '' && $status !== 'bozza' && trim((string) ($doc['number'] ?? '')) !== '';
    }

    public static function isLocked(array $doc): bool
    {
        if (!self::isIssued($doc)) {
            return false;
        }

        return (string) ($doc['sdi_status'] ?? '') !== 'scartata'
            && (string) ($doc['status'] ?? '') !== 'sdi_scartata';
    }

    public static function assertMutable(array $doc): void
    {
        if (self::isLocked($doc)) {
            throw new \RuntimeException('La fattura emessa non si modifica né si elimina. Usa una nota di credito, oppure segnala lo scarto SDI per correggere numero e data invariati.');
        }
    }

    /** @param array<string, mixed> $data */
    public static function updateById(int $id, array $data): void
    {
        $row = \App\Core\Database::fetch('SELECT * FROM commercial_docs WHERE id = ? LIMIT 1', [$id]);
        if ($row !== null) {
            self::assertMutable($row);
        }
        parent::updateById($id, $data);
    }

    public static function deleteById(int $id): void
    {
        $row = \App\Core\Database::fetch('SELECT * FROM commercial_docs WHERE id = ? LIMIT 1', [$id]);
        if ($row !== null) {
            self::assertMutable($row);
        }
        parent::deleteById($id);
    }

    /** @return list<array{due_on:string,amount:string}> */
    public static function decodeInstallments(mixed $json): array
    {
        $rows = is_array($json) ? $json : json_decode((string) $json, true);
        if (!is_array($rows)) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $due = (string) ($row['due_on'] ?? '');
            $amount = (string) ($row['amount'] ?? '');
            if ($due === '' && $amount === '') {
                continue;
            }
            $out[] = ['due_on' => $due, 'amount' => $amount];
        }

        return $out;
    }

    /** Le fatture già salvate, senza il flag, restano con le note in stampa. */
    public static function notesVisibleInPrint(array $doc): bool
    {
        if (!array_key_exists('notes_print_visible', $doc) || $doc['notes_print_visible'] === null || $doc['notes_print_visible'] === '') {
            return true;
        }

        return (int) $doc['notes_print_visible'] === 1;
    }

    public static function flagOn(mixed $value): int
    {
        return (int) $value === 1 ? 1 : 0;
    }

    public static function normalizeDocumentType(string $type): string
    {
        $type = strtoupper(trim($type));

        return array_key_exists($type, self::DOCUMENT_TYPES) ? $type : 'TD01';
    }

    public static function normalizeVatCollectability(string $value): string
    {
        $value = strtoupper(trim($value));

        return array_key_exists($value, self::VAT_COLLECTABILITY) ? $value : '';
    }

    public static function normalizeIssuedFollowing(string $value): string
    {
        $value = trim($value);

        return array_key_exists($value, self::ISSUED_FOLLOWING) ? $value : '';
    }

    public static function normalizePaymentMethod(string $value): string
    {
        $value = trim($value);

        return array_key_exists($value, self::PAYMENT_METHODS) ? $value : '';
    }

    public static function normalizePercent(mixed $raw): float
    {
        if ($raw === null || $raw === '') {
            return 0.0;
        }
        $parsed = is_numeric($raw) ? (float) $raw : parse_amount_it((string) $raw);
        if ($parsed === null) {
            return 0.0;
        }

        return max(0.0, min(100.0, round($parsed, 2)));
    }

    /**
     * Importi informativi di cassa e ritenuta. Non modificano totale, IVA o totale ivato delle righe.
     *
     * @return array{pension_fund_amount:float,withholding_amount:float}
     */
    public static function contributionAmounts(float $net, float $fundPercent, float $withholdingPercent): array
    {
        return [
            'pension_fund_amount' => round($net * ($fundPercent / 100), 2),
            'withholding_amount' => round($net * ($withholdingPercent / 100), 2),
        ];
    }

    /**
     * @param array<string, mixed> $src
     * @return array<string, mixed>
     */
    public static function invoiceExtrasFrom(array $src): array
    {
        return [
            'notes_print_visible' => self::notesVisibleInPrint($src) ? 1 : 0,
            'einvoice_attach_pdf' => self::flagOn($src['einvoice_attach_pdf'] ?? 0),
            'einvoice_pa' => self::flagOn($src['einvoice_pa'] ?? 0),
            'recipient_code' => mb_substr(trim((string) ($src['recipient_code'] ?? '')), 0, 16),
            'pec' => mb_substr(trim((string) ($src['pec'] ?? '')), 0, 200),
            'vat_collectability' => self::normalizeVatCollectability((string) ($src['vat_collectability'] ?? '')),
            'issued_following' => self::normalizeIssuedFollowing((string) ($src['issued_following'] ?? '')),
            'payment_method' => self::normalizePaymentMethod((string) ($src['payment_method'] ?? '')),
            'bank_name' => mb_substr(trim((string) ($src['bank_name'] ?? '')), 0, 200),
            'iban' => mb_substr(strtoupper(preg_replace('/\s+/', '', (string) ($src['iban'] ?? '')) ?? ''), 0, 34),
            'beneficiary_name' => mb_substr(trim((string) ($src['beneficiary_name'] ?? '')), 0, 200),
            'document_type' => self::normalizeDocumentType((string) ($src['document_type'] ?? 'TD01')),
            'extra_attributes' => mb_substr((string) ($src['extra_attributes'] ?? ''), 0, 4000),
            'pension_fund_percent' => self::normalizePercent($src['pension_fund_percent'] ?? 0),
            'withholding_percent' => self::normalizePercent($src['withholding_percent'] ?? 0),
            'contact_id' => (int) ($src['contact_id'] ?? 0) ?: null,
            'customer_tax_code' => mb_substr(strtoupper(trim((string) ($src['customer_tax_code'] ?? ''))), 0, 16),
            'customer_subject_type' => in_array((string) ($src['customer_subject_type'] ?? ''), ['company', 'private', 'pa'], true)
                ? (string) $src['customer_subject_type']
                : 'company',
            'customer_first_name' => mb_substr(trim((string) ($src['customer_first_name'] ?? '')), 0, 60),
            'customer_last_name' => mb_substr(trim((string) ($src['customer_last_name'] ?? '')), 0, 60),
            'customer_street' => mb_substr(trim((string) ($src['customer_street'] ?? '')), 0, 60),
            'customer_street_number' => mb_substr(trim((string) ($src['customer_street_number'] ?? '')), 0, 8),
            'customer_cap' => mb_substr(trim((string) ($src['customer_cap'] ?? '')), 0, 10),
            'customer_city' => mb_substr(trim((string) ($src['customer_city'] ?? '')), 0, 60),
            'customer_province' => mb_substr(strtoupper(trim((string) ($src['customer_province'] ?? ''))), 0, 2),
            'customer_country' => mb_substr(strtoupper(trim((string) ($src['customer_country'] ?? 'IT'))) ?: 'IT', 0, 2),
            'related_invoice_id' => (int) ($src['related_invoice_id'] ?? 0) ?: null,
            'related_invoice_number' => mb_substr(trim((string) ($src['related_invoice_number'] ?? '')), 0, 20),
            'related_invoice_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($src['related_invoice_date'] ?? '')) === 1
                ? (string) $src['related_invoice_date']
                : '',
            'stamp_duty' => self::flagOn($src['stamp_duty'] ?? 0),
            'payment_due_on' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($src['payment_due_on'] ?? '')) === 1
                ? (string) $src['payment_due_on']
                : '',
            'payment_installments_json' => is_string($src['payment_installments_json'] ?? null)
                ? (string) $src['payment_installments_json']
                : json_encode(self::decodeInstallments($src['payment_installments_json'] ?? []), JSON_UNESCAPED_UNICODE),
            'pension_fund_type' => mb_substr(strtoupper(trim((string) ($src['pension_fund_type'] ?? ''))), 0, 4),
            'pension_fund_vat' => self::normalizePercent($src['pension_fund_vat'] ?? 22),
            'withholding_type' => mb_substr(strtoupper(trim((string) ($src['withholding_type'] ?? 'RT01'))) ?: 'RT01', 0, 4),
            'withholding_reason' => mb_substr(strtoupper(trim((string) ($src['withholding_reason'] ?? ''))), 0, 2),
            'fiscal_snapshot_json' => (string) ($src['fiscal_snapshot_json'] ?? ''),
        ];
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
        if ((int) ($row['household_id'] ?? 0) !== Household::ensure($userId)) {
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
            'number' => '',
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
            ...self::invoiceExtrasFrom($proforma),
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
            'number' => '',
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
            ...self::invoiceExtrasFrom($quote),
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
