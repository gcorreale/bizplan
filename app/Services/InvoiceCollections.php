<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Account;
use App\Models\CommercialDoc;
use App\Models\Deadline;
use App\Models\Household;
use App\Models\Transaction;

final class InvoiceCollections
{
    /** @param array<string, mixed> $doc */
    public static function ensureDeadlines(array $doc, int $userId): void
    {
        if (!CommercialDoc::isFiscal($doc) || CommercialDoc::normalizeDocumentType((string) ($doc['document_type'] ?? '')) === 'TD04') {
            return;
        }
        $existing = Database::fetchAll(
            'SELECT id FROM deadlines WHERE commercial_doc_id = ?',
            [(int) $doc['id']]
        );
        if ($existing !== []) {
            return;
        }
        $company = Household::fiscalProfile($userId);
        $calc = InvoiceCalculator::compute($doc, $company);
        $installments = CommercialDoc::decodeInstallments($doc['payment_installments_json'] ?? '[]');
        if ($installments === []) {
            $due = (string) ($doc['payment_due_on'] ?? '');
            if ($due === '') {
                $due = (string) ($doc['doc_date'] ?? date('Y-m-d'));
            }
            $installments = [['due_on' => $due, 'amount' => $calc['amount_due']]];
        }
        $n = count($installments);
        $customer = trim((string) ($doc['customer_name'] ?? 'Cliente'));
        $number = trim((string) ($doc['number'] ?? ''));
        foreach ($installments as $i => $rata) {
            $due = (string) ($rata['due_on'] ?? $doc['doc_date']);
            $amount = DecimalMoney::toFloat((string) ($rata['amount'] ?? $calc['amount_due']));
            Deadline::create([
                'user_id' => $userId,
                'title' => 'Incasso fattura ' . $number . ($n > 1 ? ' rata ' . ($i + 1) : ''),
                'description' => 'Scadenza collegata alla fattura ' . $number,
                'due_on' => $due,
                'amount' => $amount,
                'is_active' => 1,
                'shared_with_family' => (int) ($doc['shared_with_family'] ?? 1) === 1 ? 1 : 0,
                'recipient' => $customer,
                'recipient_type' => 'cliente',
                'commercial_doc_id' => (int) $doc['id'],
                'invoice_installment' => $i + 1,
                'payment_method' => (string) ($doc['payment_method'] ?? ''),
            ]);
        }
    }

    /**
     * @param array<string, mixed> $doc
     * @return array<string, mixed>
     */
    public static function collect(array $doc, int $userId, int $accountId, string $amount, string $date, string $notes = '', ?int $deadlineId = null): array
    {
        if (!CommercialDoc::isIssued($doc)) {
            throw new \RuntimeException('Si registrano incassi solo sulle fatture emesse.');
        }
        if (CommercialDoc::normalizeDocumentType((string) ($doc['document_type'] ?? '')) === 'TD04') {
            throw new \RuntimeException('La nota di credito non genera incassi.');
        }
        $account = Account::findOwned($accountId, $userId);
        $hid = (int) ($doc['household_id'] ?? Household::ensure($userId));
        $calc = InvoiceCalculator::compute($doc, Household::fiscalProfile($userId));
        $dueTotal = $calc['amount_due'];
        $already = self::collectedAmount((int) $doc['id']);
        $pay = DecimalMoney::round2($amount);
        if (DecimalMoney::cmp($pay, '0', 2) <= 0) {
            throw new \RuntimeException('Indica un importo di incasso maggiore di zero.');
        }
        $remaining = DecimalMoney::sub($dueTotal, $already, 2);
        if (DecimalMoney::cmp($pay, $remaining, 2) > 0) {
            throw new \RuntimeException('L’incasso supera il residuo da incassare (' . $remaining . ').');
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            $date = date('Y-m-d');
        }

        return Database::transaction(static function () use ($doc, $userId, $account, $pay, $date, $notes, $deadlineId, $hid, $dueTotal): array {
            $dup = Database::fetch(
                'SELECT id FROM invoice_collections WHERE commercial_doc_id = ? AND amount = ? AND collected_on = ? AND reversed = 0 LIMIT 1',
                [(int) $doc['id'], DecimalMoney::toFloat($pay), $date]
            );
            if ($dup !== null) {
                throw new \RuntimeException('Incasso già registrato per questa fattura, importo e data.');
            }
            $txId = Transaction::create([
                'user_id' => $userId,
                'account_id' => (int) $account['id'],
                'type' => 'income',
                'amount' => DecimalMoney::toFloat($pay),
                'description' => 'Incasso fattura ' . (string) ($doc['number'] ?? ''),
                'occurred_on' => $date,
                'hide_from_family' => 0,
                'commercial_doc_id' => (int) $doc['id'],
            ]);
            $collectionId = Database::insert(
                'INSERT INTO invoice_collections (household_id, commercial_doc_id, user_id, account_id, transaction_id, deadline_id, amount, collected_on, notes, reversed, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?)',
                [$hid, (int) $doc['id'], $userId, (int) $account['id'], $txId, $deadlineId, DecimalMoney::toFloat($pay), $date, mb_substr($notes, 0, 500), date('Y-m-d H:i:s')]
            );
            Database::execute('UPDATE transactions SET invoice_collection_id = ? WHERE id = ?', [$collectionId, $txId]);
            self::refreshStatus((int) $doc['id'], $dueTotal);
            if ($deadlineId !== null && $deadlineId > 0) {
                $left = DecimalMoney::sub($dueTotal, self::collectedAmount((int) $doc['id']), 2);
                if (DecimalMoney::cmp($left, '0', 2) <= 0) {
                    Database::execute('UPDATE deadlines SET is_completed = 1, updated_at = ? WHERE id = ? AND commercial_doc_id = ?', [date('Y-m-d H:i:s'), $deadlineId, (int) $doc['id']]);
                }
            } elseif (DecimalMoney::cmp(DecimalMoney::sub($dueTotal, self::collectedAmount((int) $doc['id']), 2), '0', 2) <= 0) {
                Database::execute('UPDATE deadlines SET is_completed = 1, updated_at = ? WHERE commercial_doc_id = ?', [date('Y-m-d H:i:s'), (int) $doc['id']]);
            }
            InvoiceIssuer::log($hid, (int) $doc['id'], $userId, 'collect', 'Incasso ' . $pay);

            return Database::fetch('SELECT * FROM invoice_collections WHERE id = ?', [$collectionId]) ?? [];
        });
    }

