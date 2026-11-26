<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Models\Deadline;
use App\Models\Household;
use App\Models\User;

final class DeadlineTest extends DatabaseTestCase
{
    public function testMigrationCreatesDeadlinesAndPaymentMethod(): void
    {
        $tables = array_column(Database::fetchAll("SELECT name FROM sqlite_master WHERE type = 'table'"), 'name');
        $this->assertContains('deadlines', $tables);
        $txCols = array_column(Database::fetchAll('PRAGMA table_info(transactions)'), 'name');
        $this->assertContains('payment_method', $txCols);
        $deadlineCols = array_column(Database::fetchAll('PRAGMA table_info(deadlines)'), 'name');
        $this->assertContains('alert_muted', $deadlineCols);
        $this->assertContains('is_active', $deadlineCols);
    }

    public function testListedAndCalendarHideInactiveAndPrivateOfOthers(): void
    {
        [$ada, $bea] = $this->family();
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Bolletta Ada privata',
            'due_on' => '2026-11-10',
            'is_active' => 1,
            'shared_with_family' => 0,
        ]);
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Mutuo condiviso',
            'due_on' => '2026-11-12',
            'is_active' => 1,
            'shared_with_family' => 1,
        ]);
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Vecchia',
            'due_on' => '2026-11-05',
            'is_active' => 0,
            'shared_with_family' => 1,
        ]);
        Deadline::create([
            'user_id' => $bea,
            'title' => 'Assicurazione Bea',
            'due_on' => '2026-11-15',
            'is_active' => 1,
            'shared_with_family' => 0,
        ]);

        $ids = Household::memberIds($ada);
        $this->assertEqualsCanonicalizing(
            ['Bolletta Ada privata', 'Mutuo condiviso', 'Vecchia'],
            array_column(Deadline::listed($ids, $ada), 'title')
        );
        $this->assertEqualsCanonicalizing(
            ['Mutuo condiviso', 'Assicurazione Bea'],
            array_column(Deadline::listed($ids, $bea, false), 'title')
        );
        $this->assertEqualsCanonicalizing(
            ['Mutuo condiviso', 'Assicurazione Bea'],
            array_column(Deadline::inRange($ids, '2026-11-01', '2026-11-30', $bea), 'title')
        );
        $this->assertEqualsCanonicalizing(
            ['Bolletta Ada privata', 'Mutuo condiviso'],
            array_column(Deadline::inRange($ids, '2026-11-01', '2026-11-30', $ada), 'title')
        );
    }

    public function testAlertingFindsNearPastAndCanBeMuted(): void
    {
        $uid = $this->user('Giuseppe', 'giuseppe-deadline@example.test');
        Household::ensure($uid);
        $past = Deadline::create([
            'user_id' => $uid,
            'title' => 'Passata',
            'due_on' => '2026-11-20',
            'is_active' => 1,
            'alert_muted' => 0,
            'remind_before_minutes' => 0,
        ]);
        Deadline::create([
            'user_id' => $uid,
            'title' => 'Vicina',
            'due_on' => '2026-11-27',
            'is_active' => 1,
            'alert_muted' => 0,
            'remind_before_minutes' => 1440, // reminder dal 26/11
        ]);
        Deadline::create([
            'user_id' => $uid,
            'title' => 'Lontana',
            'due_on' => '2026-12-20',
            'is_active' => 1,
            'alert_muted' => 0,
            'remind_before_minutes' => 0,
        ]);
        Deadline::create([
            'user_id' => $uid,
            'title' => 'Silenziosa',
            'due_on' => '2026-11-21',
            'is_active' => 1,
            'alert_muted' => 1,
            'remind_before_minutes' => 0,
        ]);
        Deadline::create([
            'user_id' => $uid,
            'title' => 'Troppo presto',
            'due_on' => '2026-11-30',
            'is_active' => 1,
            'alert_muted' => 0,
            'remind_before_minutes' => 0,
        ]);

        // Il filtro SQL usa $today; il reminder usa l'orologio reale (26/11/2026).
        $titles = array_column(Deadline::alerting([$uid], $uid, '2026-11-26'), 'title');
        $this->assertEqualsCanonicalizing(['Passata', 'Vicina'], $titles);

        Deadline::updateById($past, ['alert_muted' => 1]);
        $after = array_column(Deadline::alerting([$uid], $uid, '2026-11-26'), 'title');
        $this->assertSame(['Vicina'], $after);
    }

    public function testRemindBeforeOptionsAndForms(): void
    {
        $this->assertSame('1h prima', remind_before_label(60));
        $this->assertSame(1440, remind_before_normalize('1440'));
        $this->assertSame(0, remind_before_normalize(999));

        $deadline = null;
        $old = [];
        $errors = [];
        ob_start();
        require dirname(__DIR__) . '/views/app/deadline-form.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Ricorda', $html);
        $this->assertStringContainsString('remind-pills', $html);
        $this->assertStringContainsString('0 min', $html);
        $this->assertStringContainsString('24 h', $html);
        $this->assertStringContainsString('name="remind_before_minutes"', $html);

        $layout = (string) file_get_contents(dirname(__DIR__) . '/views/layouts/app.php');
        $this->assertStringContainsString("'Dashboard'", $layout);
        $this->assertStringNotContainsString("'Panoramica'", $layout);
    }

    public function testPaymentMethodsHelper(): void
    {
        $methods = payment_methods();
        $this->assertSame('Contanti', $methods['cash']);
        $this->assertSame('Bancomat', $methods['debit']);
        $this->assertSame('Carta di credito', $methods['credit']);
        $this->assertSame('Bonifico', $methods['transfer']);
        $this->assertSame('Giroconto', $methods['giro']);
        $this->assertSame('Altro', $methods['other']);
        $this->assertSame('Bancomat', payment_method_label('debit'));
        $this->assertSame('', payment_method_label('unknown'));
    }

    public function testTransactionFormShowsPaymentMethodSelect(): void
    {
        $transaction = null;
        $old = [];
        $errors = [];
        $accounts = [['id' => 1, 'name' => 'Poste']];
        $categories = [['id' => 2, 'name' => 'Casa']];
        $peers = [];
        $peerAccounts = [];
        $piggyEnabled = false;
        $presetType = '';
        ob_start();
        require dirname(__DIR__) . '/views/app/transaction-form.php';
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('Modalità di pagamento', $html);
        $this->assertStringContainsString('Contanti', $html);
        $this->assertStringContainsString('Bancomat', $html);
        $this->assertStringContainsString('Carta di credito', $html);
        $this->assertStringContainsString('Bonifico', $html);
        $this->assertStringContainsString('Giroconto', $html);
        $this->assertStringContainsString('Altro', $html);
        $this->assertStringContainsString('name="payment_method"', $html);
    }

    public function testDeadlinesPageAndSidebarLabel(): void
    {
        $layout = (string) file_get_contents(dirname(__DIR__) . '/views/layouts/app.php');
        $this->assertStringContainsString("'/app/scadenze', 'Scadenze', 'bell'", $layout);

        $items = [[
            'id' => 1,
            'user_id' => 7,
            'title' => 'Rata auto',
            'description' => '',
            'due_on' => '2026-11-20',
            'amount' => 120,
            'color' => '#C45C26',
            'is_active' => 1,
            'alert_muted' => 0,
            'shared_with_family' => 0,
            'owner_name' => 'Giuseppe',
        ]];
        $alerts = $items;
        $today = '2026-11-26';
        $currentUserId = 7;
        $authUser = ['id' => 7];
        ob_start();
        require dirname(__DIR__) . '/views/app/deadlines.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Rata auto', $html);
        $this->assertStringContainsString('Passata', $html);
        $this->assertStringContainsString('is-ringing', $html);
        $this->assertStringContainsString('Disattiva', $html);
    }

    /** @return array{0:int,1:int} */
    private function family(): array
    {
        $ada = $this->user('Ada', 'ada-deadline@example.test');
        $bea = $this->user('Bea', 'bea-deadline@example.test');
        Household::ensure($ada);
        $invite = Household::invite($ada, 'bea-deadline@example.test');
        Household::acceptToken($bea, $invite['token']);

        return [$ada, $bea];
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
