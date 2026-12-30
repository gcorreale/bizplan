<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Models\Account;
use App\Models\CommercialDoc;
use App\Models\Deadline;
use App\Models\Household;
use App\Models\HouseholdAccess;
use App\Models\HouseholdPerson;
use App\Models\HouseholdRole;
use App\Models\Job;
use App\Models\Transaction;
use App\Models\User;
use App\Models\WorkReport;
use App\Services\CashForecast;
use App\Services\ForecastStore;
use App\Services\InvoiceCollections;

final class PrevisioniTest extends DatabaseTestCase
{
    public function testPredictedBalancesFollowInflowsAndOutflows(): void
    {
        $uid = $this->user('Cassa', 'cassa-prev@example.test');
        Household::ensure($uid);
        $accountId = Account::create([
            'user_id' => $uid,
            'name' => 'Cassa',
            'type' => 'checking',
            'currency' => 'EUR',
            'opening_balance' => 1000,
        ]);
        ForecastStore::saveSettings($uid, ['account_ids' => [$accountId], 'horizon_days' => 30]);
        $this->invoice($uid, '2026/010', 'Cliente Uno', '2027-01-10', '200.00', '2026-12-01', '200.00', '0');
        Deadline::create([
            'user_id' => $uid,
            'title' => 'Affitto',
            'due_on' => '2027-01-05',
            'amount' => 100,
            'is_active' => 1,
            'recipient_type' => 'fornitore',
            'shared_with_family' => 1,
        ]);

        $snap = CashForecast::snapshot($uid, [
            'as_of' => '2027-01-01',
            'horizon' => 30,
            'collection_view' => 'due',
            'account_ids' => [$accountId],
        ]);

        $this->assertSame('1000.00', $snap['opening']);
        $this->assertSame('900.00', $this->balanceOn($snap['series'], '2027-01-05'));
        $this->assertSame('1100.00', $this->balanceOn($snap['series'], '2027-01-10'));
        $this->assertSame('900.00', $snap['min_balance']);
        $this->assertSame('2027-01-05', $snap['min_date']);
    }

    public function testInvoiceDeadlineIsNotCountedTwice(): void
    {
        $uid = $this->user('Doppio', 'doppio-prev@example.test');
        Household::ensure($uid);
        $accountId = Account::create([
            'user_id' => $uid,
            'name' => 'Banca',
            'type' => 'checking',
            'currency' => 'EUR',
            'opening_balance' => 500,
        ]);
        $doc = $this->invoice($uid, '2026/011', 'Cliente Due', '2027-01-08', '150.00', '2026-12-01', '150.00', '0');
        InvoiceCollections::ensureDeadlines($doc, $uid);
        $linked = Database::fetch('SELECT id FROM deadlines WHERE commercial_doc_id = ?', [(int) $doc['id']]);
        $this->assertNotNull($linked);

        $snap = CashForecast::snapshot($uid, [
            'as_of' => '2027-01-01',
            'horizon' => 30,
            'account_ids' => [$accountId],
        ]);
        $invoiceItems = array_values(array_filter(
            $snap['items'],
            static fn (array $item): bool => str_starts_with((string) $item['key'], 'invoice:')
                || str_starts_with((string) $item['key'], 'deadline:')
        ));
        $this->assertCount(1, $invoiceItems);
        $this->assertSame('650.00', $this->balanceOn($snap['series'], '2027-01-08'));
    }