    /** @param array<string, mixed> $creditNote */
    public static function applyCreditNote(array $creditNote, int $userId): void
    {
        $relatedId = (int) ($creditNote['related_invoice_id'] ?? 0);
        if ($relatedId < 1) {
            return;
        }
        $original = Database::fetch('SELECT * FROM commercial_docs WHERE id = ? LIMIT 1', [$relatedId]);
        if ($original === null) {
            return;
        }
        if ((int) ($original['household_id'] ?? 0) !== (int) ($creditNote['household_id'] ?? 0)) {
            throw new \RuntimeException('La nota di credito deve appartenere alla stessa azienda della fattura.');
        }
        $already = Database::fetch(
            'SELECT id FROM invoice_events WHERE commercial_doc_id = ? AND event_type = ? AND detail = ? LIMIT 1',
            [$relatedId, 'credit_note', 'TD04 #' . (int) $creditNote['id']]
        );
        if ($already !== null) {
            return;
        }
        $calc = InvoiceCalculator::compute($creditNote, Household::fiscalProfile($userId));
        $creditAmount = $calc['amount_due'];
        $collected = self::collectedAmount($relatedId);
        $toReverse = DecimalMoney::cmp($creditAmount, $collected, 2) < 0 ? $creditAmount : $collected;
        if (DecimalMoney::cmp($toReverse, '0', 2) > 0) {
            $collections = Database::fetchAll(
                'SELECT * FROM invoice_collections WHERE commercial_doc_id = ? AND COALESCE(reversed, 0) = 0 ORDER BY id DESC',
                [$relatedId]
            );
            $left = $toReverse;
            foreach ($collections as $row) {
                if (DecimalMoney::cmp($left, '0', 2) <= 0) {
                    break;
                }
                $amt = DecimalMoney::round2((string) $row['amount']);
                $alreadyRev = DecimalMoney::round2((string) ($row['reversed_amount'] ?? '0'));
                $open = DecimalMoney::sub($amt, $alreadyRev, 2);
                if (DecimalMoney::cmp($open, '0', 2) <= 0) {
                    continue;
                }
                $use = DecimalMoney::cmp($open, $left, 2) <= 0 ? $open : $left;
                Transaction::create([
                    'user_id' => $userId,
                    'account_id' => (int) $row['account_id'],
                    'type' => 'expense',
                    'amount' => DecimalMoney::toFloat($use),
                    'description' => 'Storno incasso per nota di credito ' . (string) ($creditNote['number'] ?? ''),
                    'occurred_on' => date('Y-m-d'),
                    'hide_from_family' => 0,
                    'commercial_doc_id' => $relatedId,
                ]);
                $prevRev = DecimalMoney::round2((string) ($row['reversed_amount'] ?? '0'));
                $newRev = DecimalMoney::add($prevRev, $use, 2);
                $fully = DecimalMoney::cmp($newRev, $amt, 2) >= 0 ? 1 : 0;
                Database::execute(
                    'UPDATE invoice_collections SET reversed_amount = ?, reversed = ? WHERE id = ?',
                    [DecimalMoney::toFloat($newRev), $fully, (int) $row['id']]
                );
                $left = DecimalMoney::sub($left, $use, 2);
            }
        }
        $origCalc = InvoiceCalculator::compute($original, Household::fiscalProfile($userId));
        self::refreshStatus($relatedId, $origCalc['amount_due']);
        InvoiceIssuer::log((int) $original['household_id'], $relatedId, $userId, 'credit_note', 'TD04 #' . (int) $creditNote['id']);
    }

