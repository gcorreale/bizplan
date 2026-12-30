<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Core\Database;
use App\Models\Contact;
use App\Models\Household;
use App\Models\Job;

final class SupplierInvoiceArchive
{
    public const ORIGINS = [
        'sdi' => 'SDI',
        'xml' => 'File',
        'manuale' => 'Manuale',
    ];

    public const STATUSES = [
        'da_pagare' => 'Da pagare',
        'parziale' => 'Parziale',
        'pagata' => 'Pagata',
        'scaduta' => 'Scaduta',
        'nota_credito' => 'Nota di credito',
        'duplicato' => 'Duplicato',
    ];

    /** @return list<array<string, mixed>> */
    public static function listed(int $householdId, array $filters = []): array
    {
        if (!Database::tableExists('sdi_received_invoices')) {
            return [];
        }
        $sql = 'SELECT * FROM sdi_received_invoices WHERE household_id = ?';
        $params = [$householdId];
        $supplier = (int) ($filters['fornitore'] ?? 0);
        if ($supplier > 0) {
            $sql .= ' AND contact_id = ?';
            $params[] = $supplier;
        }
        $from = (string) ($filters['dal'] ?? '');
        $to = (string) ($filters['al'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) === 1) {
            $sql .= ' AND invoice_date >= ?';
            $params[] = $from;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) === 1) {
            $sql .= ' AND invoice_date <= ?';
            $params[] = $to;
        }
        $status = (string) ($filters['stato'] ?? '');
        if ($status !== '' && isset(self::STATUSES[$status])) {
            $sql .= ' AND payment_status = ?';
            $params[] = $status;
        }
        $origin = (string) ($filters['origine'] ?? '');
        if ($origin !== '' && isset(self::ORIGINS[$origin])) {
            $sql .= ' AND origin = ?';
            $params[] = $origin;
        }
        $sql .= ' ORDER BY invoice_date DESC, id DESC';
        $rows = Database::fetchAll($sql, $params);
        foreach ($rows as &$row) {
            $row = self::hydrate($row);
        }
        unset($row);

