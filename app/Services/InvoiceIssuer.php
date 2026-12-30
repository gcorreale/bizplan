<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\CommercialDoc;
use App\Models\Deadline;
use App\Models\Household;

final class InvoiceIssuer
{
    /**
     * @param array<string, mixed> $doc
     * @return array<string, mixed>
     */
    public static function issue(array $doc, int $userId): array
    {
        if (!CommercialDoc::isFiscal($doc)) {
            throw new \RuntimeException('Si emettono solo le fatture fiscali.');
        }
        if (CommercialDoc::isLocked($doc)) {
            throw new \RuntimeException('La fattura è già emessa.');
        }
        $hid = (int) ($doc['household_id'] ?? Household::ensure($userId));
        $issued = Database::transaction(static function () use ($doc, $userId, $hid): array {
            $fresh = Database::fetch('SELECT * FROM commercial_docs WHERE id = ? LIMIT 1', [(int) $doc['id']]);
            if ($fresh === null) {
                throw new \RuntimeException('Fattura non trovata.');
            }
            if ((int) ($fresh['household_id'] ?? 0) !== $hid) {
                throw new \RuntimeException('Fattura di un’altra azienda.');
            }
            if (CommercialDoc::isLocked($fresh) && (string) ($fresh['sdi_status'] ?? '') !== 'scartata') {
                throw new \RuntimeException('La fattura è già emessa.');
            }
            $number = trim((string) ($fresh['number'] ?? ''));
            $reissue = (string) ($fresh['sdi_status'] ?? '') === 'scartata' || (string) ($fresh['status'] ?? '') === 'sdi_scartata';
            if ($number === '') {
                $number = self::nextNumberLocked($hid, (string) ($fresh['doc_date'] ?? date('Y-m-d')), $userId);
            }
            $fresh['number'] = $number;
            $check = InvoiceXmlExporter::missingFields($fresh, $userId);
            if ($check !== []) {
                throw new \RuntimeException('Dati mancanti: ' . implode(' ', $check));
            }
            $progressivo = self::nextProgressivo($hid);
            $fresh['xml_progressivo'] = $progressivo;
            $xml = InvoiceXmlExporter::build($fresh, $userId);
            $valid = FatturaPaValidator::validate($xml);
            if (!$valid['ok']) {
                throw new \RuntimeException('XML non valido rispetto allo schema FatturaPA: ' . implode(' ', $valid['errors']));
            }
            $company = Household::fiscalProfile($userId);
            $calc = InvoiceCalculator::compute($fresh, $company);
            $now = date('Y-m-d H:i:s');
            Database::execute(
                'UPDATE commercial_docs SET number = ?, status = ?, issued_at = ?, issued_by = ?, xml_progressivo = ?, sdi_status = ?, collection_status = ?, total_amount = ?, fiscal_snapshot_json = ?, updated_at = ? WHERE id = ? AND household_id = ?',
                [
                    $number,
                    'emessa',
                    $reissue && trim((string) ($fresh['issued_at'] ?? '')) !== '' ? (string) $fresh['issued_at'] : $now,
                    $userId,
                    $progressivo,
                    'da_inviare',
                    'da_incassare',
                    DecimalMoney::toFloat($calc['document_total']),
                    json_encode([
                        'company' => $company,
                        'customer' => [
                            'name' => $fresh['customer_name'] ?? '',
                            'vat' => $fresh['customer_vat'] ?? '',
                            'tax_code' => $fresh['customer_tax_code'] ?? '',
                            'address' => $fresh['customer_address'] ?? '',
                        ],
                    ], JSON_UNESCAPED_UNICODE) ?: '',
                    $now,
                    (int) $fresh['id'],
                    $hid,
                ]
            );
            self::log($hid, (int) $fresh['id'], $userId, $reissue ? 'reissue' : 'issue', 'Numero ' . $number);

            return CommercialDoc::find((int) $fresh['id']) ?? $fresh;
        });
        InvoiceCollections::ensureDeadlines($issued, $userId);
        if (CommercialDoc::normalizeDocumentType((string) ($issued['document_type'] ?? '')) === 'TD04') {
            InvoiceCollections::applyCreditNote($issued, $userId);
        }

        return CommercialDoc::find((int) $issued['id']) ?? $issued;
    }