    public static function collectedAmount(int $docId): string
    {
        if (!Database::tableExists('invoice_collections')) {
            return '0.00';
        }
        $row = Database::fetch(
            'SELECT COALESCE(SUM(amount - COALESCE(reversed_amount, 0)), 0) AS total FROM invoice_collections WHERE commercial_doc_id = ?',
            [$docId]
        );

        return DecimalMoney::round2((string) ($row['total'] ?? '0'));
    }

    public static function refreshStatus(int $docId, string $dueTotal): void
    {
        $collected = self::collectedAmount($docId);
        $status = 'da_incassare';
        if (DecimalMoney::cmp($collected, '0', 2) > 0 && DecimalMoney::cmp($collected, $dueTotal, 2) < 0) {
            $status = 'parziale';
        } elseif (DecimalMoney::cmp($collected, $dueTotal, 2) >= 0 && DecimalMoney::cmp($dueTotal, '0', 2) > 0) {
            $status = 'pagata';
        }
        $doc = Database::fetch('SELECT payment_due_on, doc_date FROM commercial_docs WHERE id = ?', [$docId]);
        $due = (string) ($doc['payment_due_on'] ?? '');
        if ($status !== 'pagata' && $due !== '' && $due < date('Y-m-d')) {
            $status = $status === 'parziale' ? 'parziale' : 'scaduta';
        }
        Database::execute(
            'UPDATE commercial_docs SET collection_status = ?, updated_at = ? WHERE id = ?',
            [$status, date('Y-m-d H:i:s'), $docId]
        );
    }

    /** @return list<array<string, mixed>> */
    public static function forDoc(int $docId): array
    {
        if (!Database::tableExists('invoice_collections')) {
            return [];
        }

        return Database::fetchAll(
            'SELECT * FROM invoice_collections WHERE commercial_doc_id = ? ORDER BY id ASC',
            [$docId]
        );
    }

    /**
     * @param list<int> $userIds
     * @return list<array<string, mixed>>
     */
    public static function ledger(array $userIds, int $householdId): array
    {
        if ($userIds === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($userIds), '?'));
        $rows = Database::fetchAll(
            "SELECT * FROM commercial_docs WHERE household_id = ? AND kind = 'invoice' AND COALESCE(NULLIF(invoice_type, ''), 'fiscale') = 'fiscale' AND issued_at <> '' AND user_id IN ($in) ORDER BY doc_date DESC, id DESC",
            [$householdId, ...$userIds]
        );
        $today = date('Y-m-d');
        foreach ($rows as &$row) {
            $calc = InvoiceCalculator::compute($row, Household::fiscalProfile((int) $row['user_id']));
            $collected = self::collectedAmount((int) $row['id']);
            $row['amount_due'] = $calc['amount_due'];
            $row['amount_collected'] = $collected;
            $row['amount_remaining'] = DecimalMoney::sub($calc['amount_due'], $collected, 2);
            $status = (string) ($row['collection_status'] ?? 'da_incassare');
            $due = (string) ($row['payment_due_on'] ?? '');
            if ($status !== 'pagata' && $due !== '' && $due < $today) {
                $status = $status === 'parziale' ? 'parziale' : 'scaduta';
            }
            $row['collection_status'] = $status;
        }
        unset($row);

        return $rows;
    }
}
