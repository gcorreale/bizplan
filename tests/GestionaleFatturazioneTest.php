<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Models\Account;
use App\Models\CommercialDoc;
use App\Models\Household;
use App\Models\User;
use App\Services\FatturaPaValidator;
use App\Services\InvoiceCalculator;
use App\Services\InvoiceCollections;
use App\Services\InvoiceIssuer;
use App\Services\InvoiceXmlExporter;
use App\Services\Trash;

final class GestionaleFatturazioneTest extends DatabaseTestCase
{
    public function testDecimalCalculationsWithDiscountAndTwoRates(): void
    {
        $calc = InvoiceCalculator::compute([
            'lines_json' => CommercialDoc::encodeLines([
                ['description' => 'Posa', 'qty' => '2', 'price' => '50', 'vat' => '22', 'discount_percent' => '10'],
                ['description' => 'Materiale', 'qty' => '1', 'price' => '100', 'vat' => '10'],
            ]),
            'pension_fund_percent' => '0',
            'withholding_percent' => '0',
        ], ['tax_regime' => 'RF01']);

        $this->assertSame('190.00', $calc['net']);
        $this->assertSame('29.80', $calc['vat']);
        $this->assertSame('219.80', $calc['document_total']);
        $this->assertCount(2, $calc['summaries']);
    }

    public function testXmlOrdinaryForfettarioAndCreditNoteValidateAgainstXsd(): void
    {
        $userId = $this->user('Fisc', 'fisc-xml@example.test');
        $this->fillCompany($userId, 'RF01');
        $ordinario = $this->issuedReady($userId, 'TD01', '22');
        $xml = InvoiceXmlExporter::build($ordinario, $userId);
        $valid = FatturaPaValidator::validate($xml);
        $this->assertTrue($valid['ok'], implode(' ', $valid['errors']));
        $this->assertStringContainsString('FPR12', $xml);
        $this->assertStringNotContainsString('00000000000', $xml);
        $this->assertDoesNotMatchRegularExpression('/<CAP>00000<\/CAP>/', $xml);

        Household::updateFiscalProfile($userId, ['tax_regime' => 'RF19']);
        $forf = $this->issuedReady($userId, 'TD01', '0');
        $xmlForf = InvoiceXmlExporter::build($forf, $userId);
        $validForf = FatturaPaValidator::validate($xmlForf);
        $this->assertTrue($validForf['ok'], implode(' ', $validForf['errors']));
        $this->assertStringContainsString('<RegimeFiscale>RF19</RegimeFiscale>', $xmlForf);
        $this->assertStringContainsString('<Natura>N2.2</Natura>', $xmlForf);

        Household::updateFiscalProfile($userId, ['tax_regime' => 'RF01']);
        $credit = $ordinario;
        $credit['document_type'] = 'TD04';
        $credit['related_invoice_number'] = (string) $ordinario['number'];
        $credit['related_invoice_date'] = (string) $ordinario['doc_date'];
        $credit['number'] = '2026/099';
        $xmlNc = InvoiceXmlExporter::build($credit, $userId);
        $validNc = FatturaPaValidator::validate($xmlNc);
        $this->assertTrue($validNc['ok'], implode(' ', $validNc['errors']));
        $this->assertStringContainsString('<TipoDocumento>TD04</TipoDocumento>', $xmlNc);
        $this->assertStringContainsString('<DatiFattureCollegate>', $xmlNc);
    }

    public function testMissingDataListedInItalianBeforeIssue(): void
    {
        $userId = $this->user('Miss', 'miss-xml@example.test');
        Household::ensure($userId);
        $hid = Household::ensure($userId);
        $id = CommercialDoc::create($this->draft($userId, $hid));
        $doc = CommercialDoc::findOwned($id, $userId);
        $missing = InvoiceXmlExporter::missingFields($doc, $userId);
        $this->assertNotSame([], $missing);
        $this->assertTrue((bool) preg_grep('/Partita IVA dell’azienda/', $missing));
        $this->expectException(\RuntimeException::class);
        InvoiceIssuer::issue($doc, $userId);
    }

