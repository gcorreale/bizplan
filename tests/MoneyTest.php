<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Account;
use App\Models\Category;
use App\Models\Household;
use App\Models\Transaction;
use App\Models\User;
use RuntimeException;

final class MoneyTest extends DatabaseTestCase
{
    public function testRecordsStayInsideTheHousehold(): void
    {
        $ada = $this->user('Ada', 'ada@example.test');
        $bea = $this->user('Bea', 'bea@example.test');
        Household::ensure($ada);
        Household::ensure($bea);
        $account = Account::create([
            'user_id' => $bea,
            'name' => 'Contanti',
            'type' => 'cash',
            'opening_balance' => 0,
        ]);
        $movement = Transaction::create([
            'user_id' => $bea,
            'account_id' => $account,
            'type' => 'expense',
            'amount' => 12.5,
            'occurred_on' => '2026-09-01',
            'description' => 'Pane',
        ]);

        $this->assertSame([], Transaction::filtered(Household::memberIds($ada), []));
        $this->assertNull(Transaction::owned($movement, $ada));
        $this->assertNotNull(Transaction::owned($movement, $bea));

        $invite = Household::invite($ada, 'bea@example.test');
        Household::acceptToken($bea, $invite['token']);

        $rows = Transaction::filtered(Household::memberIds($ada), []);
        $this->assertCount(1, $rows);
        $this->assertSame('Pane', $rows[0]['description']);
    }

    public function testAccountWithMovementsCannotBeDeleted(): void
    {
        $ada = $this->user('Ada', 'ada@example.test');
        $account = Account::create([
            'user_id' => $ada,
            'name' => 'Corrente',
            'type' => 'checking',
            'opening_balance' => 10,
        ]);
        Transaction::create([
            'user_id' => $ada,
            'account_id' => $account,
            'type' => 'income',
            'amount' => 5,
            'occurred_on' => '2026-09-02',
        ]);

        $this->expectException(RuntimeException::class);
        Account::deleteOwned($account, $ada);
    }

    public function testBudgetCountsMatchingFamilyCategories(): void
    {
        $ada = $this->user('Ada', 'ada@example.test');
        $bea = $this->user('Bea', 'bea@example.test');
        Household::ensure($ada);
        $invite = Household::invite($ada, 'bea@example.test');
        Household::acceptToken($bea, $invite['token']);
        $adaAccount = Account::create(['user_id' => $ada, 'name' => 'A', 'type' => 'cash', 'opening_balance' => 0]);
        $beaAccount = Account::create(['user_id' => $bea, 'name' => 'B', 'type' => 'cash', 'opening_balance' => 0]);
        $adaCat = Category::create(['user_id' => $ada, 'name' => 'Spesa', 'type' => 'expense', 'color' => '#D4784A']);
        $beaCat = Category::create(['user_id' => $bea, 'name' => 'Spesa', 'type' => 'expense', 'color' => '#D4784A']);
        Transaction::create([
            'user_id' => $ada, 'account_id' => $adaAccount, 'category_id' => $adaCat,
            'type' => 'expense', 'amount' => 10, 'occurred_on' => '2026-09-03',
        ]);
        Transaction::create([
            'user_id' => $bea, 'account_id' => $beaAccount, 'category_id' => $beaCat,
            'type' => 'expense', 'amount' => 4, 'occurred_on' => '2026-09-04',
        ]);

        $spent = Transaction::spentLikeCategory(Household::memberIds($ada), $adaCat, '2026-09-01', '2026-09-30');

        $this->assertEquals(14.0, $spent);
    }

    private function user(string $name, string $email): int
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
    }
}
