<?php

declare(strict_types=1);

namespace Tests;

use App\Controllers\App\AccountingLedgerController;
use App\Controllers\App\DeadlineController;
use App\Controllers\App\EventController;
use App\Controllers\App\TransactionController;
use App\Controllers\App\WorkReportController;
use App\Core\Auth;
use App\Core\HttpFlowException;
use App\Core\Request;
use App\Core\Session;
use App\Models\Account;
use App\Models\AccountingLedger;
use App\Models\Category;
use App\Models\Deadline;
use App\Models\Event;
use App\Models\Household;
use App\Models\Transaction;
use App\Models\User;
use App\Models\WorkReport;

final class RecordDetailTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (session_status() !== PHP_SESSION_ACTIVE) {
            Session::start();
        }
        $_SESSION = [];
    }

    public function testDetailFragmentsRespectViewPermissions(): void
    {
        [$owner, $member, $stranger] = $this->triangle();
        Household::ensure($owner);

        $eventId = Event::create([
            'user_id' => $owner,
            'interested_user_id' => $owner,
            'title' => 'Sopralluogo tetto',
            'description' => 'Portare il laser',
            'location' => 'Via Roma 1',
            'start_at' => '2026-12-20 09:00:00',
            'end_at' => '2026-12-20 11:00:00',
            'shared_with_family' => 1,
        ]);
        $privateEventId = Event::create([
            'user_id' => $owner,
            'interested_user_id' => $owner,
            'title' => 'Privato',
            'start_at' => '2026-12-21 09:00:00',
            'shared_with_family' => 0,
        ]);
        $deadlineId = Deadline::create([
            'user_id' => $owner,
            'title' => 'Assicurazione',
            'due_on' => '2026-12-28',
            'amount' => 120.5,
            'description' => 'Polizza RCA',
            'is_active' => 1,
            'shared_with_family' => 1,
        ]);
        $ledgerId = AccountingLedger::create([
            'user_id' => $owner,
            'subject' => 'Studio Verdi',
            'invoice_on' => '2026-12-01',
            'description' => 'Parcella dicembre',
            'taxable_amount' => 1000,
            'pension_fund_percent' => 4,
            'pension_fund_amount' => 40,
            'vat_percent' => 22,
            'vat_amount' => 228.8,
            'total_amount' => 1268.8,
            'debit_amount' => 1268.8,
            'credit_amount' => 0,
            'withholding_percent' => 0,
            'withholding_amount' => 0,
            'net_amount' => 1268.8,
            'payment_description' => 'Bonifico',
            'cost_center' => 'Sede',
            'notes' => 'Nota scheda',
            'hide_from_family' => 0,
        ]);
        $hiddenLedgerId = AccountingLedger::create([
            'user_id' => $owner,
            'subject' => 'Nascosta',
            'invoice_on' => '2026-12-02',
            'description' => 'Privata',
            'taxable_amount' => 10,
            'pension_fund_percent' => 0,
            'pension_fund_amount' => 0,
            'vat_percent' => 0,
            'vat_amount' => 0,
            'total_amount' => 10,
            'debit_amount' => 10,
            'credit_amount' => 0,
            'withholding_percent' => 0,
            'withholding_amount' => 0,
            'net_amount' => 10,
            'payment_description' => 'Contanti',
            'cost_center' => 'Sede',
            'notes' => '',
            'hide_from_family' => 1,
        ]);
        $accountId = Account::create([
            'user_id' => $owner,
            'name' => 'Bancoposta',
            'type' => 'bank',
            'opening_balance' => 0,
        ]);
        $categoryId = Category::create([
            'user_id' => $owner,
            'name' => 'Ufficio',
            'type' => 'expense',
        ]);
        $txId = Transaction::create([
            'user_id' => $owner,
            'account_id' => $accountId,
            'category_id' => $categoryId,
            'type' => 'expense',
            'amount' => 45.5,
            'description' => 'Cancelleria',
            'payment_method' => 'cash',
            'occurred_on' => '2026-12-22',
            'hide_from_family' => 0,
            'to_cash' => 0,
        ]);
        Transaction::addAttachment($txId, $owner, [
            'path' => '/uploads/transactions/scontrino.txt',
            'mime' => 'text/plain',
            'size' => 12,
            'original' => 'scontrino.txt',
        ]);
        $hiddenTxId = Transaction::create([
            'user_id' => $owner,
            'account_id' => $accountId,
            'type' => 'expense',
            'amount' => 9,
            'description' => 'Nascosto',
            'occurred_on' => '2026-12-23',
            'hide_from_family' => 1,
            'to_cash' => 0,
        ]);
        $reportId = WorkReport::create([
            'user_id' => $owner,
            'report_date' => '2026-12-18',
            'weather' => 'Sereno',
            'job_number' => 'CO-9',
            'site_description' => 'Cantiere nord',
            'client_name' => 'Acme',
            'supervisor_name' => 'Owner',
            'work_description' => 'Montaggio ponteggio',
            'notes' => 'Fine giornata',
            'duration_minutes' => 480,
            'personnel_json' => '[{"role":"Operaio","count":2,"hours":8}]',
            'equipment_json' => '[]',
            'materials_json' => '[]',
            'subcontractors_json' => '[]',
            'shared_with_family' => 1,
        ]);

        $this->login($member);
        $eventHtml = $this->html(new EventController(), 'detail', $eventId);
        $this->assertStringContainsString('data-record-detail', $eventHtml);
        $this->assertStringContainsString('Sopralluogo tetto', $eventHtml);
        $this->assertStringContainsString('Via Roma 1', $eventHtml);
        $this->assertStringContainsString('Portare il laser', $eventHtml);
        $this->assertStringNotContainsString('<html', $eventHtml);

        $deadlineHtml = $this->html(new DeadlineController(), 'detail', $deadlineId);
        $this->assertStringContainsString('Assicurazione', $deadlineHtml);
        $this->assertStringContainsString('Polizza RCA', $deadlineHtml);
        $this->assertStringContainsString('28/12/2026', $deadlineHtml);

        $ledgerHtml = $this->html(new AccountingLedgerController(), 'detail', $ledgerId);
        $this->assertStringContainsString('Studio Verdi', $ledgerHtml);
        $this->assertStringContainsString('Parcella dicembre', $ledgerHtml);
        $this->assertStringContainsString('Nota scheda', $ledgerHtml);

        $reportHtml = $this->html(new WorkReportController(), 'detail', $reportId);
        $this->assertStringContainsString('Montaggio ponteggio', $reportHtml);
        $this->assertStringContainsString('Cantiere nord', $reportHtml);
        $this->assertStringContainsString('Operaio', $reportHtml);

        $txHtml = $this->html(new TransactionController(), 'detail', $txId);
        $this->assertStringContainsString('data-record-detail', $txHtml);
        $this->assertStringContainsString('Cancelleria', $txHtml);
        $this->assertStringContainsString('22/12/2026', $txHtml);
        $this->assertStringContainsString('Uscita', $txHtml);
        $this->assertStringContainsString('−45,50 €', $txHtml);
        $this->assertStringContainsString('Bancoposta', $txHtml);
        $this->assertStringContainsString('Ufficio', $txHtml);
        $this->assertStringContainsString('Contanti', $txHtml);
        $this->assertStringContainsString('scontrino.txt', $txHtml);
        $this->assertStringContainsString('Owner', $txHtml);
        $this->assertStringNotContainsString('<html', $txHtml);

        $this->assertAbort(404, fn () => $this->invoke(new EventController(), 'detail', $privateEventId));
        $this->assertAbort(404, fn () => $this->invoke(new AccountingLedgerController(), 'detail', $hiddenLedgerId));
        $this->assertAbort(404, fn () => $this->invoke(new TransactionController(), 'detail', $hiddenTxId));

        $this->login($stranger);
        $this->assertAbort(404, fn () => $this->invoke(new EventController(), 'detail', $eventId));
        $this->assertAbort(404, fn () => $this->invoke(new DeadlineController(), 'detail', $deadlineId));
        $this->assertAbort(404, fn () => $this->invoke(new AccountingLedgerController(), 'detail', $ledgerId));
        $this->assertAbort(404, fn () => $this->invoke(new WorkReportController(), 'detail', $reportId));
        $this->assertAbort(404, fn () => $this->invoke(new TransactionController(), 'detail', $txId));
    }

    public function testTransactionDetailDeniedWithoutViewPermission(): void
    {
        [$owner, $member] = $this->triangle();
        $accountId = Account::create([
            'user_id' => $owner,
            'name' => 'Cassa',
            'type' => 'cash',
            'opening_balance' => 0,
        ]);
        $txId = Transaction::create([
            'user_id' => $owner,
            'account_id' => $accountId,
            'type' => 'income',
            'amount' => 10,
            'description' => 'Incasso',
            'occurred_on' => '2026-12-20',
            'hide_from_family' => 0,
            'to_cash' => 0,
        ]);
        $hid = Household::ensure($owner);
        \App\Models\HouseholdPerson::syncFromMembers($owner);
        \App\Models\HouseholdRole::ensureDefaults($hid);
        $collab = null;
        foreach (\App\Models\HouseholdRole::listed($hid) as $role) {
            if (($role['code'] ?? '') === 'collaboratore') {
                $collab = $role;
                break;
            }
        }
        $this->assertNotNull($collab);
        $perms = \App\Models\HouseholdAccess::defaultPermissions(true);
        $perms['transactions'] = ['view' => false, 'edit' => false];
        \App\Models\HouseholdRole::updateRole((int) $collab['id'], $hid, [
            'name' => (string) $collab['name'],
            'code' => (string) $collab['code'],
            'description' => '',
            'is_active' => 1,
            'sort_order' => (int) $collab['sort_order'],
            'permissions' => $perms,
        ]);
        $this->assertFalse(\App\Models\HouseholdAccess::can($member, 'transactions', 'view'));

        $this->login($member);
        $this->assertAbort(404, fn () => $this->invoke(new TransactionController(), 'detail', $txId));

        $this->login($owner);
        $html = $this->html(new TransactionController(), 'detail', $txId);
        $this->assertStringContainsString('Incasso', $html);
        $this->assertStringContainsString('+10,00 €', $html);
    }

    public function testLayoutDialogAndRoutesAreWired(): void
    {
        $layout = (string) file_get_contents(dirname(__DIR__) . '/views/layouts/app.php');
        $js = (string) file_get_contents(dirname(__DIR__) . '/public/assets/js/app.js');
        $css = (string) file_get_contents(dirname(__DIR__) . '/public/assets/css/app.css');
        $routes = (string) file_get_contents(dirname(__DIR__) . '/routes/web.php');
        $dialog = (string) file_get_contents(dirname(__DIR__) . '/views/partials/record-detail-dialog.php');

        $this->assertStringContainsString('record-detail-dialog.php', $layout);
        $this->assertStringContainsString('initRecordDetailDialog', $js);
        $this->assertStringContainsString('.record-detail-dialog', $css);
        $this->assertStringContainsString("'/avvenimenti/{id}/dettaglio'", $routes);
        $this->assertStringContainsString("'/scadenze/{id}/dettaglio'", $routes);
        $this->assertStringContainsString("'/schede-contabili/{id}/dettaglio'", $routes);
        $this->assertStringContainsString("'/rapportini/{id}/dettaglio'", $routes);
        $this->assertStringContainsString("\$commercialBase . '/{id}/dettaglio'", $routes);
        $this->assertStringContainsString("'/movimenti/{id}/dettaglio'", $routes);
        $this->assertStringContainsString('data-record-detail-close', $dialog);
        $this->assertStringNotContainsString('<script', $dialog);
        $this->assertStringNotContainsString(' style=', $dialog);
        $this->assertStringNotContainsString('onclick=', $dialog);
    }

    /** @return array{0:int,1:int,2:int} */
    private function triangle(): array
    {
        $owner = $this->user('Owner', 'owner-detail@example.test');
        $member = $this->user('Member', 'member-detail@example.test');
        $stranger = $this->user('Stranger', 'stranger-detail@example.test');
        Household::ensure($owner);
        Household::ensure($member);
        Household::ensure($stranger);
        $invite = Household::invite($owner, 'member-detail@example.test');
        Household::acceptToken($member, $invite['token']);

        return [$owner, $member, $stranger];
    }

    private function html(object $controller, string $method, int $id): string
    {
        try {
            $this->invoke($controller, $method, $id);
            $this->fail($method . ' doveva restituire HTML');
        } catch (HttpFlowException $e) {
            $this->assertSame('html', $e->kind);
            $this->assertSame(200, $e->status);

            return $e->body;
        }
    }

    private function invoke(object $controller, string $method, int $id): void
    {
        $request = new Request('GET', '/app/dettaglio', [], [], []);
        $request->setParams(['id' => (string) $id]);
        $controller->{$method}($request);
    }

    private function assertAbort(int $status, callable $fn): void
    {
        try {
            $fn();
            $this->fail('Doveva abortire con ' . $status);
        } catch (HttpFlowException $e) {
            $this->assertSame('abort', $e->kind);
            $this->assertSame($status, $e->status);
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
}
