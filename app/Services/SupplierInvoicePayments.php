<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Account;
use App\Models\Deadline;
use App\Models\Household;
use App\Models\Transaction;

final class SupplierInvoicePayments
{
    /** @param array<string, mixed> $invoice */
    public static function ensureDeadlines(array $invoice, int $userId): int
    {
        if (strtoupper((string) ($invoice['document_type'] ?? 'TD01')) === 'TD04') {
            return (int) ($invoice['deadline_id'] ?? 0);
        }
        $invoiceId = (int) ($invoice['id'] ?? 0);
        if ($invoiceId < 1 || $userId < 1) {
            return 0;
        }
        $existing = Database::fetchAll(
            'SELECT id FROM deadlines WHERE supplier_invoice_id = ?',
            [$invoiceId]
        );
        if ($existing !== []) {
            return (int) $existing[0]['id'];
        }
        $installments = self::installments($invoice);
        $firstId = 0;
        $n = count($installments);
        $supplier = trim((string) ($invoice['supplier_name'] ?? 'Fornitore'));
        $number = trim((string) ($invoice['invoice_number'] ?? ''));
        foreach ($installments as $i => $rata) {
            $id = Deadline::create([
                'user_id' => $userId,
                'title' => 'Pagamento fattura ' . ($number !== '' ? $number : 'fornitore') . ($n > 1 ? ' rata ' . ($i + 1) : ''),
                'description' => 'Scadenza collegata alla fattura fornitore ' . $number,
                'due_on' => (string) ($rata['due_on'] ?? $invoice['invoice_date'] ?? date('Y-m-d')),
                'amount' => DecimalMoney::toFloat((string) ($rata['amount'] ?? $invoice['total_amount'] ?? '0')),
                'is_active' => 1,
                'shared_with_family' => 1,
                'recipient' => $supplier,
                'recipient_type' => 'fornitore',
                'supplier_invoice_id' => $invoiceId,
                'payment_method' => (string) ($invoice['payment_method'] ?? ''),
            ]);
            if ($firstId === 0) {
                $firstId = $id;
            }
        }
        if ($firstId > 0) {
            Database::execute(
                'UPDATE sdi_received_invoices SET deadline_id = ? WHERE id = ? AND household_id = ?',
                [$firstId, $invoiceId, (int) $invoice['household_id']]
            );
        }

        return $firstId;
    }