    public function testAveragePaymentDelayUsesCustomerThenCompanyThenZero(): void
    {
        $uid = $this->user('Ritardo', 'ritardo-prev@example.test');
        $hid = Household::ensure($uid);
        $accountId = Account::create([
            'user_id' => $uid,
            'name' => 'Banca',
            'type' => 'checking',
            'currency' => 'EUR',
            'opening_balance' => 0,
        ]);
        foreach ([10, 20, 30] as $i => $delay) {
            $due = '2026-10-0' . ($i + 1);
            $paid = (new \DateTimeImmutable($due))->modify('+' . $delay . ' days')->format('Y-m-d');
            $doc = $this->invoice($uid, '2026/02' . $i, 'Cliente Tre', $due, '100.00', '2026-09-01');
            $this->collect($uid, $doc, $accountId, '100.00', $paid);
        }
        $other = $this->invoice($uid, '2026/030', 'Cliente Quattro', '2026-11-01', '80.00', '2026-10-01');
        $this->collect($uid, $other, $accountId, '80.00', '2026-11-06');

        $delays = CashForecast::paymentDelays($hid, [$uid]);
        $this->assertSame(3, $delays['customers']['n:cliente tre']['count']);
        $this->assertSame('cliente', $delays['customers']['n:cliente tre']['source']);
        $this->assertEqualsWithDelta(20.0, $delays['customers']['n:cliente tre']['avg'], 0.1);
        $this->assertSame('azienda', $delays['customers']['n:cliente quattro']['source']);
        $this->assertGreaterThan(0, $delays['company_count']);

        $empty = $this->user('Vuoto', 'vuoto-prev@example.test');
        $emptyHid = Household::ensure($empty);
        $none = CashForecast::paymentDelays($emptyHid, [$empty]);
        $this->assertSame(0, $none['company_count']);
        $this->assertSame(0.0, $none['company_avg']);
    }

    public function testTaxAccrualOrdinaryAndForfettario(): void
    {
        $uid = $this->user('Tasse', 'tasse-prev@example.test');
        $hid = Household::ensure($uid);
        Household::updateFiscalProfile($uid, ['tax_regime' => 'RF01']);
        $this->invoice($uid, '2026/040', 'Cliente Cinque', '2026-12-20', '122.00', '2026-12-10', '100', '22');
        ForecastStore::saveSettings($uid, ['vat_period' => 'monthly']);
        ForecastStore::saveVatCredit($uid, '2026-12', '5.00');
        $settings = ForecastStore::settings($uid);
        $tax = CashForecast::taxAccrual($uid, $hid, '2026-12-15', $settings);
        $this->assertSame('ordinario', $tax['regime']);
        $this->assertSame('22.00', $tax['vat_debit']);
        $this->assertSame('5.00', $tax['vat_credit']);
        $this->assertSame('17.00', $tax['accrual']);

        Household::updateFiscalProfile($uid, ['tax_regime' => 'RF19']);
        $accountId = Account::create([
            'user_id' => $uid,
            'name' => 'Banca',
            'type' => 'checking',
            'currency' => 'EUR',
            'opening_balance' => 0,
        ]);
        $paid = $this->invoice($uid, '2026/041', 'Cliente Sei', '2026-12-05', '1000.00', '2026-12-01', '1000', '0');
        $this->collect($uid, $paid, $accountId, '1000.00', '2026-12-12');
        ForecastStore::saveSettings($uid, [
            'tax_profit_coeff' => '0.67',
            'tax_rate' => '0.15',
            'tax_contrib_rate' => '0.26',
        ]);
        $forf = CashForecast::taxAccrual($uid, $hid, '2026-12-15', ForecastStore::settings($uid));
        $this->assertSame('forfettario', $forf['regime']);
        $this->assertSame('1000.00', $forf['collections']);
        $this->assertSame('670.00', $forf['taxable_income']);
        $this->assertSame('100.50', $forf['tax']);
        $this->assertSame('174.20', $forf['contributions']);
        $this->assertSame('274.70', $forf['accrual']);
        $this->assertStringContainsString('commercialista', $forf['note']);
    }

