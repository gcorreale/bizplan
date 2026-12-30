<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\CommercialDoc;
use App\Models\Household;
use App\Models\Warehouse;

/**
 * Scarico automatico da DDT confermato o da fattura emessa senza DDT.
 * Ogni quantità esce una sola volta. L'annullamento del DDT storna il movimento.
 */
final class DocumentWarehouse
{
    public static function enabled(int $userId): bool
    {
        $hid = Household::ensure($userId);
        if (!Database::columnExists('households', 'warehouse_auto_unload')) {
            return true;
        }
        $row = Database::fetch('SELECT warehouse_auto_unload FROM households WHERE id = ? LIMIT 1', [$hid]);

        return (int) ($row['warehouse_auto_unload'] ?? 1) === 1;
    }

    /**
     * @param array<string, mixed> $doc
     * @return list<string> avvisi di giacenza insufficiente
     */
    public static function syncDoc(array $doc, int $userId): array
    {
        if (!self::enabled($userId)) {
            return [];
        }
        $kind = (string) ($doc['kind'] ?? '');
        $status = (string) ($doc['status'] ?? '');
        if ($kind === 'ddt') {
            if ($status === 'annullato') {
                self::reverseDoc($doc, $userId);

                return [];
            }
            if (in_array($status, ['confermato', 'pagato'], true)) {
                self::clearReversed($doc, $userId);

                return self::unloadDoc($doc, $userId);
            }

            return [];
        }
        if ($kind === 'invoice' && CommercialDoc::isIssued($doc) && !self::invoiceHasDdt($doc)) {
            return self::unloadDoc($doc, $userId);
        }

        return [];
    }

    /**
     * @param array<string, mixed> $doc
     * @return list<string>
     */
    public static function unloadDoc(array $doc, int $userId): array
    {
        $hid = (int) ($doc['household_id'] ?? Household::ensure($userId));
        if ($hid !== Household::ensure($userId)) {
            return [];
        }
        $warnings = [];
        $lines = CommercialDoc::decodeLines($doc['lines_json'] ?? '[]');
        foreach ($lines as $line) {
            $productId = (int) ($line['product_id'] ?? 0);
            $qty = round((float) ($line['qty'] ?? 0), 3);
            $lineKey = trim((string) ($line['line_key'] ?? ''));
            if ($productId < 1 || $qty <= 0) {
                continue;
            }
            if ($lineKey === '') {
                $lineKey = 'row';
            }
            $sourceRef = 'doc:' . (int) $doc['id'] . ':' . $lineKey;
            if (self::hasMove($hid, $sourceRef)) {
                continue;
            }
            try {
                $product = Warehouse::product($productId, $hid);
            } catch (\RuntimeException) {
                continue;
            }
            $stock = (float) ($product['stock'] ?? 0);
            if ($qty > $stock + 0.0005) {
                $warnings[] = 'Giacenza insufficiente per ' . (string) ($product['name'] ?? 'prodotto')
                    . ' (disponibili ' . Warehouse::formatQty($stock) . ', richiesti ' . Warehouse::formatQty($qty) . ').';
            }
            self::insertMove($hid, $userId, $productId, 'out', $qty, (int) $doc['id'], $sourceRef, 'Scarico da ' . self::docLabel($doc));
        }

        return $warnings;
    }

    /** Se il DDT era stato stornato e viene riconfermato, libera i riferimenti per un nuovo scarico. */
    private static function clearReversed(array $doc, int $userId): void
    {
        $hid = (int) ($doc['household_id'] ?? Household::ensure($userId));
        if ($hid !== Household::ensure($userId) || !Database::columnExists('warehouse_movements', 'source_ref')) {
            return;
        }
        $rows = Database::fetchAll(
            'SELECT id, source_ref FROM warehouse_movements WHERE household_id = ? AND commercial_doc_id = ?',
            [$hid, (int) $doc['id']]
        );
        $hasReverse = false;
        foreach ($rows as $row) {
            if (str_starts_with((string) ($row['source_ref'] ?? ''), 'rev:')) {
                $hasReverse = true;
                break;
            }
        }
        if (!$hasReverse) {
            return;
        }
        Database::execute(
            'DELETE FROM warehouse_movements WHERE household_id = ? AND commercial_doc_id = ?',
            [$hid, (int) $doc['id']]
        );
    }