    /**
     * @param array<string, mixed> $invoice
     * @return array<string, mixed>
     */
    public static function pay(
        array $invoice,
        int $userId,
        int $accountId,
        string $amount,
        string $date,
        string $notes = '',
        ?int $deadlineId = null,
        ?int $existingTransactionId = null
    ): array {
        if ((int) ($invoice['duplicate_of_id'] ?? 0) > 0) {
            throw new \RuntimeException('Unisci prima il duplicato.');
        }
        if (strtoupper((string) ($invoice['document_type'] ?? '')) === 'TD04') {
            throw new \RuntimeException('La nota di credito non genera pagamenti.');
        }
        $hid = (int) ($invoice['household_id'] ?? 0);
        if ($hid !== Household::ensure($userId)) {
            throw new \RuntimeException('Fattura di un’altra azienda.');
        }
        $pay = DecimalMoney::round2($amount);
        if (DecimalMoney::cmp($pay, '0', 2) <= 0) {
            throw new \RuntimeException('Indica un importo di pagamento maggiore di zero.');
        }
        $dueTotal = DecimalMoney::round2((string) ($invoice['total_amount'] ?? '0'));
        $already = self::paidAmount((int) $invoice['id']);
        $remaining = DecimalMoney::sub($dueTotal, $already, 2);
        if (DecimalMoney::cmp($pay, $remaining, 2) > 0) {
            throw new \RuntimeException('Il pagamento supera il residuo da pagare (' . $remaining . ').');
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            $date = date('Y-m-d');
        }

        return Database::transaction(static function () use ($invoice, $userId, $accountId, $pay, $date, $notes, $deadlineId, $existingTransactionId, $hid, $dueTotal): array {
            $txId = 0;
            $account = 0;
            if ($existingTransactionId !== null && $existingTransactionId > 0) {
                $tx = Transaction::findOwned($existingTransactionId, $userId);
                if ((string) ($tx['type'] ?? '') !== 'expense') {
                    throw new \RuntimeException('Collega un’uscita già registrata.');
                }
                $used = Database::fetch(
                    'SELECT id FROM supplier_invoice_payments WHERE transaction_id = ? LIMIT 1',
                    [$existingTransactionId]
                );
                if ($used !== null) {
                    throw new \RuntimeException('Questa uscita è già collegata a una fattura fornitore.');
                }
                $txId = $existingTransactionId;
                $account = (int) ($tx['account_id'] ?? 0);
                Database::execute(
                    'UPDATE transactions SET supplier_invoice_id = ?, category_id = COALESCE(NULLIF(category_id, 0), ?), job_id = COALESCE(NULLIF(job_id, 0), ?) WHERE id = ?',
                    [(int) $invoice['id'], (int) ($invoice['category_id'] ?? 0) ?: null, (int) ($invoice['job_id'] ?? 0) ?: null, $txId]
                );
            } else {
                $accountRow = Account::findOwned($accountId, $userId);
                $account = (int) $accountRow['id'];
                $txId = Transaction::create([
                    'user_id' => $userId,
                    'account_id' => $account,
                    'category_id' => (int) ($invoice['category_id'] ?? 0) ?: null,
                    'type' => 'expense',
                    'amount' => DecimalMoney::toFloat($pay),
                    'description' => 'Pagamento fattura ' . (string) ($invoice['invoice_number'] ?? '') . ' ' . (string) ($invoice['supplier_name'] ?? ''),
                    'occurred_on' => $date,
                    'hide_from_family' => 0,
                    'job_id' => (int) ($invoice['job_id'] ?? 0) ?: null,
                    'supplier_invoice_id' => (int) $invoice['id'],
                    'payment_method' => (string) ($invoice['payment_method'] ?? ''),
                ]);
            }
            $paymentId = Database::insert(
                'INSERT INTO supplier_invoice_payments (household_id, invoice_id, user_id, account_id, transaction_id, deadline_id, amount, paid_on, notes, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$hid, (int) $invoice['id'], $userId, $account, $txId, $deadlineId, DecimalMoney::toFloat($pay), $date, mb_substr($notes, 0, 500), date('Y-m-d H:i:s')]
            );
            Database::execute('UPDATE transactions SET supplier_payment_id = ? WHERE id = ?', [$paymentId, $txId]);
            self::refreshStatus((int) $invoice['id'], $dueTotal, (string) ($invoice['invoice_date'] ?? ''));
            if ($deadlineId !== null && $deadlineId > 0) {
                $left = DecimalMoney::sub($dueTotal, self::paidAmount((int) $invoice['id']), 2);
                if (DecimalMoney::cmp($left, '0', 2) <= 0) {
                    Database::execute(
                        'UPDATE deadlines SET is_completed = 1, updated_at = ? WHERE id = ? AND supplier_invoice_id = ?',
                        [date('Y-m-d H:i:s'), $deadlineId, (int) $invoice['id']]
                    );
                }
            } elseif (DecimalMoney::cmp(DecimalMoney::sub($dueTotal, self::paidAmount((int) $invoice['id']), 2), '0', 2) <= 0) {
                Database::execute(
                    'UPDATE deadlines SET is_completed = 1, updated_at = ? WHERE supplier_invoice_id = ?',
                    [date('Y-m-d H:i:s'), (int) $invoice['id']]
                );
            }

            return Database::fetch('SELECT * FROM supplier_invoice_payments WHERE id = ?', [$paymentId]) ?? [];
        });
    }

    public static function paidAmount(int $invoiceId): string
    {
        if (!Database::tableExists('supplier_invoice_payments')) {
            return '0.00';
        }
        $row = Database::fetch(
            'SELECT COALESCE(SUM(amount), 0) AS total FROM supplier_invoice_payments WHERE invoice_id = ?',
            [$invoiceId]
        );

        return DecimalMoney::round2((string) ($row['total'] ?? '0'));
    }

