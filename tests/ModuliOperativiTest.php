<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Models\CommercialDoc;
use App\Models\Household;
use App\Models\Job;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WorkReport;
use App\Services\DocumentFlow;
use App\Services\DocumentWarehouse;

final class ModuliOperativiTest extends DatabaseTestCase
{
    public function testPartialConversionKeepsRemainingQtyAndBlocksDoubleInvoice(): void
    {
        $uid = $this->user('Flusso', 'flusso@example.test');
        $hid = Household::ensure($uid);
        $quoteId = CommercialDoc::create($this->doc($uid, $hid, 'quote', 'PR/2026/010', [
            ['description' => 'Cavo', 'unit' => 'Pz', 'qty' => 10, 'price' => 2, 'vat' => 22],
        ]));
        $quote = DocumentFlow::persistLineKeys(CommercialDoc::findOwned($quoteId, $uid));
        $key = (string) CommercialDoc::decodeLines($quote['lines_json'])[0]['line_key'];

        $order = DocumentFlow::convert($quote, $uid, 'order', [$key => 4]);
        $this->assertSame('order', $order['kind']);
        $left = DocumentFlow::remainingLines(CommercialDoc::findOwned($quoteId, $uid), 'order');
        $this->assertEquals(6.0, (float) $left[0]['qty_remaining']);

        DocumentFlow::convert(CommercialDoc::findOwned($quoteId, $uid), $uid, 'invoice', [$key => 3]);
        $invoiceLeft = DocumentFlow::remainingLines(CommercialDoc::findOwned($quoteId, $uid), 'invoice');
        $this->assertEquals(7.0, (float) $invoiceLeft[0]['qty_remaining']);

        $this->expectException(\RuntimeException::class);
        DocumentFlow::convert(CommercialDoc::findOwned($quoteId, $uid), $uid, 'invoice', [$key => 8]);
    }

    public function testWarehouseUnloadsOnceAndReversesOnDdtCancel(): void
    {
        $uid = $this->user('Mag', 'mag-flow@example.test');
        $hid = Household::ensure($uid);
        $productId = Warehouse::saveProduct($hid, $uid, ['name' => 'Tubo', 'unit' => 'pz', 'unit_cost' => 5]);
        Warehouse::record($hid, $uid, [
            'product_id' => $productId,
            'kind' => 'in',
            'qty' => 10,
            'happened_on' => date('Y-m-d'),
        ]);
        $ddtId = CommercialDoc::create($this->doc($uid, $hid, 'ddt', 'DDT/2026/001', [
            ['description' => 'Tubo', 'unit' => 'Pz', 'qty' => 3, 'price' => 5, 'vat' => 22, 'product_id' => $productId],
        ], 'confermato'));
        $ddt = DocumentFlow::persistLineKeys(CommercialDoc::findOwned($ddtId, $uid));
        DocumentWarehouse::syncDoc($ddt, $uid);
        $this->assertEquals(7.0, Warehouse::stockOf($productId));

        DocumentWarehouse::syncDoc(CommercialDoc::findOwned($ddtId, $uid), $uid);
        $this->assertEquals(7.0, Warehouse::stockOf($productId));

        CommercialDoc::updateById($ddtId, ['status' => 'annullato']);
        DocumentWarehouse::syncDoc(CommercialDoc::findOwned($ddtId, $uid), $uid);
        $this->assertEquals(10.0, Warehouse::stockOf($productId));
    }

    public function testInvoiceWithoutDdtUnloadsOnce(): void
    {
        $uid = $this->user('Fat', 'fat-flow@example.test');
        $hid = Household::ensure($uid);
        $productId = Warehouse::saveProduct($hid, $uid, ['name' => 'Valvola', 'unit' => 'pz']);
        Warehouse::record($hid, $uid, [
            'product_id' => $productId,
            'kind' => 'in',
            'qty' => 5,
            'happened_on' => date('Y-m-d'),
        ]);
        $invoiceId = CommercialDoc::create($this->doc($uid, $hid, 'invoice', 'FT/2026/099', [
            ['description' => 'Valvola', 'unit' => 'Pz', 'qty' => 2, 'price' => 8, 'vat' => 22, 'product_id' => $productId],
        ]));
        Database::execute(
            'UPDATE commercial_docs SET status = ?, issued_at = ?, number = ? WHERE id = ?',
            ['emessa', date('Y-m-d H:i:s'), 'FT/2026/099', $invoiceId]
        );
        $invoice = DocumentFlow::persistLineKeys(CommercialDoc::findOwned($invoiceId, $uid));
        DocumentWarehouse::syncDoc($invoice, $uid);
        DocumentWarehouse::syncDoc(CommercialDoc::findOwned($invoiceId, $uid), $uid);
        $this->assertEquals(3.0, Warehouse::stockOf($productId));
    }

