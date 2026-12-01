<?php

declare(strict_types=1);

namespace Tests;

use App\Core\App;
use App\Core\Database;
use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;

final class TransactionAttachmentTest extends DatabaseTestCase
{
    public function testAttachmentsPersistAndDeleteWithTransaction(): void
    {
        $userId = User::create([
            'name' => 'Giuseppe',
            'email' => 'giuseppe-tx-attach@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        $accountId = Account::create([
            'user_id' => $userId,
            'name' => 'Cassa',
            'type' => 'cash',
            'opening_balance' => 0,
        ]);
        $txId = Transaction::create([
            'user_id' => $userId,
            'account_id' => $accountId,
            'category_id' => null,
            'member_id' => null,
            'type' => 'expense',
            'amount' => 12.5,
            'description' => 'Scontrino',
            'payment_method' => '',
            'occurred_on' => '2026-12-01',
            'transfer_to_user_id' => null,
            'transfer_to_account_id' => null,
            'hide_from_family' => 0,
            'to_cash' => 0,
        ]);

        $dir = App::path('public/uploads/transactions');
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $relative = '/uploads/transactions/demo-scontrino.txt';
        $full = App::path('public' . $relative);
        file_put_contents($full, "scontrino\n");

        $attachmentId = Transaction::addAttachment($txId, $userId, [
            'path' => $relative,
            'mime' => 'text/plain',
            'size' => filesize($full) ?: 0,
            'original' => 'scontrino.txt',
        ]);

        $rows = Transaction::attachments($txId);
        $this->assertCount(1, $rows);
        $this->assertSame('scontrino.txt', $rows[0]['original_name']);
        $this->assertSame($attachmentId, (int) $rows[0]['id']);

        Transaction::deleteAttachmentsForTransaction($txId);
        $this->assertSame([], Transaction::attachments($txId));
        $this->assertFileDoesNotExist($full);

        $exists = Database::fetch(
            'SELECT id FROM transaction_attachments WHERE id = ?',
            [$attachmentId]
        );
        $this->assertNull($exists);
    }
}
