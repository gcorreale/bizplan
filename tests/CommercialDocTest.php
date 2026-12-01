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

    public function testTotalsIncludeVat(): void
    {
        $totals = CommercialDoc::totals([
            ['qty' => 2, 'price' => 50, 'vat' => 22],
            ['qty' => 1, 'price' => 100, 'vat' => 10],
        ]);
        $this->assertSame(200.0, $totals['net']);
        $this->assertSame(32.0, $totals['vat']);
        $this->assertSame(232.0, $totals['gross']);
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
        $this->assertStringContainsString('Saldo fattura proforma n. PF/2026/007 del 15/11/2026', (string) $created['notes']);
    }

    public function testConvertQuoteToInvoice(): void
    {
        $userId = $this->user('Quote', 'quote-invoice@example.test');
        $hid = Household::ensure($userId);
        $quoteId = CommercialDoc::create([
            ...$this->doc($userId, $hid, 'fiscale', 'PR/2026/003', '2026-10-01'),
            'kind' => 'quote',
            'invoice_type' => '',
            'number' => 'PR/2026/003',
        ]);
        $quote = CommercialDoc::findOwned($quoteId, $userId);
        $created = CommercialDoc::convertQuoteToInvoice($quote, $userId);
        $this->assertSame('invoice', $created['kind']);
        $this->assertSame('fiscale', $created['invoice_type']);
        $this->assertStringContainsString('Da preventivo n. PR/2026/003 del 01/10/2026', (string) $created['notes']);
        $this->assertSame('Acme Srl', $created['customer_name']);
    }

    public function testFormShowsUnitsVatAndTotals(): void
    {
        $kind = 'invoice';
        $basePath = '/app/fatture';
        $doc = null;
        $invoiceType = 'fiscale';
        $suggestedNumber = 'FT/2026/001';
        $suggestedFiscal = 'FT/2026/001';
        $suggestedProforma = 'PF/2026/001';
        $lines = [['description' => '', 'unit' => 'Pz', 'qty' => '1', 'price' => '', 'vat' => '22']];
        $warehouseEnabled = false;
        $warehouseProducts = [];
        $authUser = ['name' => 'Ada'];
        ob_start();
        require dirname(__DIR__) . '/views/app/commercial-doc-form.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('name="line_unit[]"', $html);
        $this->assertStringContainsString('<option value="Pz"', $html);
        $this->assertStringContainsString('<option value="Lt"', $html);
        $this->assertStringContainsString('name="line_vat[]"', $html);
        $this->assertStringContainsString('data-line-total', $html);
        $this->assertStringContainsString('Totale ivato', $html);
        $this->assertStringContainsString('commercial-line-desc', $html);
    }

    public function testListShowsViewPrintEmailActions(): void
    {
        $kind = 'invoice';
        $basePath = '/app/fatture';
        $items = [[
            'id' => 9,
            'user_id' => 1,
            'kind' => 'invoice',
            'invoice_type' => 'fiscale',
            'number' => 'FT/2026/001',
            'doc_date' => '2026-12-01',
            'customer_name' => 'Acme',
            'status' => 'bozza',
            'currency' => 'EUR',
            'lines_json' => CommercialDoc::encodeLines([['description' => 'X', 'unit' => 'Pz', 'qty' => 1, 'price' => 10, 'vat' => 22]]),
            'total_amount' => 10,
            'owner_name' => 'Ada',
        ]];
        $q = '';
        $statusFilter = '';
        $invoiceTypeFilter = '';
        $from = '';
        $to = '';
        $perPage = 25;
        $page = 1;
        $totalPages = 1;
        $totalRows = 1;
        $currentUserId = 1;
        $canEdit = true;
        $printUrl = '/app/fatture?stampa=1';
        ob_start();
        require dirname(__DIR__) . '/views/app/commercial-docs.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Visualizza', $html);
        $this->assertStringContainsString('Stampa', $html);
        $this->assertStringContainsString('data-email-doc', $html);
        $this->assertStringContainsString('data-print-sheet', $html);
        $this->assertStringContainsString('doc-card', $html);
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
            'unit' => 'Pz',
            'qty' => 2,
            'price' => 50,
            'vat' => 22,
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