    public function testIssueAssignsProgressiveNumberAndLocksInvoice(): void
    {
        $userId = $this->user('Lock', 'lock-inv@example.test');
        $this->fillCompany($userId, 'RF01');
        $hid = Household::ensure($userId);
        $id = CommercialDoc::create($this->completeDraft($userId, $hid));
        $draft = CommercialDoc::findOwned($id, $userId);
        $this->assertSame('', (string) $draft['number']);
        $issued = InvoiceIssuer::issue($draft, $userId);
        $this->assertNotSame('', (string) $issued['number']);
        $this->assertTrue(CommercialDoc::isLocked($issued));
        $this->expectException(\RuntimeException::class);
        CommercialDoc::updateById($id, ['notes' => 'tentativo']);
    }

    public function testTrashAndServerRefuseIssuedInvoice(): void
    {
        $userId = $this->user('Trash', 'trash-inv@example.test');
        $this->fillCompany($userId, 'RF01');
        $hid = Household::ensure($userId);
        $id = CommercialDoc::create($this->completeDraft($userId, $hid));
        $issued = InvoiceIssuer::issue(CommercialDoc::findOwned($id, $userId), $userId);
        $this->expectException(\RuntimeException::class);
        Trash::discardCommercialDoc($issued, $userId);
    }

    public function testConcurrentNumberingIsUnique(): void
    {
        $userId = $this->user('Race', 'race-inv@example.test');
        $this->fillCompany($userId, 'RF01');
        $hid = Household::ensure($userId);
        $ids = [];
        for ($i = 0; $i < 2; $i++) {
            $ids[] = CommercialDoc::create($this->completeDraft($userId, $hid));
        }
        $script = sys_get_temp_dir() . '/bizplan-issue-race.php';
        file_put_contents($script, <<<'PHP'
<?php
require $argv[1] . '/tests/bootstrap.php';
$root = new ReflectionProperty(App\Core\App::class, 'root');
$root->setValue(null, $argv[1]);
$env = new ReflectionProperty(App\Core\Env::class, 'items');
$env->setValue(null, [
    'DB_CONNECTION' => 'sqlite',
    'DB_DATABASE' => 'database/testing.sqlite',
    'APP_ENV' => 'testing',
    'APP_KEY' => 'test-key',
]);
App\Core\Database::migrate();
$doc = App\Models\CommercialDoc::find((int) $argv[2]);
$issued = App\Services\InvoiceIssuer::issue($doc, (int) $argv[3]);
echo $issued['number'];
PHP);
        $root = dirname(__DIR__);
        $procs = [];
        foreach ($ids as $id) {
            $cmd = 'php ' . escapeshellarg($script) . ' ' . escapeshellarg($root) . ' ' . (int) $id . ' ' . (int) $userId;
            $procs[] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            $procPipes[] = $pipes;
        }
        $numbers = [];
        foreach ($procs as $i => $proc) {
            $numbers[] = trim((string) stream_get_contents($procPipes[$i][1]));
            $err = stream_get_contents($procPipes[$i][2]);
            proc_close($proc);
            $this->assertSame('', trim((string) $err), $err);
        }
        $this->assertCount(2, array_unique($numbers));
        $this->assertNotContains('', $numbers);
    }

    public function testPartialCollectionUpdatesStatusAndCreatesIncome(): void
    {
        $userId = $this->user('Cash', 'cash-inv@example.test');
        $this->fillCompany($userId, 'RF01');
        $hid = Household::ensure($userId);
        $accountId = Account::create([
            'user_id' => $userId,
            'name' => 'Cassa',
            'type' => 'cash',
            'currency' => 'EUR',
            'opening_balance' => 0,
            'balance_adjustment' => 0,
            'is_archived' => 0,
        ]);
        $id = CommercialDoc::create($this->completeDraft($userId, $hid));
        $issued = InvoiceIssuer::issue(CommercialDoc::findOwned($id, $userId), $userId);
        InvoiceCollections::collect($issued, $userId, $accountId, '50.00', '2026-12-30');
        $fresh = CommercialDoc::findOwned($id, $userId);
        $this->assertSame('parziale', $fresh['collection_status']);
        $this->assertSame('50.00', InvoiceCollections::collectedAmount($id));
        $tx = Database::fetch('SELECT * FROM transactions WHERE commercial_doc_id = ?', [$id]);
        $this->assertNotNull($tx);
        $this->assertSame('income', $tx['type']);
        $this->expectException(\RuntimeException::class);
        InvoiceCollections::collect($fresh, $userId, $accountId, '50.00', '2026-12-30');
    }

