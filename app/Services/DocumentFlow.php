<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\CommercialDoc;
use App\Models\Household;
use RuntimeException;

/**
 * Conversioni preventivo → ordine → DDT → fattura, anche parziali.
 * I collegamenti restano in commercial_doc_links e commercial_doc_line_uses.
 */
final class DocumentFlow
{
    public const NEXT = [
        'quote' => 'order',
        'order' => 'ddt',
        'ddt' => 'invoice',
    ];

    /** @param list<array<string, mixed>> $lines */
    public static function withLineKeys(array $lines): array
    {
        $out = [];
        foreach (array_values($lines) as $i => $line) {
            if (!is_array($line)) {
                continue;
            }
            $key = trim((string) ($line['line_key'] ?? ''));
            if ($key === '') {
                $key = 'L' . ($i + 1) . '-' . bin2hex(random_bytes(3));
            }
            $line['line_key'] = mb_substr($key, 0, 40);
            $out[] = $line;
        }

        return $out;
    }

    public static function persistLineKeys(array $doc): array
    {
        $lines = self::withLineKeys(CommercialDoc::decodeLines($doc['lines_json'] ?? '[]'));
        $encoded = CommercialDoc::encodeLines($lines);
        if ($encoded !== (string) ($doc['lines_json'] ?? '')) {
            Database::execute(
                'UPDATE commercial_docs SET lines_json = ? WHERE id = ?',
                [$encoded, (int) $doc['id']]
            );
            $doc['lines_json'] = $encoded;
        }

        return $doc;
    }

    public static function nextKind(string $kind): string
    {
        return self::NEXT[$kind] ?? '';
    }

    /**
     * Quantità già convertita verso un tipo di documento destinazione.
     */
    public static function usedQty(int $sourceDocId, string $lineKey, string $destKind): float
    {
        if (!Database::tableExists('commercial_doc_line_uses')) {
            return 0.0;
        }
        $row = Database::fetch(
            'SELECT COALESCE(SUM(u.qty), 0) AS q
             FROM commercial_doc_line_uses u
             INNER JOIN commercial_docs d ON d.id = u.dest_doc_id
             WHERE u.source_doc_id = ? AND u.source_line_key = ? AND d.kind = ?
               AND d.status <> ?',
            [$sourceDocId, $lineKey, $destKind, 'annullato']
        );

        return round((float) ($row['q'] ?? 0), 3);
    }

    /**
     * @param array<string, mixed> $doc
     * @return list<array<string, mixed>>
     */
    public static function remainingLines(array $doc, string $destKind): array
    {
        $doc = self::persistLineKeys($doc);
        $out = [];
        foreach (CommercialDoc::decodeLines($doc['lines_json'] ?? '[]') as $line) {
            $qty = (float) ($line['qty'] ?? 0);
            $used = self::usedQty((int) $doc['id'], (string) $line['line_key'], $destKind);
            $left = round(max(0, $qty - $used), 3);
            $line['qty_used'] = $used;
            $line['qty_remaining'] = $left;
            $out[] = $line;
        }

        return $out;
    }