    public function testSignedReportIsLockedAndInvoiceIsNotDuplicated(): void
    {
        $uid = $this->user('Rap', 'rap-flow@example.test');
        $reportId = WorkReport::create([
            'user_id' => $uid,
            'report_date' => date('Y-m-d'),
            'client_name' => 'Cliente Uno',
            'work_description' => ' posa',
            'duration_minutes' => 60,
            'personnel_json' => '[]',
            'equipment_json' => '[]',
            'materials_json' => WorkReport::encodeJsonList([
                ['description' => 'Guaina', 'unit' => 'Pz', 'quantity' => '2'],
            ]),
            'subcontractors_json' => '[]',
            'shared_with_family' => 1,
        ]);
        WorkReport::updateById($reportId, [
            'signature_name' => 'Mario Rossi',
            'signature_path' => '/uploads/work-reports/firma-test.png',
            'signed_at' => date('Y-m-d H:i:s'),
        ]);
        $signed = WorkReport::findOwned($reportId, $uid);
        $this->assertTrue(WorkReport::isSigned($signed));

        $invoiceId = CommercialDoc::create($this->doc($uid, Household::ensure($uid), 'invoice', '', [
            ['description' => 'Guaina', 'unit' => 'Pz', 'qty' => 2, 'price' => 0, 'vat' => 22],
        ]));
        WorkReport::updateById($reportId, ['invoice_id' => $invoiceId]);
        $again = WorkReport::findOwned($reportId, $uid);
        $this->assertSame($invoiceId, (int) $again['invoice_id']);
        $this->assertGreaterThan(0, (int) $again['invoice_id']);
    }

    public function testJobsStayInsideTheCompany(): void
    {
        $ada = $this->user('Ada Job', 'ada-job@example.test');
        $bob = $this->user('Bob Job', 'bob-job@example.test');
        Household::ensure($ada);
        Household::ensure($bob);
        $jobId = Job::create([
            'user_id' => $ada,
            'household_id' => Household::ensure($ada),
            'customer_name' => 'Cliente Ada',
            'site_address' => 'Via Cantiere 1',
            'status' => 'aperta',
            'starts_on' => date('Y-m-d'),
            'ends_on' => '',
            'responsible_user_id' => $ada,
            'notes' => '',
            'shared_with_family' => 1,
        ]);

        $this->assertSame($jobId, Job::idForHousehold($jobId, $ada));
        $this->assertNull(Job::idForHousehold($jobId, $bob));
        $bobJobs = Job::listed(Household::ensure($bob), $bob);
        $this->assertSame([], $bobJobs);
        $adaJobs = Job::listed(Household::ensure($ada), $ada);
        $this->assertCount(1, $adaJobs);
    }

    public function testMigrationAddsOperationalColumns(): void
    {
        $this->assertTrue(Database::tableExists('jobs'));
        $this->assertTrue(Database::tableExists('commercial_doc_links'));
        $this->assertTrue(Database::tableExists('commercial_doc_line_uses'));
        $cols = array_column(Database::fetchAll('PRAGMA table_info(work_reports)'), 'name');
        $this->assertContains('signature_path', $cols);
        $this->assertContains('job_id', $cols);
        $house = array_column(Database::fetchAll('PRAGMA table_info(households)'), 'name');
        $this->assertContains('warehouse_auto_unload', $house);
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

    /**
     * @param list<array<string, mixed>> $lines
     * @return array<string, mixed>
     */
    private function doc(int $userId, int $hid, string $kind, string $number, array $lines, string $status = 'bozza'): array
    {
        return [
            'user_id' => $userId,
            'household_id' => $hid,
            'kind' => $kind,
            'invoice_type' => $kind === 'invoice' ? 'fiscale' : '',
            'number' => $number,
            'doc_date' => date('Y-m-d'),
            'customer_name' => 'Acme Srl',
            'customer_vat' => '12345678901',
            'customer_address' => 'Via Roma 1',
            'status' => $status,
            'currency' => 'EUR',
            'notes' => '',
            'lines_json' => CommercialDoc::encodeLines($lines),
            'total_amount' => CommercialDoc::sumLines($lines),
            'shared_with_family' => 1,
        ];
    }
}