    /** @param array<string, mixed> $doc */
    public static function reverseDoc(array $doc, int $userId): void
    {
        $hid = (int) ($doc['household_id'] ?? Household::ensure($userId));
        if ($hid !== Household::ensure($userId) || !Database::columnExists('warehouse_movements', 'source_ref')) {
            return;
        }
        $rows = Database::fetchAll(
            'SELECT * FROM warehouse_movements WHERE household_id = ? AND commercial_doc_id = ? AND kind = ?',
            [$hid, (int) $doc['id'], 'out']
        );
        foreach ($rows as $row) {
            $ref = (string) ($row['source_ref'] ?? '');
            $rev = $ref !== '' ? ('rev:' . $ref) : ('rev:move:' . (int) $row['id']);
            if (self::hasMove($hid, $rev)) {
                continue;
            }
            self::insertMove(
                $hid,
                $userId,
                (int) $row['product_id'],
                'in',
                (float) $row['qty'],
                (int) $doc['id'],
                $rev,
                'Storno scarico ' . self::docLabel($doc)
            );
        }
    }

    /** @param array<string, mixed> $invoice */
    public static function invoiceHasDdt(array $invoice): bool
    {
        $hid = (int) ($invoice['household_id'] ?? 0);
        foreach (DocumentFlow::linkedDocs((int) $invoice['id'], $hid) as $linked) {
            if ((string) ($linked['kind'] ?? '') === 'ddt') {
                return true;
            }
        }
        $sourceId = (int) ($invoice['source_doc_id'] ?? 0);
        if ($sourceId > 0) {
            $source = CommercialDoc::find($sourceId);
            if ($source !== null && (string) ($source['kind'] ?? '') === 'ddt') {
                return true;
            }
        }

        return false;
    }

    public static function movesForDoc(int $docId, int $householdId): array
    {
        if (!Database::columnExists('warehouse_movements', 'commercial_doc_id')) {
            return [];
        }

        return Database::fetchAll(
            'SELECT m.*, p.name AS product_name, p.unit
             FROM warehouse_movements m
             INNER JOIN warehouse_products p ON p.id = m.product_id
             WHERE m.household_id = ? AND m.commercial_doc_id = ?
             ORDER BY m.id',
            [$householdId, $docId]
        );
    }

    private static function hasMove(int $householdId, string $sourceRef): bool
    {
        if ($sourceRef === '' || !Database::columnExists('warehouse_movements', 'source_ref')) {
            return false;
        }
        $row = Database::fetch(
            'SELECT id FROM warehouse_movements WHERE household_id = ? AND source_ref = ? LIMIT 1',
            [$householdId, $sourceRef]
        );

        return $row !== null;
    }

    private static function insertMove(
        int $householdId,
        int $userId,
        int $productId,
        string $kind,
        float $qty,
        int $docId,
        string $sourceRef,
        string $note
    ): void {
        Database::insert(
            'INSERT INTO warehouse_movements
             (household_id, user_id, product_id, kind, qty, unit_cost, supplier, note, happened_on, commercial_doc_id, source_ref)
             VALUES (?, ?, ?, ?, ?, NULL, ?, ?, ?, ?, ?)',
            [
                $householdId,
                $userId,
                $productId,
                $kind,
                round($qty, 3),
                '',
                mb_substr($note, 0, 300),
                date('Y-m-d'),
                $docId,
                $sourceRef,
            ]
        );
    }

    /** @param array<string, mixed> $doc */
    private static function docLabel(array $doc): string
    {
        $kind = (string) ($doc['kind'] ?? '');
        $label = CommercialDoc::KINDS[$kind] ?? 'documento';
        $number = trim((string) ($doc['number'] ?? '')) ?: ('#' . (int) ($doc['id'] ?? 0));

        return $label . ' ' . $number;
    }
}
