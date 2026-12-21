<?php

declare(strict_types=1);

namespace Tests;

use App\Core\App;
use App\Core\Database;
use App\Models\AccountingLedger;
use App\Models\Household;
use App\Models\HouseholdAccess;
use App\Models\User;
use App\Services\EverythingSearch;
use App\Services\Trash;

final class AccountingLedgerTest extends DatabaseTestCase
{
    public function testMigrationIsIdempotentAndCreatesTables(): void
    {
        $this->assertTrue(Database::tableExists('accounting_ledgers'));
        $this->assertTrue(Database::tableExists('accounting_ledger_attachments'));
        Database::migrate();
        Database::migrate();
        $cols = array_column(Database::fetchAll('PRAGMA table_info(accounting_ledgers)'), 'name');
        foreach (['subject', 'invoice_on', 'description', 'taxable_amount', 'vat_amount', 'total_amount', 'debit_amount', 'credit_amount', 'payment_description', 'cost_center'] as $col) {
            $this->assertContains($col, $cols);
        }
        $version = Database::fetch('SELECT MAX(version) AS v FROM schema_migrations');
        $this->assertGreaterThanOrEqual(52, (int) ($version['v'] ?? 0));
    }

    public function testBalancesAreRunningPerSubject(): void
    {
        $uid = $this->user('Ada', 'ada-ledger@example.test');
        Household::ensure($uid);
        $this->ledger($uid, 'Alfa Srl', '2026-01-10', 100, 0);
        $this->ledger($uid, 'Alfa Srl', '2026-02-01', 0, 40);
        $this->ledger($uid, 'Beta Spa', '2026-01-15', 80, 0);

        $rows = AccountingLedger::filtered([$uid], [], 100, $uid);
        $this->assertCount(3, $rows);
        $this->assertSame('Alfa Srl', $rows[0]['subject']);
        $this->assertSame(100.0, (float) $rows[0]['balance']);
        $this->assertSame(60.0, (float) $rows[1]['balance']);
        $this->assertSame('Beta Spa', $rows[2]['subject']);
        $this->assertSame(80.0, (float) $rows[2]['balance']);
    }

    public function testFiltersAndPrincipalSeesHiddenMemberRows(): void
    {
        [$owner, $member, $stranger] = $this->triangle();
        $hidden = $this->ledger($member, 'Cliente Nascosto', '2026-03-01', 50, 0, [
            'hide_from_family' => 1,
            'cost_center' => 'Sede',
            'description' => 'Fattura riservata',
        ]);
        $this->ledger($member, 'Cliente Visibile', '2026-03-02', 20, 0, [
            'cost_center' => 'Flotta',
        ]);
        $this->ledger($stranger, 'Altro account', '2026-03-03', 10, 0);

        $ownerRows = AccountingLedger::filtered(Household::memberIds($owner), [], 100, $owner);
        $this->assertContains('Cliente Nascosto', array_column($ownerRows, 'subject'));
        $this->assertContains('Cliente Visibile', array_column($ownerRows, 'subject'));
        $this->assertNotContains('Altro account', array_column($ownerRows, 'subject'));

        $memberRows = AccountingLedger::filtered(Household::memberIds($member), ['cost_center' => 'sede'], 100, $member);
        $this->assertSame(['Cliente Nascosto'], array_column($memberRows, 'subject'));

        AccountingLedger::findManageable($hidden, $owner, 'ledgers');
        $this->assertFalse(HouseholdAccess::canEditRecord($stranger, $member, 'ledgers', false));
    }

    public function testSearchFindsLedgerFields(): void
    {
        $uid = $this->user('Ada', 'ada-ledger-search@example.test');
        Household::ensure($uid);
        $this->ledger($uid, 'Quetzal Clienti', '2026-04-01', 122, 0, [
            'description' => 'Consulenza speciale',
            'payment_description' => 'Bonifico Quetzal',
            'cost_center' => 'CC-LEDGER',
        ]);
        $user = User::find($uid);
        $result = EverythingSearch::search($uid, $user, 'quetzal', 'ledgers');
        $this->assertSame(1, $result['total']);
        $this->assertSame('ledgers', $result['items'][0]['type']);
        $this->assertStringContainsString('/app/schede-contabili/', $result['items'][0]['url']);
    }