    public function testScenarioDoesNotChangeRealData(): void
    {
        $uid = $this->user('Scenario', 'scenario-prev@example.test');
        Household::ensure($uid);
        $accountId = Account::create([
            'user_id' => $uid,
            'name' => 'Banca',
            'type' => 'checking',
            'currency' => 'EUR',
            'opening_balance' => 800,
        ]);
        $beforeTx = (int) Database::fetch('SELECT COUNT(*) AS c FROM transactions')['c'];
        $beforeDeadlines = (int) Database::fetch('SELECT COUNT(*) AS c FROM deadlines')['c'];
        $beforeDocs = (int) Database::fetch('SELECT COUNT(*) AS c FROM commercial_docs')['c'];
        $scenarioId = ForecastStore::createScenario($uid, 'Meno cassa');
        ForecastStore::addScenarioItem($uid, $scenarioId, [
            'kind' => 'add_out',
            'title' => 'Uscita ipotetica',
            'amount' => '50',
            'on_date' => '2027-01-04',
            'cadence' => 'once',
        ]);
        $snap = CashForecast::snapshot($uid, [
            'as_of' => '2027-01-01',
            'horizon' => 30,
            'account_ids' => [$accountId],
            'scenario_id' => $scenarioId,
        ]);
        $this->assertSame('800.00', $this->balanceOn($snap['series'], '2027-01-04'));
        $this->assertSame('750.00', $this->balanceOn($snap['scenario_series'], '2027-01-04'));
        $this->assertSame($beforeTx, (int) Database::fetch('SELECT COUNT(*) AS c FROM transactions')['c']);
        $this->assertSame($beforeDeadlines, (int) Database::fetch('SELECT COUNT(*) AS c FROM deadlines')['c']);
        $this->assertSame($beforeDocs, (int) Database::fetch('SELECT COUNT(*) AS c FROM commercial_docs')['c']);
        $this->assertSame('800.00', number_format(Account::balance($accountId, $uid, '2027-01-01'), 2, '.', ''));
    }

    public function testJobMarginFromReportsHoursAndMaterials(): void
    {
        $uid = $this->user('Margine', 'margine-prev@example.test');
        $hid = Household::ensure($uid);
        ForecastStore::saveSettings($uid, [
            'default_hourly_cost' => '20',
            'margin_threshold' => '100',
        ]);
        ForecastStore::saveHourlyRate($uid, 'Operaio', '25');
        ForecastStore::saveMaterialCost($uid, 'Cavo', '2');
        $jobId = Job::create([
            'user_id' => $uid,
            'household_id' => $hid,
            'customer_name' => 'Cliente Sette',
            'site_address' => 'Via Roma',
            'status' => 'in_corso',
            'shared_with_family' => 1,
        ]);
        WorkReport::create([
            'user_id' => $uid,
            'report_date' => '2026-12-10',
            'job_number' => 'CO-1',
            'job_id' => $jobId,
            'client_name' => 'Cliente Sette',
            'work_description' => 'Posa',
            'personnel_json' => WorkReport::encodeJsonList([
                ['role' => 'Operaio', 'count' => '1', 'hours' => '4'],
            ]),
            'materials_json' => WorkReport::encodeJsonList([
                ['description' => 'Cavo', 'quantity' => '10'],
            ]),
            'equipment_json' => '[]',
            'subcontractors_json' => '[]',
            'shared_with_family' => 1,
        ]);
        Transaction::create([
            'user_id' => $uid,
            'account_id' => Account::create([
                'user_id' => $uid,
                'name' => 'Banca',
                'type' => 'checking',
                'currency' => 'EUR',
                'opening_balance' => 0,
            ]),
            'type' => 'expense',
            'amount' => 30,
            'description' => 'Noleggio CO-1',
            'job_id' => $jobId,
            'occurred_on' => '2026-12-11',
        ]);
        CommercialDoc::create([
            'user_id' => $uid,
            'household_id' => $hid,
            'kind' => 'quote',
            'number' => 'P-1',
            'doc_date' => '2026-12-01',
            'customer_name' => 'Cliente Sette',
            'status' => 'confermato',
            'total_amount' => 400,
            'lines_json' => '[]',
            'job_id' => $jobId,
            'shared_with_family' => 1,
        ]);

        $jobs = CashForecast::jobMargins($uid, $hid, [$uid], ['id' => $uid], ForecastStore::settings($uid));
        $this->assertNotSame([], $jobs);
        $job = null;
        foreach ($jobs as $row) {
            if ((string) $row['key'] === 'job-' . $jobId) {
                $job = $row;
                break;
            }
        }
        $this->assertNotNull($job);
        $this->assertSame('100.00', $job['labor']);
        $this->assertSame('20.00', $job['materials']);
        $this->assertSame('30.00', $job['expenses']);
        $this->assertSame('150.00', $job['cost']);
        $this->assertSame('250.00', $job['expected_margin']);
        $this->assertSame('commesse', $job['source']);
    }