    public static function markRejected(array $doc, int $userId): void
    {
        if (!CommercialDoc::isIssued($doc)) {
            throw new \RuntimeException('Si può segnalare lo scarto solo su una fattura emessa.');
        }
        $hid = (int) ($doc['household_id'] ?? 0);
        Database::execute(
            'UPDATE commercial_docs SET status = ?, sdi_status = ?, updated_at = ? WHERE id = ? AND household_id = ?',
            ['sdi_scartata', 'scartata', date('Y-m-d H:i:s'), (int) $doc['id'], $hid]
        );
        self::log($hid, (int) $doc['id'], $userId, 'sdi_scartata', 'Fattura segnata come scartata dallo SDI');
    }

    public static function log(int $householdId, int $docId, int $userId, string $type, string $detail = ''): void
    {
        if (!Database::tableExists('invoice_events')) {
            return;
        }
        Database::insert(
            'INSERT INTO invoice_events (household_id, commercial_doc_id, user_id, event_type, detail, created_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$householdId, $docId, $userId, $type, mb_substr($detail, 0, 500), date('Y-m-d H:i:s')]
        );
    }

    /** @return list<array<string, mixed>> */
    public static function events(int $docId, int $householdId): array
    {
        if (!Database::tableExists('invoice_events')) {
            return [];
        }

        return Database::fetchAll(
            'SELECT * FROM invoice_events WHERE commercial_doc_id = ? AND household_id = ? ORDER BY id ASC',
            [$docId, $householdId]
        );
    }

    private static function nextNumberLocked(int $householdId, string $docDate, int $userId): string
    {
        $year = preg_match('/^(\d{4})/', $docDate, $m) === 1 ? (int) $m[1] : (int) date('Y');
        $profile = Household::fiscalProfile($userId);
        $start = max(1, (int) ($profile['invoice_seq_start'] ?? 1));
        $lockSql = Database::driver() === 'mysql'
            ? 'SELECT last_number FROM invoice_sequences WHERE household_id = ? AND year = ? LIMIT 1 FOR UPDATE'
            : 'SELECT last_number FROM invoice_sequences WHERE household_id = ? AND year = ? LIMIT 1';
        $row = Database::fetch($lockSql, [$householdId, $year]);
        if ($row === null) {
            $maxExisting = self::maxExistingNumber($householdId, $year);
            $last = max($start - 1, $maxExisting);
            Database::execute(
                'INSERT INTO invoice_sequences (household_id, year, last_number) VALUES (?, ?, ?)',
                [$householdId, $year, $last]
            );
            $row = ['last_number' => $last];
        }
        $next = ((int) $row['last_number']) + 1;
        if ($next < $start) {
            $next = $start;
        }
        Database::execute(
            'UPDATE invoice_sequences SET last_number = ? WHERE household_id = ? AND year = ?',
            [$next, $householdId, $year]
        );

        return $year . '/' . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
    }

    private static function maxExistingNumber(int $householdId, int $year): int
    {
        $max = 0;
        $rows = Database::fetchAll(
            'SELECT number FROM commercial_docs WHERE household_id = ? AND kind = ? AND COALESCE(NULLIF(invoice_type, \'\'), \'fiscale\') = ?',
            [$householdId, 'invoice', 'fiscale']
        );
        foreach ($rows as $row) {
            $number = (string) ($row['number'] ?? '');
            if (preg_match('/(?:^|\/)' . $year . '\/(\d+)\s*$/', $number, $m) === 1
                || preg_match('/^' . $year . '\/(\d+)\s*$/', $number, $m) === 1
                || preg_match('/(\d+)\s*$/', $number, $m) === 1
            ) {
                $max = max($max, (int) $m[1]);
            }
        }

        return $max;
    }

    private static function nextProgressivo(int $householdId): string
    {
        $row = Database::fetch(
            'SELECT COUNT(*) AS n FROM invoice_events WHERE household_id = ? AND event_type IN (\'issue\', \'reissue\')',
            [$householdId]
        );
        $n = ((int) ($row['n'] ?? 0)) + 1;
        $base = strtoupper(base_convert((string) $n, 10, 36));

        return str_pad(substr($base, -5), 5, '0', STR_PAD_LEFT);
    }
}