    public static function refreshStatus(int $invoiceId, string $dueTotal, string $invoiceDate = ''): void
    {
        $paid = self::paidAmount($invoiceId);
        $status = 'da_pagare';
        if (DecimalMoney::cmp($paid, '0', 2) > 0 && DecimalMoney::cmp($paid, $dueTotal, 2) < 0) {
            $status = 'parziale';
        } elseif (DecimalMoney::cmp($dueTotal, '0', 2) > 0 && DecimalMoney::cmp($paid, $dueTotal, 2) >= 0) {
            $status = 'pagata';
        }
        $row = Database::fetch('SELECT invoice_date, installments_json, document_type FROM sdi_received_invoices WHERE id = ?', [$invoiceId]);
        if (strtoupper((string) ($row['document_type'] ?? '')) === 'TD04') {
            $status = 'nota_credito';
        } elseif ($status !== 'pagata') {
            $due = $invoiceDate;
            $installments = json_decode((string) ($row['installments_json'] ?? '[]'), true);
            if (is_array($installments) && isset($installments[0]['due_on'])) {
                $due = (string) $installments[0]['due_on'];
            }
            if ($due !== '' && $due < date('Y-m-d')) {
                $status = $status === 'parziale' ? 'parziale' : 'scaduta';
            }
        }
        Database::execute(
            'UPDATE sdi_received_invoices SET payment_status = ?, updated_at = ? WHERE id = ?',
            [$status, date('Y-m-d H:i:s'), $invoiceId]
        );
    }

    /** @return list<array<string, mixed>> */
    public static function forInvoice(int $invoiceId): array
    {
        if (!Database::tableExists('supplier_invoice_payments')) {
            return [];
        }

        return Database::fetchAll(
            'SELECT * FROM supplier_invoice_payments WHERE invoice_id = ? ORDER BY id ASC',
            [$invoiceId]
        );
    }

    /**
     * @param list<int> $userIds
     * @return list<array<string, mixed>>
     */
    public static function ledger(int $householdId): array
    {
        if (!Database::tableExists('sdi_received_invoices')) {
            return [];
        }
        $rows = Database::fetchAll(
            "SELECT * FROM sdi_received_invoices WHERE household_id = ? AND COALESCE(duplicate_of_id, 0) = 0 AND COALESCE(document_type, 'TD01') <> 'TD04' ORDER BY invoice_date DESC, id DESC",
            [$householdId]
        );
        $today = date('Y-m-d');
        foreach ($rows as &$row) {
            $paid = self::paidAmount((int) $row['id']);
            $due = DecimalMoney::round2((string) ($row['total_amount'] ?? '0'));
            $row['amount_due'] = $due;
            $row['amount_paid'] = $paid;
            $row['amount_remaining'] = DecimalMoney::sub($due, $paid, 2);
            $status = (string) ($row['payment_status'] ?? 'da_pagare');
            $dueOn = (string) ($row['invoice_date'] ?? '');
            $installments = json_decode((string) ($row['installments_json'] ?? '[]'), true);
            if (is_array($installments) && isset($installments[0]['due_on'])) {
                $dueOn = (string) $installments[0]['due_on'];
            }
            $row['due_on'] = $dueOn;
            if ($status !== 'pagata' && $dueOn !== '' && $dueOn < $today) {
                $status = $status === 'parziale' ? 'parziale' : 'scaduta';
            }
            $row['payment_status'] = $status;
        }
        unset($row);

        return $rows;
    }

    /**
     * @param array<string, mixed> $invoice
     * @return list<array{due_on:string,amount:string}>
     */
    private static function installments(array $invoice): array
    {
        $raw = json_decode((string) ($invoice['installments_json'] ?? '[]'), true);
        $out = [];
        if (is_array($raw)) {
            foreach ($raw as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $due = (string) ($row['due_on'] ?? '');
                $amount = DecimalMoney::round2((string) ($row['amount'] ?? '0'));
                if ($due === '' || DecimalMoney::isZero($amount)) {
                    continue;
                }
                $out[] = ['due_on' => $due, 'amount' => $amount];
            }
        }
        if ($out === []) {
            $out[] = [
                'due_on' => (string) ($invoice['invoice_date'] ?? date('Y-m-d')),
                'amount' => DecimalMoney::round2((string) ($invoice['total_amount'] ?? '0')),
            ];
        }

        return $out;
    }
}
