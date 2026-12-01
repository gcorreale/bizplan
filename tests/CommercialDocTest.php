<?php

declare(strict_types=1);

namespace Tests;

use App\Models\CommercialDoc;
use App\Models\Household;
use App\Models\User;
use App\Services\InvoiceXmlExporter;

final class CommercialDocTest extends DatabaseTestCase
{
    public function testInvoiceNumberingDiffersByType(): void
    {
        $userId = $this->user();
        $hid = Household::ensure($userId);
        $this->assertSame('FT/' . date('Y') . '/001', CommercialDoc::nextNumber($hid, 'invoice', 'fiscale'));
        $this->assertSame('PF/' . date('Y') . '/001', CommercialDoc::nextNumber($hid, 'invoice', 'proforma'));

        CommercialDoc::create($this->doc($userId, $hid, 'proforma', 'PF/' . date('Y') . '/001'));
        CommercialDoc::create($this->doc($userId, $hid, 'fiscale', 'FT/' . date('Y') . '/001'));

        $this->assertSame('FT/' . date('Y') . '/002', CommercialDoc::nextNumber($hid, 'invoice', 'fiscale'));
        $this->assertSame('PF/' . date('Y') . '/002', CommercialDoc::nextNumber($hid, 'invoice', 'proforma'));
    }

    public function testConvertProformaCreatesFiscalWithSaldoNote(): void
    {
        $userId = $this->user('Carlo', 'carlo-invoice@example.test');
        $hid = Household::ensure($userId);
        $proId = CommercialDoc::create($this->doc(
            $userId,
            $hid,
            'proforma',
            'PF/2026/007',
            '2026-11-15',
            'Nota interna'
        ));
        $pro = CommercialDoc::findOwned($proId, $userId);
        $created = CommercialDoc::convertProformaToFiscal($pro, $userId);

        $this->assertSame('fiscale', $created['invoice_type']);
        $this->assertSame('invoice', $created['kind']);
        $this->assertStringStartsWith('FT/', (string) $created['number']);
        $this->assertSame('Acme Srl', $created['customer_name']);
        $this->assertStringContainsString('Nota interna', (string) $created['notes']);
        $this->assertStringContainsString('Saldo fattura proforma n. PF/2026/007 del 15/11/2026', (string) $created['notes']);
        $this->assertSame($pro['lines_json'], $created['lines_json']);
        $this->assertSame((float) $pro['total_amount'], (float) $created['total_amount']);
    }

    public function testFiscalXmlExportContainsCustomerAndLines(): void
    {
        $userId = $this->user('Eva', 'eva-invoice@example.test');
        $hid = Household::ensure($userId);
        Household::updateBranding($userId, ['name' => 'BizPlan Demo', 'company_email' => 'admin@example.test']);
        $id = CommercialDoc::create($this->doc($userId, $hid, 'fiscale', 'FT/2026/010', '2026-12-01'));
        $doc = CommercialDoc::findOwned($id, $userId);
        $xml = InvoiceXmlExporter::build($doc, $userId);

        $this->assertStringContainsString('FatturaElettronica', $xml);
        $this->assertStringContainsString('FT/2026/010', $xml);
        $this->assertStringContainsString('Acme Srl', $xml);
        $this->assertStringContainsString('Consulenza', $xml);
        $this->assertStringContainsString('BizPlan Demo', $xml);
        $this->assertSame('IT_fattura_FT_2026_010.xml', InvoiceXmlExporter::filename($doc));
    }

    public function testFormShowsInvoiceTypeAndWideDescription(): void
    {
        $kind = 'invoice';
        $basePath = '/app/fatture';
        $doc = null;
        $invoiceType = 'proforma';
        $suggestedNumber = 'PF/2026/001';
        $suggestedFiscal = 'FT/2026/001';
        $suggestedProforma = 'PF/2026/001';
        $lines = [['description' => '', 'unit' => 'n', 'qty' => '1', 'price' => '']];
        $authUser = ['name' => 'Ada'];
        ob_start();
        require dirname(__DIR__) . '/views/app/commercial-doc-form.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('name="invoice_type"', $html);
        $this->assertStringContainsString('Pro forma', $html);
        $this->assertStringContainsString('Fattura fiscale', $html);
        $this->assertStringContainsString('commercial-line-row', $html);
        $this->assertStringContainsString('commercial-line-desc', $html);
        $this->assertStringContainsString('PF/2026/001', $html);
    }

    private function user(string $name = 'Ada', string $email = 'ada-invoice@example.test'): int
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
    }

    /** @return array<string, mixed> */
    private function doc(
        int $userId,
        int $hid,
        string $invoiceType,
        string $number,
        string $date = '2026-12-01',
        string $notes = ''
    ): array {
        $lines = [[
            'description' => 'Consulenza',
            'unit' => 'h',
            'qty' => 2,
            'price' => 50,
        ]];

        return [
            'user_id' => $userId,
            'household_id' => $hid,
            'kind' => 'invoice',
            'invoice_type' => $invoiceType,
            'number' => $number,
            'doc_date' => $date,
            'customer_name' => 'Acme Srl',
            'customer_vat' => '12345678901',
            'customer_address' => 'Via Roma 1',
            'status' => 'bozza',
            'currency' => 'EUR',
            'notes' => $notes,
            'lines_json' => CommercialDoc::encodeLines($lines),
            'total_amount' => CommercialDoc::sumLines($lines),
            'shared_with_family' => 1,
        ];
    }
}
