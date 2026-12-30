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
        foreach (['subject', 'invoice_on', 'description', 'taxable_amount', 'pension_fund_percent', 'pension_fund_amount', 'vat_percent', 'vat_amount', 'total_amount', 'debit_amount', 'credit_amount', 'payment_description', 'cost_center', 'notes', 'withholding_percent', 'withholding_amount', 'net_amount'] as $col) {
            $this->assertContains($col, $cols);
        }
        $version = Database::fetch('SELECT MAX(version) AS v FROM schema_migrations');
        $this->assertGreaterThanOrEqual(56, (int) ($version['v'] ?? 0));
    }

    public function testMigrationAddsNotesAndWithholdingOnLegacyTable(): void
    {
        Database::execute('ALTER TABLE accounting_ledgers DROP COLUMN notes');
        Database::execute('ALTER TABLE accounting_ledgers DROP COLUMN withholding_percent');
        Database::execute('ALTER TABLE accounting_ledgers DROP COLUMN withholding_amount');
        Database::execute('ALTER TABLE accounting_ledgers DROP COLUMN net_amount');
        Database::execute('DELETE FROM schema_migrations WHERE version >= 53');
        Database::migrate();
        Database::migrate();
        $cols = array_column(Database::fetchAll('PRAGMA table_info(accounting_ledgers)'), 'name');
        foreach (['notes', 'withholding_percent', 'withholding_amount', 'net_amount'] as $col) {
            $this->assertContains($col, $cols);
        }
        $version = Database::fetch('SELECT MAX(version) AS v FROM schema_migrations');
        $this->assertSame(68, (int) ($version['v'] ?? 0));
    }

    public function testMigrationAddsVatPercentKeepingStoredAmounts(): void
    {
        $uid = $this->user('Ada', 'ada-ledger-vat-migrate@example.test');
        Household::ensure($uid);
        $id = $this->ledger($uid, 'Legacy IVA', '2026-01-05', 1220, 0, [
            'taxable_amount' => 1000,
            'vat_amount' => 220,
            'vat_percent' => 0,
            'total_amount' => 1220,
        ]);
        $odd = $this->ledger($uid, 'Legacy scarto', '2026-01-06', 50, 0, [
            'taxable_amount' => 100,
            'vat_amount' => 21.5,
            'vat_percent' => 0,
            'total_amount' => 130,
        ]);
        Database::execute('ALTER TABLE accounting_ledgers DROP COLUMN vat_percent');
        Database::execute('DELETE FROM schema_migrations WHERE version >= 54');
        Database::migrate();
        Database::migrate();
        $cols = array_column(Database::fetchAll('PRAGMA table_info(accounting_ledgers)'), 'name');
        $this->assertContains('vat_percent', $cols);
        $saved = AccountingLedger::find($id);
        $this->assertNotNull($saved);
        $this->assertSame(220.0, (float) $saved['vat_amount']);
        $this->assertSame(1220.0, (float) $saved['total_amount']);
        $this->assertSame(1000.0, (float) $saved['taxable_amount']);
        $this->assertSame(22.0, (float) $saved['vat_percent']);
        $kept = AccountingLedger::find($odd);
        $this->assertNotNull($kept);
        $this->assertSame(21.5, (float) $kept['vat_amount']);
        $this->assertSame(130.0, (float) $kept['total_amount']);
        $this->assertSame(21.5, (float) $kept['vat_percent']);
        $version = Database::fetch('SELECT MAX(version) AS v FROM schema_migrations');
        $this->assertSame(68, (int) ($version['v'] ?? 0));
    }

    public function testMigrationAddsPensionFundKeepingStoredAmounts(): void
    {
        $uid = $this->user('Ada', 'ada-ledger-fund-migrate@example.test');
        Household::ensure($uid);
        $id = $this->ledger($uid, 'Legacy cassa', '2026-01-05', 1220, 0, [
            'taxable_amount' => 1000,
            'vat_percent' => 22,
            'vat_amount' => 220,
            'total_amount' => 1220,
            'withholding_percent' => 20,
        ]);
        Database::execute('ALTER TABLE accounting_ledgers DROP COLUMN pension_fund_percent');
        Database::execute('ALTER TABLE accounting_ledgers DROP COLUMN pension_fund_amount');
        Database::execute('DELETE FROM schema_migrations WHERE version >= 55');
        Database::migrate();
        Database::migrate();
        $cols = array_column(Database::fetchAll('PRAGMA table_info(accounting_ledgers)'), 'name');
        $this->assertContains('pension_fund_percent', $cols);
        $this->assertContains('pension_fund_amount', $cols);
        $saved = AccountingLedger::find($id);
        $this->assertNotNull($saved);
        $this->assertSame(0.0, (float) $saved['pension_fund_percent']);
        $this->assertSame(0.0, (float) $saved['pension_fund_amount']);
        $this->assertSame(220.0, (float) $saved['vat_amount']);
        $this->assertSame(1220.0, (float) $saved['total_amount']);
        $this->assertSame(200.0, (float) $saved['withholding_amount']);
        $this->assertSame(1020.0, (float) $saved['net_amount']);
        $this->assertSame(
            array_fill_keys(array_keys(AccountingLedger::DERIVED_AMOUNTS), false),
            AccountingLedger::manualFlags($saved)
        );
        $version = Database::fetch('SELECT MAX(version) AS v FROM schema_migrations');
        $this->assertSame(68, (int) ($version['v'] ?? 0));
    }

    public function testMigrationAddsCompletedFlagKeepingAmounts(): void
    {
        $uid = $this->user('Ada', 'ada-ledger-done-migrate@example.test');
        Household::ensure($uid);
        $id = $this->ledger($uid, 'Legacy completata', '2026-01-05', 1220, 0, [
            'taxable_amount' => 1000,
            'vat_percent' => 22,
            'vat_amount' => 220,
            'total_amount' => 1220,
        ]);
        Database::execute('ALTER TABLE accounting_ledgers DROP COLUMN is_completed');
        Database::execute('DELETE FROM schema_migrations WHERE version >= 56');
        Database::migrate();
        Database::migrate();
        $cols = array_column(Database::fetchAll('PRAGMA table_info(accounting_ledgers)'), 'name');
        $this->assertContains('is_completed', $cols);
        $saved = AccountingLedger::find($id);
        $this->assertNotNull($saved);
        $this->assertSame(0, (int) $saved['is_completed']);
        $this->assertSame(1000.0, (float) $saved['taxable_amount']);
        $this->assertSame(220.0, (float) $saved['vat_amount']);
        $this->assertSame(1220.0, (float) $saved['total_amount']);
        $this->assertSame(1220.0, (float) $saved['debit_amount']);
        $version = Database::fetch('SELECT MAX(version) AS v FROM schema_migrations');
        $this->assertSame(68, (int) ($version['v'] ?? 0));
    }

    public function testSearchFindsItalianAmountsAndKeepsTextSearch(): void
    {
        $uid = $this->user('Ada', 'ada-ledger-search-amount@example.test');
        Household::ensure($uid);
        $this->ledger($uid, 'Alfa', '2026-01-10', 1268.8, 0, [
            'description' => 'Parcella 2026',
            'taxable_amount' => 1000,
            'pension_fund_percent' => 4,
            'pension_fund_amount' => 40,
            'vat_percent' => 22,
            'vat_amount' => 228.8,
            'total_amount' => 1268.8,
            'withholding_percent' => 20,
            'withholding_amount' => 200,
            'net_amount' => 1068.8,
        ]);
        $this->ledger($uid, 'Beta', '2026-01-11', 122, 0, [
            'description' => 'Fattura',
            'taxable_amount' => 100,
            'vat_percent' => 22,
            'vat_amount' => 22,
            'total_amount' => 122,
        ]);
        $this->ledger($uid, 'Nota', '2026-01-12', 0, -1220, [
            'description' => 'Nota di credito',
            'taxable_amount' => -1000,
            'vat_percent' => 22,
            'vat_amount' => -220,
            'total_amount' => -1220,
        ]);
        $this->ledger($uid, 'Codice 122', '2026-01-13', 50, 0, ['description' => 'Rif. ordine']);
        $find = static function (string $q) use ($uid): array {
            $subjects = array_column(AccountingLedger::filtered([$uid], ['q' => $q], 100, $uid), 'subject');
            sort($subjects);

            return $subjects;
        };

        $this->assertSame(['Beta', 'Codice 122'], $find('122'));
        $this->assertSame(['Beta'], $find('122,00'));
        $this->assertSame(['Beta'], $find('€ 122,00'));
        $this->assertSame(['Nota'], $find('1.220,00'));
        $this->assertSame(['Nota'], $find('1220'));
        $this->assertSame(['Nota'], $find('-1.220,00'));
        $this->assertSame(['Nota'], $find("\u{2212}1.220,00"));
        $this->assertSame([], $find('-122,00'));
        $this->assertSame(['Alfa'], $find('228,80'));
        $this->assertSame(['Alfa'], $find('40,00'));
        $this->assertSame(['Alfa'], $find('200'));
        $this->assertSame(['Alfa'], $find('1.068,80'));
        $this->assertSame(['Alfa'], $find('1.268,80'));
        $this->assertSame(['Alfa', 'Nota'], $find('1.000,00'));
        $this->assertSame(['Alfa'], $find('Parcella'));
        $this->assertSame(['Nota'], $find('credito'));
        $this->assertSame(['Alfa'], $find('0'));
        $this->assertSame([], $find('122 euro'));

        $totals = AccountingLedger::totals(AccountingLedger::filtered([$uid], ['q' => '122,00'], 100, $uid));
        $this->assertSame(100.0, $totals['taxable_amount']);
        $this->assertSame(122.0, $totals['total_amount']);
        $this->assertSame(122.0, $totals['debit_amount']);

        $this->assertSame(1220.0, AccountingLedger::searchAmount('1.220,00'));
        $this->assertSame(-500.0, AccountingLedger::searchAmount('-500'));
        $this->assertNull(AccountingLedger::searchAmount('0,00'));
        $this->assertNull(AccountingLedger::searchAmount('1e3'));
        $this->assertNull(AccountingLedger::searchAmount('2026-10'));
    }

    public function testStatusFilterIncludesOrExcludesCompleted(): void
    {
        $uid = $this->user('Ada', 'ada-ledger-status@example.test');
        Household::ensure($uid);
        $open = $this->ledger($uid, 'Aperta', '2026-02-01', 100, 0);
        $done = $this->ledger($uid, 'Chiusa', '2026-02-02', 50, 0);
        AccountingLedger::updateById($done, ['is_completed' => 1]);
        $this->assertSame(['Aperta', 'Chiusa'], array_column(AccountingLedger::filtered([$uid], [], 100, $uid), 'subject'));
        $this->assertSame(['Aperta'], array_column(AccountingLedger::filtered([$uid], ['status' => 'open'], 100, $uid), 'subject'));
        $this->assertSame(['Chiusa'], array_column(AccountingLedger::filtered([$uid], ['status' => 'completed'], 100, $uid), 'subject'));
        $this->assertSame([$open], array_map('intval', array_column(AccountingLedger::filtered([$uid], ['status' => 'open'], 100, $uid), 'id')));
    }

    public function testAmountsFollowProfessionalInvoiceWithPensionFund(): void
    {
        $parts = AccountingLedger::amounts(1000, 4, 22, 20);
        $this->assertSame(4.0, $parts['pension_fund_percent']);
        $this->assertSame(40.0, $parts['pension_fund_amount']);
        $this->assertSame(228.8, $parts['vat_amount']);
        $this->assertSame(1268.8, $parts['total_amount']);
        $this->assertSame(200.0, $parts['withholding_amount']);
        $this->assertSame(1068.8, $parts['net_amount']);
        $none = AccountingLedger::amounts(1000, 0, 22, 0);
        $this->assertSame(0.0, $none['pension_fund_amount']);
        $this->assertSame(220.0, $none['vat_amount']);
        $this->assertSame(1220.0, $none['total_amount']);
    }

    public function testManualAmountsOverrideAndFeedFollowingCalculations(): void
    {
        $vat = AccountingLedger::amounts(1000, 4, 22, 20, ['vat_amount' => 230]);
        $this->assertSame(40.0, $vat['pension_fund_amount']);
        $this->assertSame(230.0, $vat['vat_amount']);
        $this->assertSame(1270.0, $vat['total_amount']);
        $this->assertSame(1070.0, $vat['net_amount']);
        $fund = AccountingLedger::amounts(1000, 4, 22, 0, ['pension_fund_amount' => 50]);
        $this->assertSame(50.0, $fund['pension_fund_amount']);
        $this->assertSame(231.0, $fund['vat_amount']);
        $this->assertSame(1281.0, $fund['total_amount']);
        $total = AccountingLedger::amounts(1000, 0, 22, 20, ['total_amount' => 1300, 'withholding_amount' => 150]);
        $this->assertSame(220.0, $total['vat_amount']);
        $this->assertSame(1300.0, $total['total_amount']);
        $this->assertSame(150.0, $total['withholding_amount']);
        $this->assertSame(1150.0, $total['net_amount']);
        $net = AccountingLedger::amounts(1000, 0, 22, 20, ['net_amount' => 999.99]);
        $this->assertSame(999.99, $net['net_amount']);

        $row = ['taxable_amount' => 1000, 'pension_fund_percent' => 4, 'vat_percent' => 22, 'withholding_percent' => 20, ...$vat];
        $flags = AccountingLedger::manualFlags($row);
        $this->assertTrue($flags['vat_amount']);
        $this->assertFalse($flags['pension_fund_amount']);
        $this->assertFalse($flags['total_amount']);
        $this->assertFalse($flags['withholding_amount']);
        $this->assertFalse($flags['net_amount']);
    }

    public function testNegativeAmountsForCreditNotes(): void
    {
        $this->assertSame(-1000.5, parse_signed_amount_it('-1.000,50'));
        $this->assertSame(-5.0, parse_signed_amount_it("\u{2212}5"));
        $this->assertSame(-12.34, parse_signed_amount_it('-12.34'));
        $this->assertSame(3.0, parse_signed_amount_it('+3'));
        $this->assertSame(0.0, parse_signed_amount_it('-0'));
        $this->assertSame(1000.0, parse_signed_amount_it('1.000'));
        $this->assertNull(parse_signed_amount_it('-'));
        $this->assertNull(parse_signed_amount_it('1-2'));
        $this->assertNull(parse_signed_amount_it('--5'));
        $this->assertNull(parse_signed_amount_it(''));
        $this->assertSame(5660.91, parse_amount_it('-5.660,91'), 'parse_amount_it resta senza segno per gli altri moduli');

        $parts = AccountingLedger::amounts(-1000, 4, 22, 20);
        $this->assertSame(-40.0, $parts['pension_fund_amount']);
        $this->assertSame(-228.8, $parts['vat_amount']);
        $this->assertSame(-1268.8, $parts['total_amount']);
        $this->assertSame(-200.0, $parts['withholding_amount']);
        $this->assertSame(-1068.8, $parts['net_amount']);

        $uid = $this->user('Ada', 'ada-ledger-negative@example.test');
        Household::ensure($uid);
        $this->ledger($uid, 'Nota credito', '2026-02-01', 0, -1268.8, [
            'taxable_amount' => -1000,
            ...$parts,
        ]);
        $this->ledger($uid, 'Nota credito', '2026-02-02', 500, 0, ['taxable_amount' => 500, 'total_amount' => 500]);
        $rows = AccountingLedger::filtered([$uid], [], 100, $uid);
        $this->assertSame(-1268.8, (float) $rows[0]['total_amount']);
        $this->assertSame(-1068.8, (float) $rows[0]['net_amount']);
        $this->assertSame(1268.8, (float) $rows[0]['balance']);
        $bySubject = AccountingLedger::totalsBySubject($rows);
        $this->assertSame(-500.0, $bySubject['nota credito']['taxable_amount']);
        $this->assertSame(1768.8, $bySubject['nota credito']['balance']);
        $this->assertSame((int) $rows[1]['id'], AccountingLedger::lastIdsBySubject($rows)['nota credito']);

        $totals = AccountingLedger::totals($rows);
        $this->assertSame(-500.0, $totals['taxable_amount']);
        $this->assertSame(-40.0, $totals['pension_fund_amount']);
        $this->assertSame(-768.8, $totals['total_amount']);
        $this->assertSame(500.0, $totals['debit_amount']);
        $this->assertSame(-1268.8, $totals['credit_amount']);
        $this->assertSame(1768.8, $totals['balance']);
    }

    public function testStoredManualWithholdingIsNotRecomputedInList(): void
    {
        $uid = $this->user('Ada', 'ada-ledger-stored-wh@example.test');
        Household::ensure($uid);
        $this->ledger($uid, 'Manuale', '2026-02-01', 0, 0, [
            'taxable_amount' => 1000,
            'total_amount' => 1220,
            'withholding_percent' => 20,
            'withholding_amount' => 199,
            'net_amount' => 1021,
        ]);
        $rows = AccountingLedger::filtered([$uid], [], 100, $uid);
        $this->assertSame(199.0, (float) $rows[0]['withholding_amount']);
        $this->assertSame(1021.0, (float) $rows[0]['net_amount']);
    }

    public function testVatPercentComputesAmountAndInvoiceTotal(): void
    {
        $parts = AccountingLedger::vatParts(1000, 22);
        $this->assertSame(22.0, $parts['vat_percent']);
        $this->assertSame(220.0, $parts['vat_amount']);
        $this->assertSame(1220.0, $parts['total_amount']);
        $this->assertSame(22.0, AccountingLedger::vatPercentFromAmounts(1000, 220));
        $this->assertSame(0.0, AccountingLedger::vatPercentFromAmounts(0, 10));
        $net = AccountingLedger::withholdingParts(1000, $parts['total_amount'], 20);
        $this->assertSame(200.0, $net['withholding_amount']);
        $this->assertSame(1020.0, $net['net_amount']);
    }

    public function testWithholdingUsesTaxablePercentAndTotalMinusWithholding(): void
    {
        $parts = AccountingLedger::withholdingParts(1000, 1220, 20);
        $this->assertSame(20.0, $parts['withholding_percent']);
        $this->assertSame(200.0, $parts['withholding_amount']);
        $this->assertSame(1020.0, $parts['net_amount']);
        $zero = AccountingLedger::withholdingParts(1000, 1220, 0);
        $this->assertSame(0.0, $zero['withholding_amount']);
        $this->assertSame(1220.0, $zero['net_amount']);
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
        $both = AccountingLedger::filtered(Household::memberIds($member), ['cost_centers' => ['SEDE', 'flotta']], 100, $member);
        $this->assertSame(['Cliente Nascosto', 'Cliente Visibile'], array_column($both, 'subject'));
        $one = AccountingLedger::filtered(Household::memberIds($member), ['cost_centers' => ['Flotta', ' ']], 100, $member);
        $this->assertSame(['Cliente Visibile'], array_column($one, 'subject'));
        $none = AccountingLedger::filtered(Household::memberIds($member), ['cost_centers' => []], 100, $member);
        $this->assertCount(2, $none);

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
            'notes' => 'Nota riservata Axolotl',
            'withholding_percent' => 20,
        ]);
        $user = User::find($uid);
        $result = EverythingSearch::search($uid, $user, 'quetzal', 'ledgers');
        $this->assertSame(1, $result['total']);
        $this->assertSame('ledgers', $result['items'][0]['type']);
        $this->assertStringContainsString('/app/schede-contabili/', $result['items'][0]['url']);
        $notes = EverythingSearch::search($uid, $user, 'axolotl', 'ledgers');
        $this->assertSame(1, $notes['total']);
        $this->assertSame('Note', $notes['items'][0]['match_field']);
    }

    public function testListSearchAndWithholdingFilterUseStoredAmounts(): void
    {
        $uid = $this->user('Ada', 'ada-ledger-ritenuta@example.test');
        Household::ensure($uid);
        $this->ledger($uid, 'Studio Rossi', '2026-06-01', 1000, 0, [
            'taxable_amount' => 1000,
            'total_amount' => 1220,
            'withholding_percent' => 20,
            'notes' => 'Parcella con ritenuta',
        ]);
        $this->ledger($uid, 'Fornitore Bianchi', '2026-06-02', 80, 0, [
            'notes' => 'Senza trattenuta',
        ]);
        $with = AccountingLedger::filtered([$uid], ['supplier' => 'Studio Rossi'], 100, $uid);
        $this->assertSame(['Studio Rossi'], array_column($with, 'subject'));
        $this->assertSame(200.0, (float) $with[0]['withholding_amount']);
        $this->assertSame(1020.0, (float) $with[0]['net_amount']);
        $without = AccountingLedger::filtered([$uid], ['supplier' => 'Fornitore Bianchi'], 100, $uid);
        $this->assertSame(['Fornitore Bianchi'], array_column($without, 'subject'));
        $notes = AccountingLedger::filtered([$uid], ['q' => 'parcella'], 100, $uid);
        $this->assertSame(['Studio Rossi'], array_column($notes, 'subject'));
        $saved = AccountingLedger::find((int) $with[0]['id']);
        $this->assertNotNull($saved);
        $this->assertSame(20.0, (float) $saved['withholding_percent']);
        $this->assertSame(200.0, (float) $saved['withholding_amount']);
        $this->assertSame(1020.0, (float) $saved['net_amount']);
        $this->assertSame('Parcella con ritenuta', (string) $saved['notes']);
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
        $catalog = (string) file_get_contents(dirname(__DIR__) . '/app/Services/AppMenu.php');
        $prima = strpos($catalog, "'transactions', '/app/movimenti'");
        $schede = strpos($catalog, "'ledgers', '/app/schede-contabili'");
        $this->assertNotFalse($prima);
        $this->assertNotFalse($schede);
        $this->assertGreaterThan($prima, $schede);
        $this->assertSame('ledgers', module_for_path('/app/schede-contabili'));
        $this->assertArrayHasKey('ledgers', app_modules());
        $this->assertSame('Schede contabili', HouseholdAccess::sections()['ledgers']);
        $list = (string) file_get_contents(dirname(__DIR__) . '/views/app/ledgers.php');
        $this->assertStringContainsString('Nuova Scheda contabile', $list);
        $this->assertStringContainsString('data-print-sheet', $list);
        $print = (string) file_get_contents(dirname(__DIR__) . '/views/app/ledgers-print.php');
        $this->assertStringContainsString('table-ledgers-print', $print);
        $this->assertStringContainsString('$printLandscape = true', $print);
        $this->assertStringContainsString('<tbody class="ledger-print-totals">', $print);
        $this->assertStringNotContainsString('<tfoot>', $print);
        $this->assertGreaterThan(strpos($print, 'endforeach'), strpos($print, 'ledger-print-totals'));
        $this->assertStringContainsString("ledger-print-row<?= \$stripe ? ' is-alt' : '' ?>", $print);
        $printCss = (string) file_get_contents(dirname(__DIR__) . '/public/assets/css/print-sheet.css');
        $this->assertStringContainsString('@page ledger-sheet', $printCss);
        $this->assertStringContainsString('page: ledger-sheet', $printCss);
        $this->assertStringContainsString('.table-ledgers-print .ledger-print-row td:nth-child(2)', $printCss);
        $this->assertStringContainsString('.table-ledgers-print .ledger-print-row.is-alt td', $printCss);
        $printStart = (string) file_get_contents(dirname(__DIR__) . '/views/partials/print-document-start.php');
        $this->assertStringContainsString('/assets/css/print-sheet.css?v=6', $printStart);
        $this->assertStringContainsString('name="per_page"', $list);
        $form = (string) file_get_contents(dirname(__DIR__) . '/views/app/ledger-form.php');
        $this->assertStringContainsString('name="attachments[]"', $form);
        $this->assertStringContainsString('name="taxable_amount"', $form);
        $this->assertStringContainsString('name="vat_percent"', $form);
        $this->assertStringContainsString('name="pension_fund_percent"', $form);
        $this->assertStringContainsString('<label for="ledger-paid">Data</label>', $form);
        $this->assertStringNotContainsString('>Data incasso<', $form);
        $this->assertStringContainsString('<label for="ledger-days">gg incasso</label>', $form);
        $this->assertStringContainsString('$derivedInput(\'pension_fund_amount\'', $form);
        $this->assertStringContainsString('$derivedInput(\'vat_amount\'', $form);
        $this->assertStringContainsString('$derivedInput(\'total_amount\'', $form);
        $this->assertStringContainsString('data-ledger-manual', $form);
        $this->assertStringContainsString('data-ledger-recalc', $form);
        $this->assertStringContainsString('duplicate_of', $form);
        $this->assertStringContainsString('name="withholding_percent"', $form);
        $this->assertStringContainsString('name="notes"', $form);
        $this->assertStringContainsString('data-ledger-form', $form);
        $this->assertStringContainsString('data-ledger-vat-base', $form);
        $this->assertStringContainsString('ledger-amounts-row', $form);
        $this->assertStringContainsString('ledger-totals-row', $form);
        $this->assertStringContainsString('ledger-pay-row', $form);
        $this->assertStringContainsString('NOTE', $form);
        $this->assertStringNotContainsString('onclick=', $form);
        $this->assertStringNotContainsString('<script', $form);
        $js = (string) file_get_contents(dirname(__DIR__) . '/public/assets/js/app.js');
        $this->assertStringContainsString('[data-ledger-form]', $js);
        $this->assertStringContainsString('vat_percent', $js);
        $this->assertStringContainsString('pension_fund_percent', $js);
        $this->assertStringContainsString('parseSignedAmountIt', $js);
        $this->assertStringContainsString('[data-ledger-select]', $js);
        $this->assertStringContainsString('data-ledger-select-all', $list);
        $this->assertStringContainsString('data-ledger-pick', $list);
        $this->assertStringContainsString('/duplica', $list);
        $this->assertStringNotContainsString('<script', $list);
        $routes = (string) file_get_contents(dirname(__DIR__) . '/routes/web.php');
        $this->assertStringContainsString("'/schede-contabili/{id}/duplica'", $routes);
        $layout = (string) file_get_contents(dirname(__DIR__) . '/views/layouts/app.php');
        $this->assertStringContainsString('/assets/js/app.js?v=102', $layout);
        $this->assertStringContainsString('/assets/css/app.css?v=171', $layout);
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
            'taxable_amount' => $extra['taxable_amount'] ?? ($debit + $credit),
            'pension_fund_percent' => $extra['pension_fund_percent'] ?? 0,
            'pension_fund_amount' => $extra['pension_fund_amount'] ?? 0,
            'vat_percent' => $extra['vat_percent'] ?? 0,
            'vat_amount' => $extra['vat_amount'] ?? 0,
            'total_amount' => $extra['total_amount'] ?? ($debit + $credit),
            'debit_amount' => $debit,
            'credit_amount' => $credit,
            'withholding_percent' => $extra['withholding_percent'] ?? 0,
            'withholding_amount' => $extra['withholding_amount'] ?? round((float) ($extra['taxable_amount'] ?? ($debit + $credit)) * (float) ($extra['withholding_percent'] ?? 0) / 100, 2),
            'net_amount' => $extra['net_amount'] ?? round((float) ($extra['total_amount'] ?? ($debit + $credit)) - (float) ($extra['withholding_amount'] ?? round((float) ($extra['taxable_amount'] ?? ($debit + $credit)) * (float) ($extra['withholding_percent'] ?? 0) / 100, 2)), 2),
            'collection_days' => $extra['collection_days'] ?? 30,
            'paid_on' => '',
            'payment_description' => $extra['payment_description'] ?? 'Bonifico',
            'cost_center' => $extra['cost_center'] ?? 'Sede',
            'notes' => $extra['notes'] ?? '',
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