    public function testCompanyIsolationOnFindAccessible(): void
    {
        $a = $this->user('Alpha', 'alpha-inv@example.test');
        $b = $this->user('Beta', 'beta-inv@example.test');
        Household::ensure($a);
        Household::ensure($b);
        $hid = Household::ensure($a);
        $id = CommercialDoc::create($this->draft($a, $hid));
        $this->expectException(\Throwable::class);
        CommercialDoc::findAccessible($id, $b, 'invoices');
    }

    public function testSdiRejectKeepsNumberAndDate(): void
    {
        $userId = $this->user('Sdi', 'sdi-inv@example.test');
        $this->fillCompany($userId, 'RF01');
        $hid = Household::ensure($userId);
        $id = CommercialDoc::create($this->completeDraft($userId, $hid));
        $issued = InvoiceIssuer::issue(CommercialDoc::findOwned($id, $userId), $userId);
        InvoiceIssuer::markRejected($issued, $userId);
        $open = CommercialDoc::findOwned($id, $userId);
        $this->assertFalse(CommercialDoc::isLocked($open));
        CommercialDoc::updateById($id, ['notes' => 'corretta', 'number' => $open['number'], 'doc_date' => $open['doc_date']]);
        $again = InvoiceIssuer::issue(CommercialDoc::findOwned($id, $userId), $userId);
        $this->assertSame($issued['number'], $again['number']);
        $this->assertSame($issued['doc_date'], $again['doc_date']);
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

    private function fillCompany(int $userId, string $regime): void
    {
        Household::ensure($userId);
        Household::updateFiscalProfile($userId, [
            'fiscal_name' => 'Artigiani Srl',
            'vat_number' => '01234567897',
            'tax_code' => '01234567897',
            'tax_regime' => $regime,
            'fiscal_address' => 'Via Officina 8',
            'fiscal_cap' => '20100',
            'fiscal_city' => 'Milano',
            'fiscal_province' => 'MI',
            'fiscal_country' => 'IT',
            'invoice_seq_start' => 1,
        ]);
    }

    /** @return array<string, mixed> */
    private function draft(int $userId, int $hid): array
    {
        $lines = [['description' => 'Intervento', 'unit' => 'Pz', 'qty' => 1, 'price' => 100, 'vat' => 22]];

        return [
            'user_id' => $userId,
            'household_id' => $hid,
            'kind' => 'invoice',
            'invoice_type' => 'fiscale',
            'number' => '',
            'doc_date' => '2026-12-30',
            'customer_name' => 'Cliente Srl',
            'customer_vat' => '09876543217',
            'customer_address' => 'Via Roma 1',
            'status' => 'bozza',
            'currency' => 'EUR',
            'notes' => '',
            'lines_json' => CommercialDoc::encodeLines($lines),
            'total_amount' => 100,
            'shared_with_family' => 1,
        ];
    }

    /** @return array<string, mixed> */
    private function completeDraft(int $userId, int $hid): array
    {
        return array_merge($this->draft($userId, $hid), CommercialDoc::invoiceExtrasFrom([
            'customer_street' => 'Via Roma',
            'customer_street_number' => '1',
            'customer_cap' => '00100',
            'customer_city' => 'Roma',
            'customer_province' => 'RM',
            'customer_country' => 'IT',
            'customer_subject_type' => 'company',
            'recipient_code' => '0000000',
            'payment_method' => 'Bonifico',
            'payment_due_on' => '2027-01-30',
            'document_type' => 'TD01',
        ]));
    }

    /** @return array<string, mixed> */
    private function issuedReady(int $userId, string $type, string $vat): array
    {
        $hid = Household::ensure($userId);
        $lines = [['description' => 'Intervento', 'unit' => 'Pz', 'qty' => 1, 'price' => 100, 'vat' => $vat, 'natura' => $vat === '0' ? 'N2.2' : '', 'riferimento_normativo' => $vat === '0' ? 'Art. 1 L. 190/2014' : '']];
        $row = array_merge($this->completeDraft($userId, $hid), [
            'number' => '2026/001',
            'document_type' => $type,
            'lines_json' => CommercialDoc::encodeLines($lines),
            'issued_at' => '2026-12-30 10:00:00',
            'status' => 'emessa',
        ]);

        return $row;
    }
}
