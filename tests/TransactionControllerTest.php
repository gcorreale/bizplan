<?php

declare(strict_types=1);

namespace Tests;

use App\Controllers\App\TransactionController;
use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpFlowException;
use App\Core\Request;
use App\Core\Session;
use App\Models\Account;
use App\Models\Household;
use App\Models\Transaction;
use App\Models\User;

final class TransactionControllerTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (session_status() !== PHP_SESSION_ACTIVE) {
            Session::start();
        }
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        parent::tearDown();
    }

    public function testDuplicateOpensPrefilledFormAndStoreLeavesOriginalUntouched(): void
    {
        $uid = $this->user('Ada', 'ada-tx-dup@example.test');
        Household::ensure($uid);
        $accountId = Account::create([
            'user_id' => $uid,
            'name' => 'Bancoposta',
            'type' => 'bank',
            'opening_balance' => 0,
        ]);
        $sourceId = Transaction::create([
            'user_id' => $uid,
            'account_id' => $accountId,
            'category_id' => null,
            'member_id' => null,
            'type' => 'expense',
            'amount' => 999.99,
            'description' => 'Uscita originale',
            'payment_method' => 'cash',
            'occurred_on' => '2026-12-24',
            'transfer_to_user_id' => null,
            'transfer_to_account_id' => null,
            'hide_from_family' => 1,
            'to_cash' => 0,
        ]);
        $this->login($uid);

        $return = '/app/movimenti?type=expense&q=Uscita';
        $flow = $this->invoke('duplicate', $this->request(
            'GET',
            '/app/movimenti/' . $sourceId . '/duplica',
            ['to' => $return],
            [],
            $sourceId
        ));
        $this->assertSame('html', $flow->kind);
        $this->assertStringContainsString('Duplica movimento', $flow->body);
        $this->assertStringContainsString('action="/app/movimenti"', $flow->body);
        $this->assertStringContainsString('name="duplicate_of" value="' . $sourceId . '"', $flow->body);
        $this->assertStringContainsString('value="Uscita originale"', $flow->body);
        $this->assertStringContainsString('name="to" value="' . htmlspecialchars($return, ENT_QUOTES) . '"', $flow->body);

        $flow = $this->invoke('store', $this->request('POST', '/app/movimenti', [], [
            'type' => 'income',
            'amount' => '50',
            'account_id' => (string) $accountId,
            'occurred_on' => '2026-12-25',
            'description' => 'Copia modificata',
            'payment_method' => '',
            'duplicate_of' => (string) $sourceId,
            'to' => $return,
        ]));
        $this->assertSame('redirect', $flow->kind);
        $this->assertSame($return, $flow->target);

        $original = Transaction::find($sourceId);
        $this->assertNotNull($original);
        $this->assertSame('expense', $original['type']);
        $this->assertSame('Uscita originale', $original['description']);
        $this->assertSame(999.99, (float) $original['amount']);

        $copy = Database::fetch('SELECT * FROM transactions WHERE id <> ? AND user_id = ?', [$sourceId, $uid]);
        $this->assertNotNull($copy);
        $this->assertSame('income', $copy['type']);
        $this->assertSame('Copia modificata', $copy['description']);
        $this->assertSame(50.0, (float) $copy['amount']);
        $this->assertSame('2026-12-25', $copy['occurred_on']);
    }

    public function testBulkDeleteKeepsFiltersAndSkipsForeignRows(): void
    {
        $uid = $this->user('Ada', 'ada-tx-bulk@example.test');
        $other = $this->user('Bruno', 'bruno-tx-bulk@example.test');
        Household::ensure($uid);
        Household::ensure($other);
        $accountId = Account::create([
            'user_id' => $uid,
            'name' => 'Cassa',
            'type' => 'cash',
            'opening_balance' => 0,
        ]);
        $keep = $this->expense($uid, $accountId, 'Da tenere', 10);
        $dropA = $this->expense($uid, $accountId, 'Da togliere A', 20);
        $dropB = $this->expense($uid, $accountId, 'Da togliere B', 30);
        $foreignAccount = Account::create([
            'user_id' => $other,
            'name' => 'Altro',
            'type' => 'cash',
            'opening_balance' => 0,
        ]);
        $foreign = $this->expense($other, $foreignAccount, 'Altrui', 40);
        $this->login($uid);

        $return = '/app/movimenti?type=expense&user_id=' . $uid;
        $flow = $this->invoke('bulk', $this->request('POST', '/app/movimenti/massive', [], [
            'azione' => 'elimina',
            'ids' => [(string) $dropA, (string) $dropB, (string) $foreign],
            'to' => $return,
        ]));
        $this->assertSame('redirect', $flow->kind);
        $this->assertSame($return, $flow->target);
        $this->assertNotNull(Transaction::find($keep));
        $this->assertNull(Transaction::find($dropA));
        $this->assertNull(Transaction::find($dropB));
        $this->assertNotNull(Transaction::find($foreign));
        $this->assertStringContainsString('2 movimenti spostati nel cestino.', (string) ($_SESSION['_flash']['success'] ?? ''));
        $this->assertStringContainsString('1 saltata (senza permesso).', (string) ($_SESSION['_flash']['success'] ?? ''));
    }

    public function testEditAndDestroyReturnToFilteredList(): void
    {
        $uid = $this->user('Ada', 'ada-tx-back@example.test');
        Household::ensure($uid);
        $accountId = Account::create([
            'user_id' => $uid,
            'name' => 'Cassa',
            'type' => 'cash',
            'opening_balance' => 0,
        ]);
        $id = $this->expense($uid, $accountId, 'Filtro', 15);
        $this->login($uid);
        $return = '/app/movimenti?type=expense&q=Filtro';

        $flow = $this->invoke('edit', $this->request('GET', '/app/movimenti/' . $id, ['to' => $return], [], $id));
        $this->assertSame('html', $flow->kind);
        $this->assertStringContainsString('href="' . htmlspecialchars($return, ENT_QUOTES) . '"', $flow->body);
        $this->assertStringContainsString('name="to" value="' . htmlspecialchars($return, ENT_QUOTES) . '"', $flow->body);

        $flow = $this->invoke('update', $this->request('POST', '/app/movimenti/' . $id, [], [
            'type' => 'expense',
            'amount' => '16',
            'account_id' => (string) $accountId,
            'occurred_on' => '2026-12-24',
            'description' => 'Filtro aggiornato',
            'to' => $return,
        ], $id));
        $this->assertSame('redirect', $flow->kind);
        $this->assertSame($return, $flow->target);

        $flow = $this->invoke('destroy', $this->request('POST', '/app/movimenti/' . $id . '/elimina', [], [
            'to' => $return,
        ], $id));
        $this->assertSame('redirect', $flow->kind);
        $this->assertSame($return, $flow->target);
        $this->assertNull(Transaction::find($id));
    }

    public function testUnsafeReturnPathFallsBackToList(): void
    {
        $uid = $this->user('Ada', 'ada-tx-safe@example.test');
        Household::ensure($uid);
        $this->login($uid);
        $controller = new TransactionController();
        $method = new \ReflectionMethod($controller, 'backTo');
        $method->setAccessible(true);
        $bad = $this->request('POST', '/app/movimenti/massive', [], ['to' => 'https://evil.example/phish']);
        $this->assertSame('/app/movimenti', $method->invoke($controller, $bad));
        $ok = $this->request('POST', '/app/movimenti/massive', [], ['to' => '/app/movimenti?type=expense']);
        $this->assertSame('/app/movimenti?type=expense', $method->invoke($controller, $ok));
    }

    /** @param array<string, mixed> $query @param array<string, mixed> $body */
    private function request(string $method, string $path, array $query, array $body, ?int $id = null): Request
    {
        $request = new Request($method, $path, $query, $body, []);
        if ($id !== null) {
            $request->setParams(['id' => (string) $id]);
        }

        return $request;
    }

    private function invoke(string $method, Request $request): HttpFlowException
    {
        try {
            (new TransactionController())->{$method}($request);
            $this->fail($method . ' doveva terminare con html/redirect/abort');
        } catch (HttpFlowException $e) {
            return $e;
        }
    }

    private function login(int $userId): void
    {
        $user = User::find($userId);
        $this->assertNotNull($user);
        Auth::loginUser($user);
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

    private function expense(int $userId, int $accountId, string $description, float $amount): int
    {
        return Transaction::create([
            'user_id' => $userId,
            'account_id' => $accountId,
            'type' => 'expense',
            'amount' => $amount,
            'description' => $description,
            'occurred_on' => '2026-12-24',
            'hide_from_family' => 0,
        ]);
    }
}
