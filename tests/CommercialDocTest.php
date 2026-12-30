<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database;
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
        $this->assertStringContainsString('commercial-pair', $html);
        $this->assertStringContainsString('Visibile in stampa', $html);
        $this->assertStringContainsString('name="notes_print_visible"', $html);
        $this->assertStringContainsString('Fatturazione elettronica', $html);
        $this->assertSame(2, substr_count($html, 'commercial-fold-toggle'));
        $css = (string) file_get_contents(dirname(__DIR__) . '/public/assets/css/app.css');
        $this->assertStringContainsString('.commercial-fold-toggle > summary::after', $css);
        $this->assertStringContainsString('.commercial-fold-toggle[open] > summary::after', $css);
        $this->assertStringContainsString('cursor: pointer', $css);
        $this->assertStringContainsString('Allega PDF al documento elettronico', $html);
        $this->assertStringContainsString('Pubblica Amministrazione', $html);
        $this->assertStringContainsString('placeholder="000000"', $html);
        $this->assertStringContainsString('name="pec"', $html);
        $this->assertStringContainsString('Non specificata', $html);
        $this->assertStringContainsString('Non specificato', $html);
        $this->assertStringContainsString('name="payment_method"', $html);
        $this->assertStringContainsString('name="iban"', $html);
        $this->assertStringContainsString('2.1.1 TipoDocumento', $html);
        $this->assertStringContainsString('TD01', $html);
        $this->assertStringContainsString('Modifica attributi avanzati', $html);
        $this->assertStringContainsString('Contributi e ritenute', $html);
        $this->assertStringContainsString('name="pension_fund_percent"', $html);
        $this->assertStringContainsString('name="withholding_percent"', $html);
        $this->assertStringNotContainsString(' style=', $html);
        $this->assertMatchesRegularExpression('/name="notes_print_visible" value="1"[^>]*checked/', $html);
    }

    public function testQuoteFormKeepsOwnFieldsWithoutInvoiceExtras(): void
    {
        $kind = 'quote';
        $basePath = '/app/preventivi';
        $doc = null;
        $invoiceType = '';
        $suggestedNumber = 'PR/2026/001';
        $suggestedFiscal = '';
        $suggestedProforma = '';
        $lines = [['description' => '', 'unit' => 'Pz', 'qty' => '1', 'price' => '', 'vat' => '22']];
        $warehouseEnabled = false;
        $warehouseProducts = [];
        ob_start();
        require dirname(__DIR__) . '/views/app/commercial-doc-form.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('commercial-pair', $html);
        $this->assertStringContainsString('name="customer_address"', $html);
        $this->assertStringNotContainsString('Fatturazione elettronica', $html);
        $this->assertStringNotContainsString('Visibile in stampa', $html);
        $this->assertStringNotContainsString('Contributi e ritenute', $html);
        $this->assertStringNotContainsString('Tipo fattura', $html);
    }

    public function testSavedInvoiceKeepsNotesVisibleAndStoresExtrasWithoutChangingTotals(): void
    {
        $userId = $this->user('Extras', 'extras-invoice@example.test');
        $hid = Household::ensure($userId);
        $legacyId = CommercialDoc::create($this->doc($userId, $hid, 'fiscale', 'FT/2026/010', '2026-12-01', 'Nota storica'));
        $legacy = CommercialDoc::findOwned($legacyId, $userId);
        $this->assertTrue(CommercialDoc::notesVisibleInPrint($legacy));
        $this->assertSame(100.0, (float) $legacy['total_amount']);

        $id = CommercialDoc::create(array_merge(
            $this->doc($userId, $hid, 'fiscale', 'FT/2026/011', '2026-12-02', 'Nota da nascondere'),
            CommercialDoc::invoiceExtrasFrom([
                'notes_print_visible' => 0,
                'einvoice_attach_pdf' => 1,
                'einvoice_pa' => 1,
                'recipient_code' => 'ABC123',
                'pec' => 'cliente@pec.example',
                'vat_collectability' => 'S',
                'issued_following' => 'ordine',
                'payment_method' => 'Contanti',
                'bank_name' => 'Banca Test',
                'iban' => 'IT60X0542811101000000123456',
                'beneficiary_name' => 'Acme Srl',
                'document_type' => 'TD01',
                'extra_attributes' => 'Rif. interno 12',
                'pension_fund_percent' => 4,
                'withholding_percent' => 20,
            ])
        ));
        $saved = CommercialDoc::findOwned($id, $userId);
        $this->assertFalse(CommercialDoc::notesVisibleInPrint($saved));
        $this->assertSame(1, (int) $saved['einvoice_attach_pdf']);
        $this->assertSame(1, (int) $saved['einvoice_pa']);
        $this->assertSame('ABC123', $saved['recipient_code']);
        $this->assertSame('cliente@pec.example', $saved['pec']);
        $this->assertSame('S', $saved['vat_collectability']);
        $this->assertSame('ordine', $saved['issued_following']);
        $this->assertSame('Contanti', $saved['payment_method']);
        $this->assertSame('IT60X0542811101000000123456', $saved['iban']);
        $this->assertSame('TD01', $saved['document_type']);
        $this->assertSame('Rif. interno 12', $saved['extra_attributes']);
        $this->assertEquals(4.0, (float) $saved['pension_fund_percent']);
        $this->assertEquals(20.0, (float) $saved['withholding_percent']);
        $this->assertSame(100.0, (float) $saved['total_amount']);
        $this->assertSame(100.0, (float) $legacy['total_amount']);

        $kind = 'invoice';
        $doc = $saved;
        $lines = CommercialDoc::decodeLines($saved['lines_json'] ?? '[]');
        ob_start();
        require dirname(__DIR__) . '/views/app/commercial-doc-print.php';
        $printHidden = (string) ob_get_clean();
        $this->assertStringNotContainsString('Nota da nascondere', $printHidden);
        $this->assertStringNotContainsString('>Note</h2>', $printHidden);
        $this->assertStringContainsString('Pagamento', $printHidden);
        $this->assertStringContainsString('IT60X0542811101000000123456', $printHidden);
        $this->assertStringContainsString('Anteprima di stampa', $printHidden);
        $this->assertStringContainsString('data-print-orientation', $printHidden);

        $doc = $legacy;
        $lines = CommercialDoc::decodeLines($legacy['lines_json'] ?? '[]');
        ob_start();
        require dirname(__DIR__) . '/views/app/commercial-doc-print.php';
        $printLegacy = (string) ob_get_clean();
        $this->assertStringContainsString('Nota storica', $printLegacy);
        $this->assertStringContainsString('>Note</h2>', $printLegacy);

        Household::updateFiscalProfile($userId, [
            'fiscal_name' => 'Extras Srl',
            'vat_number' => '01234567897',
            'tax_code' => '01234567897',
            'tax_regime' => 'RF01',
            'fiscal_address' => 'Via Milano 2',
            'fiscal_cap' => '20100',
            'fiscal_city' => 'Milano',
            'fiscal_province' => 'MI',
            'fiscal_country' => 'IT',
        ]);
        CommercialDoc::updateById($id, [
            'customer_vat' => '09876543217',
            'customer_street' => 'Via Roma 1',
            'customer_cap' => '00100',
            'customer_city' => 'Roma',
            'customer_province' => 'RM',
            'customer_country' => 'IT',
            'customer_subject_type' => 'pa',
            'recipient_code' => 'ABC123',
            'withholding_type' => 'RT01',
            'withholding_reason' => 'A',
            'pension_fund_type' => 'TC22',
            'payment_method' => 'Contanti',
        ]);
        $saved = CommercialDoc::findOwned($id, $userId);
        $xml = InvoiceXmlExporter::build($saved, $userId);
        $this->assertStringContainsString('<CodiceDestinatario>ABC123</CodiceDestinatario>', $xml);
        $this->assertStringContainsString('<TipoDocumento>TD01</TipoDocumento>', $xml);
        $this->assertStringContainsString('<EsigibilitaIVA>S</EsigibilitaIVA>', $xml);
        $this->assertStringContainsString('<IBAN>IT60X0542811101000000123456</IBAN>', $xml);
        $this->assertStringNotContainsString('00000000000', $xml);
        $valid = \App\Services\FatturaPaValidator::validate($xml);
        $this->assertTrue($valid['ok'], implode(' ', $valid['errors']));
    }

    public function testMigrationAddsInvoiceColumnsWithoutRewritingTotals(): void
    {
        $userId = $this->user('Migr', 'migr-invoice@example.test');
        $hid = Household::ensure($userId);
        $id = CommercialDoc::create($this->doc($userId, $hid, 'fiscale', 'FT/2026/020'));
        $before = CommercialDoc::findOwned($id, $userId);
        Database::execute('DELETE FROM schema_migrations WHERE version >= 57');
        Database::migrate();
        $after = CommercialDoc::findOwned($id, $userId);
        $this->assertSame((float) $before['total_amount'], (float) $after['total_amount']);
        $this->assertTrue(CommercialDoc::notesVisibleInPrint($after));
        $this->assertEquals(0.0, (float) ($after['pension_fund_percent'] ?? 0));
        $this->assertEquals(0.0, (float) ($after['withholding_percent'] ?? 0));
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
        $this->assertStringContainsString('Nuova fattura', $html);
        $this->assertStringNotContainsString('> Nuovo</a>', $html);
        $this->assertStringContainsString('title="Condividi"', $html);
        $this->assertStringContainsString('aria-label="Condividi"', $html);
        $this->assertStringContainsString('class="share-menu"', $html);
        $this->assertStringContainsString('data-share-pdf="email"', $html);
        $this->assertStringContainsString('data-share-pdf="whatsapp"', $html);
        $this->assertStringContainsString('data-share-url="/app/fatture/9?stampa=1"', $html);
        $this->assertStringContainsString('Email', $html);
        $this->assertStringContainsString('WhatsApp', $html);
        $this->assertStringContainsString('title="Visualizza"', $html);
        $this->assertStringContainsString('data-record-url="/app/fatture/9/dettaglio"', $html);
        $this->assertStringContainsString('title="Stampa"', $html);
        $this->assertStringContainsString('Stampa', $html);
        $this->assertStringContainsString('data-email-doc', $html);
        $this->assertStringContainsString('data-print-sheet', $html);
        $this->assertStringContainsString('doc-card', $html);
        $this->assertStringContainsString('Scadenzario clienti', $html);
        $this->assertStringNotContainsString('Fatture fornitori', $html);
        $this->assertStringNotContainsString('/app/fatture-fornitori', $html);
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