    public function testCompanyIsolationAndFinancePermission(): void
    {
        $a = $this->user('Azienda A', 'iso-a-prev@example.test');
        $b = $this->user('Azienda B', 'iso-b-prev@example.test');
        Household::ensure($a);
        Household::ensure($b);
        $accA = Account::create([
            'user_id' => $a,
            'name' => 'A',
            'type' => 'checking',
            'currency' => 'EUR',
            'opening_balance' => 100,
        ]);
        Account::create([
            'user_id' => $b,
            'name' => 'B',
            'type' => 'checking',
            'currency' => 'EUR',
            'opening_balance' => 9999,
        ]);
        $this->invoice($b, '2026/099', 'Cliente B', '2027-01-09', '500.00', '2026-12-01');
        $snapA = CashForecast::snapshot($a, [
            'as_of' => '2027-01-01',
            'horizon' => 30,
            'account_ids' => [$accA],
        ]);
        $this->assertSame('100.00', $snapA['opening']);
        foreach ($snapA['items'] as $item) {
            $this->assertStringNotContainsString('2026/099', (string) $item['title']);
        }

        $guest = $this->user('Ospite', 'iso-guest-prev@example.test');
        Household::ensure($guest);
        $invite = Household::invite($a, 'iso-guest-prev@example.test');
        Household::acceptToken($guest, $invite['token']);
        HouseholdPerson::syncFromMembers($a);
        $hid = Household::ensure($a);
        HouseholdRole::ensureDefaults($hid);
        $collab = null;
        foreach (HouseholdRole::listed($hid) as $role) {
            if (($role['code'] ?? '') === 'collaboratore') {
                $collab = $role;
                break;
            }
        }
        $this->assertNotNull($collab);
        $perms = HouseholdAccess::defaultPermissions(true);
        $perms['transactions'] = ['view' => false, 'edit' => false];
        $perms['invoices'] = ['view' => false, 'edit' => false];
        $perms['ledgers'] = ['view' => false, 'edit' => false];
        $perms['deadlines'] = ['view' => false, 'edit' => false];
        HouseholdRole::updateRole((int) $collab['id'], $hid, [
            'name' => (string) $collab['name'],
            'code' => (string) $collab['code'],
            'description' => '',
            'is_active' => 1,
            'sort_order' => (int) $collab['sort_order'],
            'permissions' => $perms,
        ]);
        $this->assertFalse(CashForecast::canSeeFinances($guest, User::find($guest)));
        $this->assertTrue(CashForecast::canSeeFinances($a, User::find($a)));
    }

    /** @param list<array{date:string,balance:string}> $series */
    private function balanceOn(array $series, string $date): string
    {
        foreach ($series as $row) {
            if ($row['date'] === $date) {
                return $row['balance'];
            }
        }
        $this->fail('Data assente nella serie: ' . $date);
    }

    /** @return array<string, mixed> */
    private function invoice(
        int $userId,
        string $number,
        string $customer,
        string $due,
        string $total,
        string $docDate,
        string $net = '',
        string $vat = '22'
    ): array {
        $hid = Household::ensure($userId);
        $net = $net !== '' ? $net : $total;
        $id = CommercialDoc::create([
            'user_id' => $userId,
            'household_id' => $hid,
            'kind' => 'invoice',
            'invoice_type' => 'fiscale',
            'number' => $number,
            'doc_date' => $docDate,
            'customer_name' => $customer,
            'status' => 'emessa',
            'issued_at' => $docDate . ' 10:00:00',
            'document_type' => 'TD01',
            'payment_due_on' => $due,
            'total_amount' => (float) $total,
            'lines_json' => CommercialDoc::encodeLines([
                ['description' => 'Lavoro', 'qty' => 1, 'price' => $net, 'vat' => $vat],
            ]),
            'shared_with_family' => 1,
            'collection_status' => 'da_incassare',
        ]);

        return CommercialDoc::findOwned($id, $userId);
    }

    /** @param array<string, mixed> $doc */
    private function collect(int $userId, array $doc, int $accountId, string $amount, string $date): void
    {
        InvoiceCollections::collect($doc, $userId, $accountId, $amount, $date);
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
