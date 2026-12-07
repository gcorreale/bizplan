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

        // Il referente vede anche i movimenti nascosti dei sottoutenti.
        $this->assertCount(2, Transaction::filtered($ids, [], 300, $ada));
        $this->assertCount(2, Transaction::filtered($ids, [], 300, $bea));
        $this->assertSame(50.0, Transaction::sumForUsers($ids, 'expense', '2026-09-01', '2026-09-30', $ada));
        $this->assertSame(50.0, Transaction::sumForUsers($ids, 'expense', '2026-09-01', '2026-09-30', $bea));
    }

    public function testSimilarFamilyCategoryIsReportedAndOwnNameIsIgnored(): void
    {
        $ada = $this->user('Ada', 'ada-similar@example.test');
        $bea = $this->user('Bea', 'bea-similar@example.test');
        Household::ensure($ada);
        $invite = Household::invite($ada, 'bea-similar@example.test');
        Household::acceptToken($bea, $invite['token']);
        Category::create(['user_id' => $bea, 'name' => 'Spese auto', 'type' => 'expense', 'color' => '#D4784A']);
        Category::create(['user_id' => $bea, 'name' => 'Carburanti', 'type' => 'expense', 'color' => '#1F5C45']);
        Category::create(['user_id' => $ada, 'name' => 'Viaggi', 'type' => 'expense', 'color' => '#888888']);

        $spese = Category::similarInFamily($ada, 'Spese');
        $this->assertCount(1, $spese);
        $this->assertSame('Bea', $spese[0]['owner_name']);
        $this->assertSame('Spese auto', $spese[0]['name']);

        $fuel = Category::similarInFamily($ada, 'Carburante');
        $this->assertSame('Carburanti', $fuel[0]['name']);
        $this->assertSame([], Category::similarInFamily($ada, 'Ristorante'));
        $this->assertSame([], Category::similarInFamily($ada, 'Viaggi'));
        $this->assertSame(Category::fold('Spese auto'), Category::fold('  spese   AUTO '));
    }

    public function testCategoryMenusAreAlphabetical(): void
    {
        $ada = $this->user('Ada', 'ada-sort@example.test');
        foreach (['Zucca', 'Abbigliamento', 'bar'] as $name) {
            Category::create(['user_id' => $ada, 'name' => $name, 'type' => 'expense', 'color' => '#D4784A']);
        }
        $names = array_map(static fn (array $row): string => (string) $row['name'], Category::forUser($ada));

        $this->assertSame(['Abbigliamento', 'bar', 'Zucca'], $names);
    }

    public function testFamilyOverviewListsEveryCategoryIncludingPersonalOnes(): void
    {
        $ada = $this->user('Ada', 'ada-cats@example.test');
        $bea = $this->user('Bea', 'bea-cats@example.test');
        Household::ensure($ada);
        $invite = Household::invite($ada, 'bea-cats@example.test');
        Household::acceptToken($bea, $invite['token']);
        $adaAccount = Account::create(['user_id' => $ada, 'name' => 'A', 'type' => 'cash', 'opening_balance' => 0]);
        $beaAccount = Account::create(['user_id' => $bea, 'name' => 'B', 'type' => 'cash', 'opening_balance' => 0]);
        $spend = static function (int $userId, int $accountId, string $name, float $amount, int $hidden = 0): void {
            $category = Category::create(['user_id' => $userId, 'name' => $name, 'type' => 'expense', 'color' => '#D4784A']);
            Transaction::create([
                'user_id' => $userId,
                'account_id' => $accountId,
                'category_id' => $category,
                'type' => 'expense',
                'amount' => $amount,
                'occurred_on' => '2026-09-10',
                'hide_from_family' => $hidden,
            ]);
        };
        $spend($ada, $adaAccount, 'Bar', 10);
        $spend($bea, $beaAccount, 'Bar', 4);
        $spend($ada, $adaAccount, 'Vestiti', 7);
        $spend($bea, $beaAccount, 'Debiti', 9, 1);
        foreach (['Altro', 'Bollette', 'Casa', 'Detersivi', 'Farmacia', 'Scuola', 'Svago', 'Trasporti'] as $name) {
            $spend($ada, $adaAccount, $name, 1);
        }
        $ids = Household::memberIds($ada);

        $visibleToAda = [];
        foreach (Transaction::byCategory($ids, 'expense', '2026-09-01', '2026-09-30', $ada) as $row) {
            $visibleToAda[(string) $row['name']] = (float) $row['total'];
        }
        // Il referente vede anche le categorie nascoste dei sottoutenti.
        $this->assertArrayHasKey('Debiti', $visibleToAda);
        $this->assertSame(9.0, $visibleToAda['Debiti']);
        $this->assertCount(11, $visibleToAda);

        $family = [];
        foreach (Transaction::byCategory($ids, 'expense', '2026-09-01', '2026-09-30', 0) as $row) {
            $family[(string) $row['name']] = (float) $row['total'];
        }
        $this->assertSame(14.0, $family['Bar']);
        $this->assertSame(7.0, $family['Vestiti']);
        $this->assertSame(9.0, $family['Debiti']);
        $this->assertCount(11, $family);
        $this->assertEquals(38.0, Transaction::sumForUsers($ids, 'expense', '2026-09-01', '2026-09-30', $ada));
    }

    public function testCategoryFilterMatchesTheSameNameAcrossTheFamily(): void
    {
        $ada = $this->user('Ada', 'ada-filter@example.test');
        $bea = $this->user('Bea', 'bea-filter@example.test');
        Household::ensure($ada);
        $invite = Household::invite($ada, 'bea-filter@example.test');
        Household::acceptToken($bea, $invite['token']);
        $adaAccount = Account::create(['user_id' => $ada, 'name' => 'A', 'type' => 'cash', 'opening_balance' => 0]);
        $beaAccount = Account::create(['user_id' => $bea, 'name' => 'B', 'type' => 'cash', 'opening_balance' => 0]);
        $adaBar = Category::create(['user_id' => $ada, 'name' => 'Bar', 'type' => 'expense', 'color' => '#D4784A']);
        $beaBar = Category::create(['user_id' => $bea, 'name' => 'bar', 'type' => 'expense', 'color' => '#1F5C45']);
        $casa = Category::create(['user_id' => $ada, 'name' => 'Casa', 'type' => 'expense', 'color' => '#888888']);
        $spend = static function (int $userId, int $accountId, ?int $categoryId, float $amount, string $type = 'expense'): void {
            Transaction::create([
                'user_id' => $userId,
                'account_id' => $accountId,
                'category_id' => $categoryId,
                'type' => $type,
                'amount' => $amount,
                'occurred_on' => '2026-10-12',
            ]);
        };
        $spend($ada, $adaAccount, $adaBar, 10);
        $spend($bea, $beaAccount, $beaBar, 4);
        $spend($ada, $adaAccount, $casa, 7);
        $spend($ada, $adaAccount, null, 3);
        $spend($ada, $adaAccount, null, 2, 'transfer');
        $ids = Household::memberIds($ada);

        $names = Category::namesForUsers($ids);
        $this->assertSame(['Bar', 'Casa', 'Senza categoria'], array_values(array_filter(
            $names,
            static fn (string $name): bool => in_array(mb_strtolower($name), ['bar', 'casa', 'senza categoria'], true)
        )));
        $this->assertSame('Bar', Category::pickName($names, 'BAR'));
        $this->assertSame('', Category::pickName($names, 'Inesistente'));

        $rows = Transaction::filtered($ids, ['category' => 'Bar'], 20, $ada);
        $this->assertCount(2, $rows);
        $this->assertEquals(14.0, array_sum(array_map(static fn (array $row): float => (float) $row['amount'], $rows)));
        $this->assertEquals(14.0, Transaction::sumForUsers($ids, 'expense', '2026-10-01', '2026-10-31', $ada, 'Bar'));
        $this->assertEquals(3.0, Transaction::sumForUsers($ids, 'expense', '2026-10-01', '2026-10-31', $ada, 'Senza categoria'));
        $plain = Transaction::filtered($ids, ['category' => 'Senza categoria'], 20, $ada);
        $this->assertCount(1, $plain);
        $this->assertSame('expense', $plain[0]['type']);
    }

    public function testSavingsReduceTheBalanceAndStayOutOfExpenses(): void
    {
        $ada = $this->user('Ada', 'ada-piggy@example.test');
        $account = Account::create([
            'user_id' => $ada,
            'name' => 'Corrente',
            'type' => 'checking',
            'opening_balance' => 200,
        ]);
        $move = static function (string $type, float $amount, string $date) use ($ada, $account): void {
            Transaction::create([
                'user_id' => $ada,
                'account_id' => $account,
                'type' => $type,
                'amount' => $amount,
                'occurred_on' => $date,
                'description' => $type,
            ]);
        };
        $move('income', 10, '2026-10-01');
        $move('expense', 30, '2026-10-02');
        $move('savings', 25, '2026-10-03');
        $move('savings', 40, '2026-10-20');

        $this->assertEquals(155.0, Account::balance($account, $ada, '2026-10-16'));
        $this->assertEquals(30.0, Transaction::sumForUsers([$ada], 'expense', '2026-10-01', '2026-10-31', $ada));
        $rows = Transaction::filtered([$ada], ['type' => 'savings'], 20, $ada);
        $this->assertCount(2, $rows);
        $this->assertSame('savings', $rows[0]['type']);
    }

    public function testWithdrawalMovesPiggyMoneyToAnAccountOrToCash(): void
    {
        $ada = $this->user('Ada', 'ada-withdraw@example.test');
        $checking = Account::create([
            'user_id' => $ada,
            'name' => 'Corrente',
            'type' => 'checking',
            'opening_balance' => 200,
        ]);
        $wallet = Account::create([
            'user_id' => $ada,
            'name' => 'Portafoglio',
            'type' => 'cash',
            'opening_balance' => 10,
        ]);
        $savings = Transaction::create([
            'user_id' => $ada,
            'account_id' => $checking,
            'type' => 'savings',
            'amount' => 80,
            'occurred_on' => '2026-10-01',
            'description' => 'Accantonamento',
        ]);
        Transaction::create([
            'user_id' => $ada,
            'account_id' => $checking,
            'type' => 'withdrawal',
            'to_cash' => 0,
            'amount' => 30,
            'occurred_on' => '2026-10-02',
            'description' => 'Rientro sul conto',
        ]);
        Transaction::create([
            'user_id' => $ada,
            'account_id' => 0,
            'type' => 'withdrawal',
            'to_cash' => 1,
            'amount' => 20,
            'occurred_on' => '2026-10-02',
            'description' => 'In tasca',
        ]);
        Transaction::create([
            'user_id' => $ada,
            'account_id' => $checking,
            'type' => 'withdrawal',
            'to_cash' => 0,
            'amount' => 10,
            'occurred_on' => '2026-10-20',
            'description' => 'Prelievo futuro',
        ]);

        $this->assertEquals(150.0, Account::balance($checking, $ada, '2026-10-02'));
        $this->assertEquals(160.0, Account::balance($checking, $ada, '2026-10-20'));
        $this->assertEquals(10.0, Account::balance($wallet, $ada, '2026-10-20'));
        $this->assertEquals(0.0, Transaction::sumForUsers([$ada], 'expense', '2026-10-01', '2026-10-31', $ada));
        $this->assertEquals(0.0, Transaction::sumForUsers([$ada], 'income', '2026-10-01', '2026-10-31', $ada));

        $rows = Transaction::filtered([$ada], ['type' => 'piggy'], 20, $ada);
        $this->assertCount(4, $rows);
        $cash = Transaction::filtered([$ada], ['type' => 'withdrawal'], 20, $ada);
        $this->assertCount(3, $cash);
        $pocket = null;
        foreach ($cash as $row) {
            if ((string) $row['description'] === 'In tasca') {
                $pocket = $row;
            }
        }
        $this->assertNotNull($pocket);
        $this->assertSame('Contanti', movement_place($pocket));
        $this->assertSame(1, (int) $pocket['to_cash']);

        $this->assertTrue(Transaction::piggyCovered([$ada], $ada, 0, [
            'type' => 'withdrawal',
            'amount' => 20,
            'occurred_on' => '2026-10-02',
        ]));
        $this->assertFalse(Transaction::piggyCovered([$ada], $ada, 0, [
            'type' => 'withdrawal',
            'amount' => 21,
            'occurred_on' => '2026-10-02',
        ]));
        $this->assertFalse(Transaction::piggyCovered([$ada], $ada, $savings, [
            'type' => 'savings',
            'amount' => 40,
            'occurred_on' => '2026-10-01',
        ]));
        $this->assertTrue(Transaction::piggyCovered([$ada], $ada, $savings, [
            'type' => 'savings',
            'amount' => 60,
            'occurred_on' => '2026-10-01',
        ]));
    }

    public function testOpeningAndCurrentBalanceStayIndependent(): void
    {
        $ada = $this->user('Ada', 'ada@example.test');
        $account = Account::create([
            'user_id' => $ada,
            'name' => 'Posta',
            'type' => 'checking',
            'opening_balance' => 0,
        ]);
        Transaction::create([
            'user_id' => $ada,
            'account_id' => $account,
            'type' => 'income',
            'amount' => 197.04,
            'occurred_on' => '2026-10-01',
        ]);
        $today = '2026-10-21';

        $this->assertEquals(197.04, Account::balance($account, $ada, $today));

        Account::syncBalances($account, $ada, 50, 197.04, $today);
        $saved = Account::findOwned($account, $ada);
        $this->assertEquals(50.0, (float) $saved['opening_balance']);
        $this->assertEquals(197.04, Account::balance($account, $ada, $today));

        Account::syncBalances($account, $ada, 80, 180, $today);
        $saved = Account::findOwned($account, $ada);
        $this->assertEquals(80.0, (float) $saved['opening_balance']);
        $this->assertEquals(180.0, Account::balance($account, $ada, $today));
        $this->assertEquals(-97.04, (float) $saved['balance_adjustment']);

        Transaction::create([
            'user_id' => $ada,
            'account_id' => $account,
            'type' => 'expense',
            'amount' => 10,
            'occurred_on' => '2026-10-20',
        ]);
        Transaction::create([
            'user_id' => $ada,
            'account_id' => $account,
            'type' => 'expense',
            'amount' => 5,
            'occurred_on' => '2026-10-25',
        ]);

        $this->assertEquals(170.0, Account::balance($account, $ada, $today));
        $this->assertEquals(165.0, Account::balance($account, $ada, '2026-10-25'));
        $this->assertEquals(170.0, Account::availableTotal($ada, $today));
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
