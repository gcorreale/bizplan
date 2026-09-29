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

    public function testFutureMovementsStayOutOfTodaysBalanceAndFeedTheForecast(): void
    {
        $ada = $this->user('Ada', 'ada@example.test');
        $today = '2026-09-15';
        $account = Account::create([
            'user_id' => $ada,
            'name' => 'Corrente',
            'type' => 'checking',
            'opening_balance' => 500,
        ]);
        $move = static function (string $type, float $amount, string $date) use ($ada, $account): void {
            Transaction::create([
                'user_id' => $ada,
                'account_id' => $account,
                'type' => $type,
                'amount' => $amount,
                'occurred_on' => $date,
            ]);
        };
        $move('expense', 100, '2026-06-10');
        $move('expense', 100, '2026-07-10');
        $move('expense', 100, '2026-08-10');
        $move('expense', 50, '2026-09-01');
        $move('expense', 10, $today);
        $move('expense', 20, '2026-09-20');
        $move('expense', 100, '2026-10-05');
        $move('income', 40, '2026-10-06');

        $this->assertEquals(140.0, Account::balance($account, $ada, $today));

        $forecast = Transaction::forecast([$ada], $today);
        $this->assertEquals(100.0, $forecast['average']);
        $this->assertEquals(120.0, $forecast['planned_expense']);
        $this->assertEquals(40.0, $forecast['planned_income']);
        $this->assertEqualsWithDelta(30.0, $forecast['months'][0]['estimate'], 0.001);
        $this->assertEquals(0.0, $forecast['months'][1]['estimate']);
        $this->assertEquals(100.0, $forecast['months'][2]['estimate']);
        $this->assertEqualsWithDelta(430.0, $forecast['extra'], 0.001);
        $this->assertCount(3, $forecast['upcoming']);
        $this->assertSame('2026-09-20', $forecast['upcoming'][0]['occurred_on']);

        $plannedOnly = Transaction::filtered([$ada], ['when' => 'previsti', 'today' => $today]);
        $this->assertCount(3, $plannedOnly);
        $done = Transaction::filtered([$ada], ['when' => 'avvenuti', 'today' => $today]);
        $this->assertCount(5, $done);
    }

    public function testHiddenMovementIsVisibleOnlyToItsOwner(): void
    {
        $ada = $this->user('Ada', 'ada@example.test');
        $bea = $this->user('Bea', 'bea@example.test');
        Household::ensure($ada);
        $invite = Household::invite($ada, 'bea@example.test');
        Household::acceptToken($bea, $invite['token']);
        $account = Account::create([
            'user_id' => $bea,
            'name' => 'Contanti',
            'type' => 'cash',
            'opening_balance' => 0,
        ]);
        Transaction::create([
            'user_id' => $bea,
            'account_id' => $account,
            'type' => 'expense',
            'amount' => 40,
            'occurred_on' => '2026-09-02',
            'description' => 'Privata',
            'hide_from_family' => 1,
        ]);
        Transaction::create([
            'user_id' => $bea,
            'account_id' => $account,
            'type' => 'expense',
            'amount' => 10,
            'occurred_on' => '2026-09-03',
            'description' => 'Condivisa',
        ]);
        $ids = Household::memberIds($ada);

        $this->assertCount(1, Transaction::filtered($ids, [], 300, $ada));
        $this->assertCount(2, Transaction::filtered($ids, [], 300, $bea));
        $this->assertSame(10.0, Transaction::sumForUsers($ids, 'expense', '2026-09-01', '2026-09-30', $ada));
        $this->assertSame(50.0, Transaction::sumForUsers($ids, 'expense', '2026-09-01', '2026-09-30', $bea));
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