    public static function hasRemaining(array $doc, string $destKind): bool
    {
        foreach (self::remainingLines($doc, $destKind) as $line) {
            if ((float) ($line['qty_remaining'] ?? 0) > 0.0005) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $source
     * @param array<string, float|int|string> $qtyByKey empty = all remaining
     * @return array<string, mixed>
     */
    public static function convert(array $source, int $userId, string $destKind, array $qtyByKey = []): array
    {
        $hid = (int) ($source['household_id'] ?? 0);
        if ($hid < 1 || $hid !== Household::ensure($userId)) {
            throw new RuntimeException('Documento di un’altra azienda.');
        }
        $sourceKind = (string) ($source['kind'] ?? '');
        $allowed = self::nextKind($sourceKind);
        $legacyQuoteInvoice = $sourceKind === 'quote' && $destKind === 'invoice';
        if ($destKind !== $allowed && !$legacyQuoteInvoice) {
            throw new RuntimeException('Conversione non prevista per questo documento.');
        }
        if ((string) ($source['status'] ?? '') === 'annullato') {
            throw new RuntimeException('Il documento è annullato.');
        }
        $source = self::persistLineKeys($source);
        $picked = self::pickLines($source, $destKind, $qtyByKey);
        if ($picked === []) {
            throw new RuntimeException('Non restano quantità da convertire.');
        }

        $number = $destKind === 'invoice'
            ? ''
            : CommercialDoc::nextNumber($hid, $destKind);
        $note = self::originNote($source);
        $notes = trim((string) ($source['notes'] ?? ''));
        $notes = $notes === '' ? $note : ($notes . "\n" . $note);

        $payload = [
            'user_id' => $userId,
            'household_id' => $hid,
            'kind' => $destKind,
            'invoice_type' => $destKind === 'invoice' ? 'fiscale' : '',
            'number' => $number,
            'doc_date' => date('Y-m-d'),
            'customer_name' => (string) ($source['customer_name'] ?? ''),
            'customer_vat' => (string) ($source['customer_vat'] ?? ''),
            'customer_address' => (string) ($source['customer_address'] ?? ''),
            'status' => 'bozza',
            'currency' => (string) ($source['currency'] ?? 'EUR'),
            'notes' => mb_substr($notes, 0, 4000),
            'lines_json' => CommercialDoc::encodeLines($picked),
            'total_amount' => CommercialDoc::sumLines($picked),
            'shared_with_family' => (int) ($source['shared_with_family'] ?? 1) === 1 ? 1 : 0,
            'contact_id' => (int) ($source['contact_id'] ?? 0) ?: null,
            'job_id' => (int) ($source['job_id'] ?? 0) ?: null,
            'source_doc_id' => (int) $source['id'],
        ];
        if ($destKind === 'invoice') {
            $payload = array_merge($payload, CommercialDoc::invoiceExtrasFrom($source));
            $payload['issued_following'] = $sourceKind === 'order' ? 'ordine' : (string) ($payload['issued_following'] ?? '');
        }
        $destId = CommercialDoc::create($payload);
        self::link($hid, (int) $source['id'], $destId);
        self::recordUses($hid, (int) $source['id'], $destId, $picked);

        $created = CommercialDoc::find($destId);
        if ($created === null) {
            throw new RuntimeException('Conversione non riuscita.');
        }

        return $created;
    }

    /**
     * Accorpa più DDT dello stesso cliente in una fattura, usando le quantità residue.
     *
     * @param list<int> $ddtIds
     * @return array<string, mixed>
     */
    public static function mergeDdtsToInvoice(array $ddtIds, int $userId): array
    {
        $hid = Household::ensure($userId);
        $ddtIds = array_values(array_unique(array_filter(array_map('intval', $ddtIds), static fn (int $id): bool => $id > 0)));
        if ($ddtIds === []) {
            throw new RuntimeException('Seleziona almeno un DDT.');
        }
        $docs = [];
        $customer = null;
        $contactId = 0;
        foreach ($ddtIds as $id) {
            $doc = CommercialDoc::find($id);
            if ($doc === null || (int) ($doc['household_id'] ?? 0) !== $hid || (string) ($doc['kind'] ?? '') !== 'ddt') {
                throw new RuntimeException('DDT non trovato in questa azienda.');
            }
            if ((string) ($doc['status'] ?? '') === 'annullato') {
                throw new RuntimeException('Un DDT selezionato è annullato.');
            }
            $name = mb_strtolower(trim((string) ($doc['customer_name'] ?? '')));
            if ($customer === null) {
                $customer = $name;
                $contactId = (int) ($doc['contact_id'] ?? 0);
            } elseif ($name !== $customer) {
                throw new RuntimeException('Si possono accorpare solo DDT dello stesso cliente.');
            }
            $docs[] = self::persistLineKeys($doc);
        }

        $picked = [];
        foreach ($docs as $doc) {
            foreach (self::pickLines($doc, 'invoice', []) as $line) {
                $picked[] = $line;
            }
        }
        if ($picked === []) {
            throw new RuntimeException('I DDT selezionati sono già fatturati.');
        }
        $first = $docs[0];
        $labels = [];
        foreach ($docs as $doc) {
            $labels[] = trim((string) ($doc['number'] ?? '')) ?: ('#' . (int) $doc['id']);
        }
        $note = 'Da DDT ' . implode(', ', $labels);
        $payload = [
            'user_id' => $userId,
            'household_id' => $hid,
            'kind' => 'invoice',
            'invoice_type' => 'fiscale',
            'number' => '',
            'doc_date' => date('Y-m-d'),
            'customer_name' => (string) ($first['customer_name'] ?? ''),
            'customer_vat' => (string) ($first['customer_vat'] ?? ''),
            'customer_address' => (string) ($first['customer_address'] ?? ''),
            'status' => 'bozza',
            'currency' => (string) ($first['currency'] ?? 'EUR'),
            'notes' => mb_substr($note, 0, 4000),
            'lines_json' => CommercialDoc::encodeLines($picked),
            'total_amount' => CommercialDoc::sumLines($picked),
            'shared_with_family' => 1,
            'contact_id' => $contactId > 0 ? $contactId : null,
            'job_id' => (int) ($first['job_id'] ?? 0) ?: null,
            'source_doc_id' => (int) $first['id'],
            ...CommercialDoc::invoiceExtrasFrom($first),
        ];
        $destId = CommercialDoc::create($payload);
        foreach ($docs as $doc) {
            self::link($hid, (int) $doc['id'], $destId);
            $fromThis = array_values(array_filter(
                $picked,
                static fn (array $line): bool => (int) ($line['source_doc_id'] ?? 0) === (int) $doc['id']
            ));
            self::recordUses($hid, (int) $doc['id'], $destId, $fromThis);
        }
        $created = CommercialDoc::find($destId);
        if ($created === null) {
            throw new RuntimeException('Fattura non creata.');
        }

        return $created;
    }

    /** @return list<array<string, mixed>> */
    public static function linkedDocs(int $docId, int $householdId): array
    {
        if (!Database::tableExists('commercial_doc_links')) {
            return [];
        }

        return Database::fetchAll(
            'SELECT d.id, d.kind, d.number, d.doc_date, d.status, d.customer_name
             FROM commercial_doc_links l
             INNER JOIN commercial_docs d ON d.id = CASE WHEN l.source_id = ? THEN l.dest_id ELSE l.source_id END
             WHERE l.household_id = ? AND (l.source_id = ? OR l.dest_id = ?)
             ORDER BY d.doc_date, d.id',
            [$docId, $householdId, $docId, $docId]
        );
    }

    public static function forgetDoc(int $docId): void
    {
        if (Database::tableExists('commercial_doc_line_uses')) {
            Database::execute('DELETE FROM commercial_doc_line_uses WHERE source_doc_id = ? OR dest_doc_id = ?', [$docId, $docId]);
        }
        if (Database::tableExists('commercial_doc_links')) {
            Database::execute('DELETE FROM commercial_doc_links WHERE source_id = ? OR dest_id = ?', [$docId, $docId]);
        }
    }

    /**
     * @param array<string, mixed> $source
     * @param array<string, float|int|string> $qtyByKey
     * @return list<array<string, mixed>>
     */
    private static function pickLines(array $source, string $destKind, array $qtyByKey): array
    {
        $picked = [];
        foreach (self::remainingLines($source, $destKind) as $line) {
            $key = (string) $line['line_key'];
            $left = (float) $line['qty_remaining'];
            if ($left <= 0.0005) {
                continue;
            }
            if ($qtyByKey === []) {
                $qty = $left;
            } elseif (!array_key_exists($key, $qtyByKey)) {
                continue;
            } else {
                $raw = $qtyByKey[$key];
                $qty = is_numeric($raw) ? (float) $raw : (parse_amount_it((string) $raw) ?? 0.0);
            }
            $qty = round($qty, 3);
            if ($qty <= 0.0005) {
                continue;
            }
            if ($qty - $left > 0.0005) {
                throw new RuntimeException('La quantità supera il residuo della riga «' . (string) ($line['description'] ?? '') . '».');
            }
            $copy = $line;
            $copy['qty'] = $qty;
            $copy['source_doc_id'] = (int) $source['id'];
            $copy['source_line_key'] = $key;
            $copy['line_key'] = 'L-' . bin2hex(random_bytes(4));
            unset($copy['qty_used'], $copy['qty_remaining']);
            $picked[] = $copy;
        }

        return $picked;
    }

    /** @param list<array<string, mixed>> $lines */
    private static function recordUses(int $householdId, int $sourceId, int $destId, array $lines): void
    {
        foreach ($lines as $line) {
            $key = (string) ($line['source_line_key'] ?? '');
            if ($key === '') {
                continue;
            }
            Database::insert(
                'INSERT INTO commercial_doc_line_uses
                 (household_id, source_doc_id, source_line_key, dest_doc_id, qty)
                 VALUES (?, ?, ?, ?, ?)',
                [$householdId, $sourceId, $key, $destId, (float) ($line['qty'] ?? 0)]
            );
        }
    }

    private static function link(int $householdId, int $sourceId, int $destId): void
    {
        Database::insert(
            'INSERT INTO commercial_doc_links (household_id, source_id, dest_id) VALUES (?, ?, ?)',
            [$householdId, $sourceId, $destId]
        );
    }

    /** @param array<string, mixed> $source */
    private static function originNote(array $source): string
    {
        $kind = (string) ($source['kind'] ?? '');
        $label = match ($kind) {
            'quote' => 'preventivo',
            'order' => 'ordine',
            'ddt' => 'DDT',
            default => 'documento',
        };
        $number = trim((string) ($source['number'] ?? '')) ?: ('#' . (int) ($source['id'] ?? 0));
        $date = (string) ($source['doc_date'] ?? date('Y-m-d'));
        $ts = strtotime($date) ?: time();

        return 'Da ' . $label . ' n. ' . $number . ' del ' . date('d/m/Y', $ts);
    }
}