        return $rows;
    }

    /** @return array<string, mixed>|null */
    public static function owned(int $id, int $householdId): ?array
    {
        if ($id < 1 || !Database::tableExists('sdi_received_invoices')) {
            return null;
        }
        $row = Database::fetch(
            'SELECT * FROM sdi_received_invoices WHERE id = ? AND household_id = ? LIMIT 1',
            [$id, $householdId]
        );

        return $row === null ? null : self::hydrate($row);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function hydrate(array $row): array
    {
        $lines = json_decode((string) ($row['lines_json'] ?? '[]'), true);
        if ((!is_array($lines) || $lines === []) && trim((string) ($row['xml_body'] ?? '')) !== '') {
            try {
                $parsed = FatturaPaReader::parseFirst((string) $row['xml_body']);
                $row['document_type'] = $parsed['document_type'];
                $row['taxable_amount'] = $parsed['taxable'];
                $row['vat_amount'] = $parsed['vat'];
                $row['lines_json'] = json_encode($parsed['lines'], JSON_UNESCAPED_UNICODE) ?: '[]';
                $row['summaries_json'] = json_encode($parsed['summaries'], JSON_UNESCAPED_UNICODE) ?: '[]';
                $row['installments_json'] = json_encode($parsed['installments'], JSON_UNESCAPED_UNICODE) ?: '[]';
                if (trim((string) ($row['payment_method'] ?? '')) === '') {
                    $row['payment_method'] = $parsed['payment_method'];
                }
                $lines = $parsed['lines'];
            } catch (\Throwable) {
                $lines = [];
            }
        }
        $row['lines'] = is_array($lines) ? $lines : [];
        $summaries = json_decode((string) ($row['summaries_json'] ?? '[]'), true);
        $row['summaries'] = is_array($summaries) ? $summaries : [];
        $installments = json_decode((string) ($row['installments_json'] ?? '[]'), true);
        $row['installments'] = is_array($installments) ? $installments : [];
        $row['origin'] = (string) ($row['origin'] ?? 'sdi');
        if ($row['origin'] === '') {
            $row['origin'] = 'sdi';
        }
        $row['paid_amount'] = SupplierInvoicePayments::paidAmount((int) $row['id']);
        $row['remaining_amount'] = DecimalMoney::sub(
            DecimalMoney::round2((string) ($row['total_amount'] ?? '0')),
            (string) $row['paid_amount'],
            2
        );

        return $row;
    }

    /**
     * @param array<string, mixed> $data
     * @return array{id:int,created:bool,duplicate_of:?int,message:string}
     */
    public static function save(int $householdId, int $userId, array $data): array
    {
        Database::ensureSupplierInvoices();
        $origin = (string) ($data['origin'] ?? 'manuale');
        if (!isset(self::ORIGINS[$origin])) {
            $origin = 'manuale';
        }
        $type = strtoupper(trim((string) ($data['document_type'] ?? 'TD01')));
        if ($type === '') {
            $type = 'TD01';
        }
        $number = trim((string) ($data['invoice_number'] ?? $data['number'] ?? ''));
        $date = (string) ($data['invoice_date'] ?? $data['date'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            throw new \RuntimeException('Indica la data della fattura.');
        }
        if ($number === '') {
            throw new \RuntimeException('Indica il numero della fattura.');
        }
        $supplierVat = ItalianFiscalId::normalizeVat((string) ($data['supplier_vat'] ?? ''));
        $supplierName = trim((string) ($data['supplier_name'] ?? ''));
        $contactId = (int) ($data['contact_id'] ?? 0);
        $createSupplier = !empty($data['create_supplier']);
        if ($contactId > 0) {
            $contact = Contact::visibleTo($contactId, $userId);
            if ($contact === null) {
                throw new \RuntimeException('Fornitore non trovato in rubrica.');
            }
            if ($supplierName === '') {
                $supplierName = trim((string) ($contact['display_as'] ?: $contact['company'] ?: Contact::fullName($contact)));
            }
            if ($supplierVat === '') {
                $supplierVat = ItalianFiscalId::normalizeVat((string) ($contact['vat_number'] ?? ''));
            }
        } elseif ($createSupplier || $origin !== 'manuale') {
            $contactId = self::matchOrCreateSupplier($userId, $supplierName, $supplierVat, $createSupplier || $origin !== 'manuale');
            if ($contactId > 0 && $supplierName === '') {
                $created = Contact::visibleTo($contactId, $userId);
                $supplierName = trim((string) ($created['display_as'] ?? $created['company'] ?? 'Fornitore'));
            }
        }
        if ($supplierName === '') {
            $supplierName = 'Fornitore';
        }
        $uuid = trim((string) ($data['uuid'] ?? ''));
        $environment = (string) ($data['environment'] ?? '');
        if ($uuid !== '') {
            $byUuid = Database::fetch(
                'SELECT id FROM sdi_received_invoices WHERE household_id = ? AND environment = ? AND uuid = ? LIMIT 1',
                [$householdId, $environment, $uuid]
            );
            if ($byUuid !== null) {
                return ['id' => (int) $byUuid['id'], 'created' => false, 'duplicate_of' => null, 'message' => 'Fattura SDI già presente.'];
            }
        }
        $dup = self::findDuplicate($householdId, $contactId, $supplierVat, $number, $date, $type);
        $duplicateOf = null;
        if ($dup !== null) {
            $dupOrigin = (string) ($dup['origin'] ?? 'sdi');
            if ($origin === 'manuale' || $dupOrigin !== 'manuale') {
                return [
                    'id' => (int) $dup['id'],
                    'created' => false,
                    'duplicate_of' => (int) $dup['id'],
                    'message' => 'Fattura già presente: stesso fornitore, numero, data e tipo.',
                ];
            }
            $duplicateOf = (int) $dup['id'];
        }
        if ($uuid === '') {
            $uuid = $origin . '-' . bin2hex(random_bytes(8));
        }
        $lines = is_array($data['lines'] ?? null) ? $data['lines'] : [];
        $summaries = is_array($data['summaries'] ?? null) ? $data['summaries'] : [];
        $installments = is_array($data['installments'] ?? null) ? $data['installments'] : [];
        $taxable = DecimalMoney::round2((string) ($data['taxable'] ?? $data['taxable_amount'] ?? '0'));
        $vat = DecimalMoney::round2((string) ($data['vat'] ?? $data['vat_amount'] ?? '0'));
        $total = DecimalMoney::round2((string) ($data['total'] ?? $data['total_amount'] ?? '0'));
        if (DecimalMoney::isZero($total) && $lines !== []) {
            $computed = FatturaPaReader::computeLines($lines);
            $lines = $computed['lines'];
            $summaries = $computed['summaries'];
            $taxable = $computed['taxable'];
            $vat = $computed['vat'];
            $total = $computed['total'];
        }
        $company = Household::fiscalProfile($userId);
        $recipientVat = ItalianFiscalId::normalizeVat((string) ($data['recipient_vat'] ?? ''));
        $recipientTax = ItalianFiscalId::normalizeTaxCode((string) ($data['recipient_tax_code'] ?? ''));
        $mismatch = 0;
        if ($recipientVat !== '' || $recipientTax !== '') {
            $companyVat = ItalianFiscalId::normalizeVat((string) ($company['vat_number'] ?? ''));
            $companyTax = ItalianFiscalId::normalizeTaxCode((string) ($company['tax_code'] ?? ''));
            $okVat = $recipientVat !== '' && $companyVat !== '' && $recipientVat === $companyVat;
            $okTax = $recipientTax !== '' && $companyTax !== '' && $recipientTax === $companyTax;
            $mismatch = ($okVat || $okTax) ? 0 : 1;
        }
        $status = $type === 'TD04' ? 'nota_credito' : ($duplicateOf !== null ? 'duplicato' : 'da_pagare');
        $xml = (string) ($data['xml_body'] ?? '');
        $id = Database::insert(
            'INSERT INTO sdi_received_invoices (
                household_id, environment, uuid, supplier_name, supplier_vat, invoice_number, invoice_date, total_amount,
                xml_body, payload_json, contact_id, deadline_id, created_at, origin, document_type, payment_status,
                taxable_amount, vat_amount, lines_json, summaries_json, installments_json, payment_method, notes,
                category_id, job_id, attachment_path, attachment_name, attachment_mime, original_filename, original_path,
                recipient_vat, recipient_tax_code, recipient_mismatch, warehouse_loaded, duplicate_of_id, user_id, updated_at
            ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [
                $householdId,
                $environment,
                $uuid,
                $supplierName,
                $supplierVat,
                $number,
                $date,
                $total,
                $xml,
                (string) ($data['payload_json'] ?? ''),
                $contactId > 0 ? $contactId : null,
                null,
                date('Y-m-d H:i:s'),
                $origin,
                $type,
                $status,
                $taxable,
                $vat,
                json_encode($lines, JSON_UNESCAPED_UNICODE) ?: '[]',
                json_encode($summaries, JSON_UNESCAPED_UNICODE) ?: '[]',
                json_encode($installments, JSON_UNESCAPED_UNICODE) ?: '[]',
                (string) ($data['payment_method'] ?? ''),
                (string) ($data['notes'] ?? ''),
                (int) ($data['category_id'] ?? 0) ?: null,
                self::jobId($userId, (int) ($data['job_id'] ?? 0)),
                (string) ($data['attachment_path'] ?? ''),
                (string) ($data['attachment_name'] ?? ''),
                (string) ($data['attachment_mime'] ?? ''),
                (string) ($data['original_filename'] ?? ''),
                (string) ($data['original_path'] ?? ''),
                $recipientVat,
                $recipientTax,
                $mismatch,
                0,
                $duplicateOf,
                $userId,
                date('Y-m-d H:i:s'),
            ]
        );
        self::storeAttachments($householdId, $id, $data);
        $saved = self::owned($id, $householdId) ?? [];
        if ($duplicateOf === null && $type !== 'TD04') {
            SupplierInvoicePayments::ensureDeadlines($saved, $userId);
            SupplierInvoicePayments::refreshStatus($id, $total, $date);
        }

        return [
            'id' => $id,
            'created' => true,
            'duplicate_of' => $duplicateOf,
            'message' => $duplicateOf !== null
                ? 'Trovata una fattura inserita a mano con gli stessi dati. Puoi unirle.'
                : 'Fattura salvata.',
        ];
    }

    public static function merge(int $keepId, int $incomingId, int $householdId, int $userId): void
    {
        $keep = self::owned($keepId, $householdId);
        $incoming = self::owned($incomingId, $householdId);
        if ($keep === null || $incoming === null) {
            throw new \RuntimeException('Fattura non trovata.');
        }
        if ((int) ($incoming['duplicate_of_id'] ?? 0) !== $keepId && (int) ($keep['duplicate_of_id'] ?? 0) !== $incomingId) {
            $same = self::sameBusiness($keep, $incoming);
            if (!$same) {
                throw new \RuntimeException('Le due fatture non coincidono per fornitore, numero, data e tipo.');
            }
        }
        if ((string) ($keep['origin'] ?? '') !== 'manuale' && (string) ($incoming['origin'] ?? '') === 'manuale') {
            [$keep, $incoming] = [$incoming, $keep];
            $keepId = (int) $keep['id'];
            $incomingId = (int) $incoming['id'];
        }
        Database::transaction(static function () use ($keep, $incoming, $keepId, $incomingId, $householdId, $userId): void {
            Database::execute('UPDATE supplier_invoice_payments SET invoice_id = ? WHERE invoice_id = ?', [$keepId, $incomingId]);
            Database::execute('UPDATE deadlines SET supplier_invoice_id = ? WHERE supplier_invoice_id = ?', [$keepId, $incomingId]);
            Database::execute('UPDATE transactions SET supplier_invoice_id = ? WHERE supplier_invoice_id = ?', [$keepId, $incomingId]);
            Database::execute('DELETE FROM sdi_received_invoices WHERE id = ? AND household_id = ?', [$incomingId, $householdId]);
            Database::execute(
                'UPDATE sdi_received_invoices SET
                    origin = ?, environment = ?, uuid = ?, xml_body = ?, payload_json = ?,
                    supplier_name = ?, supplier_vat = ?, invoice_number = ?, invoice_date = ?,
                    total_amount = ?, taxable_amount = ?, vat_amount = ?, document_type = ?,
                    lines_json = ?, summaries_json = ?, installments_json = ?, payment_method = ?,
                    recipient_vat = ?, recipient_tax_code = ?, recipient_mismatch = ?,
                    original_filename = ?, original_path = ?, duplicate_of_id = NULL, updated_at = ?
                 WHERE id = ? AND household_id = ?',
                [
                    (string) ($incoming['origin'] ?? 'xml'),
                    (string) ($incoming['environment'] ?? ''),
                    (string) ($incoming['uuid'] ?? $keep['uuid']),
                    (string) ($incoming['xml_body'] ?? $keep['xml_body']),
                    (string) ($incoming['payload_json'] ?? ''),
                    (string) ($incoming['supplier_name'] ?? $keep['supplier_name']),
                    (string) ($incoming['supplier_vat'] ?? $keep['supplier_vat']),
                    (string) ($incoming['invoice_number'] ?? $keep['invoice_number']),
                    (string) ($incoming['invoice_date'] ?? $keep['invoice_date']),
                    (string) ($incoming['total_amount'] ?? $keep['total_amount']),
                    (string) ($incoming['taxable_amount'] ?? $keep['taxable_amount']),
                    (string) ($incoming['vat_amount'] ?? $keep['vat_amount']),
                    (string) ($incoming['document_type'] ?? $keep['document_type']),
                    (string) ($incoming['lines_json'] ?? $keep['lines_json']),
                    (string) ($incoming['summaries_json'] ?? $keep['summaries_json']),
                    (string) ($incoming['installments_json'] ?? $keep['installments_json']),
                    (string) ($incoming['payment_method'] ?? $keep['payment_method']),
                    (string) ($incoming['recipient_vat'] ?? ''),
                    (string) ($incoming['recipient_tax_code'] ?? ''),
                    (int) ($incoming['recipient_mismatch'] ?? 0),
                    (string) ($incoming['original_filename'] ?? $keep['original_filename']),
                    (string) ($incoming['original_path'] ?? $keep['original_path']),
                    date('Y-m-d H:i:s'),
                    $keepId,
                    $householdId,
                ]
            );
            $merged = self::owned($keepId, $householdId);
            if ($merged !== null) {
                SupplierInvoicePayments::ensureDeadlines($merged, $userId);
                SupplierInvoicePayments::refreshStatus(
                    $keepId,
                    DecimalMoney::round2((string) ($merged['total_amount'] ?? '0')),
                    (string) ($merged['invoice_date'] ?? '')
                );
            }
        });
    }

    /** @param array<string, mixed> $invoice */
    public static function updateManual(array $invoice, int $userId, array $data): void
    {
        if ((string) ($invoice['origin'] ?? '') !== 'manuale') {
            throw new \RuntimeException('I dati fiscali delle fatture XML o SDI non si modificano.');
        }
        if (DecimalMoney::cmp((string) ($invoice['paid_amount'] ?? '0'), '0', 2) > 0) {
            throw new \RuntimeException('La fattura non è modificabile dopo un pagamento.');
        }
        $computed = !empty($data['rates'])
            ? FatturaPaReader::computeRates($data['rates'])
            : FatturaPaReader::computeLines(is_array($data['lines'] ?? null) ? $data['lines'] : []);
        if ($computed['lines'] === []) {
            throw new \RuntimeException('Inserisci almeno una riga o un totale per aliquota.');
        }
        Database::execute(
            'UPDATE sdi_received_invoices SET supplier_name = ?, supplier_vat = ?, invoice_number = ?, invoice_date = ?,
                document_type = ?, total_amount = ?, taxable_amount = ?, vat_amount = ?, lines_json = ?, summaries_json = ?,
                installments_json = ?, payment_method = ?, notes = ?, category_id = ?, job_id = ?, contact_id = ?, updated_at = ?
             WHERE id = ? AND household_id = ?',
            [
                (string) ($data['supplier_name'] ?? $invoice['supplier_name']),
                ItalianFiscalId::normalizeVat((string) ($data['supplier_vat'] ?? $invoice['supplier_vat'])),
                (string) ($data['invoice_number'] ?? $invoice['invoice_number']),
                (string) ($data['invoice_date'] ?? $invoice['invoice_date']),
                strtoupper((string) ($data['document_type'] ?? $invoice['document_type'])),
                $computed['total'],
                $computed['taxable'],
                $computed['vat'],
                json_encode($computed['lines'], JSON_UNESCAPED_UNICODE) ?: '[]',
                json_encode($computed['summaries'], JSON_UNESCAPED_UNICODE) ?: '[]',
                json_encode($data['installments'] ?? $invoice['installments'], JSON_UNESCAPED_UNICODE) ?: '[]',
                (string) ($data['payment_method'] ?? $invoice['payment_method']),
                (string) ($data['notes'] ?? $invoice['notes']),
                (int) ($data['category_id'] ?? $invoice['category_id'] ?? 0) ?: null,
                self::jobId($userId, (int) ($data['job_id'] ?? $invoice['job_id'] ?? 0)),
                (int) ($data['contact_id'] ?? $invoice['contact_id'] ?? 0) ?: null,
                date('Y-m-d H:i:s'),
                (int) $invoice['id'],
                (int) $invoice['household_id'],
            ]
        );
        Database::execute('DELETE FROM deadlines WHERE supplier_invoice_id = ? AND COALESCE(is_completed, 0) = 0', [(int) $invoice['id']]);
        $fresh = self::owned((int) $invoice['id'], (int) $invoice['household_id']);
        if ($fresh !== null) {
            SupplierInvoicePayments::ensureDeadlines($fresh, $userId);
            SupplierInvoicePayments::refreshStatus((int) $fresh['id'], (string) $fresh['total_amount'], (string) $fresh['invoice_date']);
        }
    }

    /** @param array<string, mixed> $invoice */
    public static function classify(array $invoice, int $userId, int $categoryId, int $jobId, array $lineLinks = []): void
    {
        $lines = is_array($invoice['lines'] ?? null) ? $invoice['lines'] : [];
        foreach ($lines as $i => $line) {
            if (!isset($lineLinks[$i]) || !is_array($lineLinks[$i])) {
                continue;
            }
            $lines[$i]['category_id'] = (int) ($lineLinks[$i]['category_id'] ?? $line['category_id'] ?? 0);
            $lines[$i]['job_id'] = self::jobId($userId, (int) ($lineLinks[$i]['job_id'] ?? $line['job_id'] ?? 0)) ?? 0;
            $lines[$i]['product_id'] = (int) ($lineLinks[$i]['product_id'] ?? $line['product_id'] ?? 0);
        }
        Database::execute(
            'UPDATE sdi_received_invoices SET category_id = ?, job_id = ?, lines_json = ?, updated_at = ? WHERE id = ? AND household_id = ?',
            [
                $categoryId > 0 ? $categoryId : null,
                self::jobId($userId, $jobId),
                json_encode($lines, JSON_UNESCAPED_UNICODE) ?: '[]',
                date('Y-m-d H:i:s'),
                (int) $invoice['id'],
                (int) $invoice['household_id'],
            ]
        );
    }

    /** @param array<string, mixed> $invoice */
    public static function loadWarehouse(array $invoice, int $userId): int
    {
        if ((int) ($invoice['warehouse_loaded'] ?? 0) === 1) {
            throw new \RuntimeException('Il carico a magazzino è già stato registrato.');
        }
        $hid = (int) $invoice['household_id'];
        $count = 0;
        foreach (($invoice['lines'] ?? []) as $line) {
            $productId = (int) ($line['product_id'] ?? 0);
            $qty = (float) DecimalMoney::of($line['qty'] ?? '0', 3);
            if ($productId < 1 || $qty <= 0) {
                continue;
            }
            \App\Models\Warehouse::record($hid, $userId, [
                'product_id' => $productId,
                'kind' => 'in',
                'qty' => $qty,
                'happened_on' => (string) ($invoice['invoice_date'] ?? date('Y-m-d')),
                'unit_cost' => (float) DecimalMoney::round2((string) ($line['price'] ?? '0')),
                'supplier' => (string) ($invoice['supplier_name'] ?? ''),
                'note' => 'Carico da fattura ' . (string) ($invoice['invoice_number'] ?? ''),
            ]);
            $count++;
        }
        if ($count < 1) {
            throw new \RuntimeException('Abbina almeno una riga a un prodotto.');
        }
        Database::execute(
            'UPDATE sdi_received_invoices SET warehouse_loaded = 1, updated_at = ? WHERE id = ? AND household_id = ?',
            [date('Y-m-d H:i:s'), (int) $invoice['id'], $hid]
        );

        return $count;
    }

    /** @return list<array<string, mixed>> */
    public static function forContact(int $householdId, int $contactId): array
    {
        return self::listed($householdId, ['fornitore' => $contactId]);
    }

    public static function supplierBalance(int $householdId, int $contactId): string
    {
        $balance = '0.00';
        foreach (self::forContact($householdId, $contactId) as $row) {
            if ((int) ($row['duplicate_of_id'] ?? 0) > 0) {
                continue;
            }
            $remaining = (string) ($row['remaining_amount'] ?? '0');
            if (strtoupper((string) ($row['document_type'] ?? '')) === 'TD04') {
                $balance = DecimalMoney::sub($balance, DecimalMoney::round2((string) ($row['total_amount'] ?? '0')), 2);
            } else {
                $balance = DecimalMoney::add($balance, $remaining, 2);
            }
        }

        return $balance;
    }

    /** @return array<string, mixed>|null */
    public static function findDuplicate(int $householdId, int $contactId, string $vat, string $number, string $date, string $type): ?array
    {
        $rows = Database::fetchAll(
            'SELECT * FROM sdi_received_invoices WHERE household_id = ? AND invoice_number = ? AND invoice_date = ? AND COALESCE(document_type, \'TD01\') = ? AND COALESCE(duplicate_of_id, 0) = 0',
            [$householdId, $number, $date, $type]
        );
        foreach ($rows as $row) {
            $sameContact = $contactId > 0 && (int) ($row['contact_id'] ?? 0) === $contactId;
            $sameVat = $vat !== '' && ItalianFiscalId::normalizeVat((string) ($row['supplier_vat'] ?? '')) === $vat;
            if ($sameContact || $sameVat) {
                return $row;
            }
        }

        return null;
    }

    public static function csv(int $householdId, array $filters = []): string
    {
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            return '';
        }
        fputcsv($out, ['Data', 'Fornitore', 'P.IVA', 'Numero', 'Tipo', 'Origine', 'Imponibile', 'IVA', 'Totale', 'Stato', 'Residuo'], ';');
        foreach (self::listed($householdId, $filters) as $row) {
            if ((int) ($row['duplicate_of_id'] ?? 0) > 0) {
                continue;
            }
            fputcsv($out, [
                (string) ($row['invoice_date'] ?? ''),
                (string) ($row['supplier_name'] ?? ''),
                (string) ($row['supplier_vat'] ?? ''),
                (string) ($row['invoice_number'] ?? ''),
                (string) ($row['document_type'] ?? ''),
                self::ORIGINS[(string) ($row['origin'] ?? '')] ?? (string) ($row['origin'] ?? ''),
                (string) ($row['taxable_amount'] ?? ''),
                (string) ($row['vat_amount'] ?? ''),
                (string) ($row['total_amount'] ?? ''),
                self::STATUSES[(string) ($row['payment_status'] ?? '')] ?? (string) ($row['payment_status'] ?? ''),
                (string) ($row['remaining_amount'] ?? ''),
            ], ';');
        }
        rewind($out);
        $csv = stream_get_contents($out) ?: '';
        fclose($out);

        return $csv;
    }

    public static function storeUpload(int $householdId, string $original, string $bytes): string
    {
        $dir = App::path('storage/supplier-invoices/' . $householdId);
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('Impossibile salvare il file.');
        }
        $ext = strtolower((string) pathinfo($original, PATHINFO_EXTENSION));
        $ext = preg_replace('/[^a-z0-9]/', '', $ext) ?: 'bin';
        $name = bin2hex(random_bytes(12)) . '.' . $ext;
        $path = $dir . '/' . $name;
        if (file_put_contents($path, $bytes) === false) {
            throw new \RuntimeException('Impossibile salvare il file.');
        }

        return 'storage/supplier-invoices/' . $householdId . '/' . $name;
    }

    public static function absolutePath(string $relative): string
    {
        $relative = str_replace(['..', '\\'], '', $relative);
        if (!str_starts_with($relative, 'storage/supplier-invoices/')) {
            throw new \RuntimeException('Percorso non valido.');
        }

        return App::path($relative);
    }

    private static function matchOrCreateSupplier(int $userId, string $name, string $vat, bool $create): int
    {
        if ($vat !== '') {
            $row = Database::fetch(
                'SELECT id FROM contacts WHERE user_id = ? AND vat_number = ? LIMIT 1',
                [$userId, $vat]
            );
            if ($row !== null) {
                return (int) $row['id'];
            }
        }
        if ($name !== '') {
            $row = Database::fetch(
                'SELECT id FROM contacts WHERE user_id = ? AND company = ? LIMIT 1',
                [$userId, $name]
            );
            if ($row !== null) {
                return (int) $row['id'];
            }
        }
        if (!$create) {
            return 0;
        }

        return Contact::create([
            'user_id' => $userId,
            'company' => $name !== '' ? $name : ('Fornitore ' . $vat),
            'display_as' => $name !== '' ? $name : ('Fornitore ' . $vat),
            'subject_type' => 'company',
            'vat_number' => $vat,
            'shared_with_family' => 1,
        ]);
    }

    private static function jobId(int $userId, int $jobId): ?int
    {
        if ($jobId < 1) {
            return null;
        }

        return Job::idForHousehold($jobId, $userId);
    }

    /** @param array<string, mixed> $a @param array<string, mixed> $b */
    private static function sameBusiness(array $a, array $b): bool
    {
        $vatA = ItalianFiscalId::normalizeVat((string) ($a['supplier_vat'] ?? ''));
        $vatB = ItalianFiscalId::normalizeVat((string) ($b['supplier_vat'] ?? ''));
        $sameSupplier = ((int) ($a['contact_id'] ?? 0) > 0 && (int) ($a['contact_id'] ?? 0) === (int) ($b['contact_id'] ?? 0))
            || ($vatA !== '' && $vatA === $vatB);

        return $sameSupplier
            && (string) ($a['invoice_number'] ?? '') === (string) ($b['invoice_number'] ?? '')
            && (string) ($a['invoice_date'] ?? '') === (string) ($b['invoice_date'] ?? '')
            && (string) ($a['document_type'] ?? 'TD01') === (string) ($b['document_type'] ?? 'TD01');
    }

    /** @param array<string, mixed> $data */
    private static function storeAttachments(int $householdId, int $id, array $data): void
    {
        $attachments = is_array($data['attachments'] ?? null) ? $data['attachments'] : [];
        if ($attachments === []) {
            return;
        }
        $first = $attachments[0];
        if (!is_array($first) || empty($first['content'])) {
            return;
        }
        $name = (string) ($first['name'] ?? 'allegato.bin');
        $path = self::storeUpload($householdId, $name, (string) $first['content']);
        Database::execute(
            'UPDATE sdi_received_invoices SET attachment_path = ?, attachment_name = ?, attachment_mime = ? WHERE id = ?',
            [$path, mb_substr($name, 0, 240), (string) ($first['format'] ?? ''), $id]
        );
    }
}