    public function testTrashRoundTripKeepsAttachmentRow(): void
    {
        $uid = $this->user('Ada', 'ada-ledger-trash@example.test');
        Household::ensure($uid);
        $id = $this->ledger($uid, 'Gamma', '2026-05-01', 10, 0);
        $dir = App::path('public/uploads/ledgers');
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $relative = '/uploads/ledgers/demo-scheda.txt';
        file_put_contents(App::path('public' . $relative), "scheda\n");
        AccountingLedger::addAttachment($id, $uid, [
            'path' => $relative,
            'mime' => 'text/plain',
            'size' => 7,
            'original' => 'scheda.txt',
        ]);
        $row = AccountingLedger::find($id);
        $this->assertNotNull($row);
        Trash::discardAccountingLedger($row, $uid);
        $this->assertNull(AccountingLedger::find($id));
        $trash = Database::fetch('SELECT id FROM trash_items WHERE user_id = ? AND entity_type = ?', [$uid, 'accounting_ledger']);
        $this->assertNotNull($trash);
        Trash::restore((int) $trash['id'], $uid);
        $restored = Database::fetch('SELECT id FROM accounting_ledgers WHERE user_id = ? AND subject = ?', [$uid, 'Gamma']);
        $this->assertNotNull($restored);
        $this->assertCount(1, AccountingLedger::attachments((int) $restored['id']));
    }

    public function testMenuAndModuleSitAfterPrimaNota(): void
    {
        $layout = (string) file_get_contents(dirname(__DIR__) . '/views/layouts/app.php');
        $prima = strpos($layout, "'app.transactions'");
        $schede = strpos($layout, "'app.ledgers'");
        $this->assertNotFalse($prima);
        $this->assertNotFalse($schede);
        $this->assertGreaterThan($prima, $schede);
        $this->assertSame('ledgers', module_for_path('/app/schede-contabili'));
        $this->assertArrayHasKey('ledgers', app_modules());
        $this->assertSame('Schede contabili', HouseholdAccess::sections()['ledgers']);
        $list = (string) file_get_contents(dirname(__DIR__) . '/views/app/ledgers.php');
        $this->assertStringContainsString('Nuova Scheda contabile', $list);
        $this->assertStringContainsString('data-print-sheet', $list);
        $this->assertStringContainsString('name="per_page"', $list);
        $form = (string) file_get_contents(dirname(__DIR__) . '/views/app/ledger-form.php');
        $this->assertStringContainsString('name="attachments[]"', $form);
        $this->assertStringContainsString('name="taxable_amount"', $form);
        $this->assertStringNotContainsString('onclick=', $form);
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function ledger(int $userId, string $subject, string $date, float $debit, float $credit, array $extra = []): int
    {
        return AccountingLedger::create([
            'user_id' => $userId,
            'subject' => $subject,
            'invoice_on' => $date,
            'description' => $extra['description'] ?? 'Fattura',
            'taxable_amount' => $debit + $credit,
            'vat_amount' => 0,
            'total_amount' => $debit + $credit,
            'debit_amount' => $debit,
            'credit_amount' => $credit,
            'collection_days' => $extra['collection_days'] ?? 30,
            'paid_on' => '',
            'payment_description' => $extra['payment_description'] ?? 'Bonifico',
            'cost_center' => $extra['cost_center'] ?? 'Sede',
            'hide_from_family' => $extra['hide_from_family'] ?? 0,
        ]);
    }

    /** @return array{0:int,1:int,2:int} */
    private function triangle(): array
    {
        $owner = $this->user('Owner', 'owner-ledger@example.test');
        $member = $this->user('Member', 'member-ledger@example.test');
        $stranger = $this->user('Stranger', 'stranger-ledger@example.test');
        Household::ensure($owner);
        Household::ensure($member);
        Household::ensure($stranger);
        $invite = Household::invite($owner, 'member-ledger@example.test');
        Household::acceptToken($member, $invite['token']);

        return [$owner, $member, $stranger];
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
