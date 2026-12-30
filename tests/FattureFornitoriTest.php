<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Models\Account;
use App\Models\Household;
use App\Models\Transaction;
use App\Models\User;
use App\Services\FatturaPaReader;
use App\Services\Sdi\SdiConfig;
use App\Services\Sdi\SdiService;
use App\Services\SupplierInvoiceArchive;
use App\Services\SupplierInvoiceImporter;
use App\Services\SupplierInvoicePayments;

final class FattureFornitoriTest extends DatabaseTestCase
{
    public function testMigrationKeepsReceivedInvoicesAndVisitIp(): void
    {
        $this->assertTrue(Database::columnExists('visits', 'ip'));
        $userId = $this->company('Keep', 'keep-ff@example.test', '01234567897');
        $hid = Household::ensure($userId);
        Database::insert(
            'INSERT INTO sdi_received_invoices (household_id, environment, uuid, supplier_name, supplier_vat, invoice_number, invoice_date, total_amount, xml_body, payload_json, contact_id, deadline_id, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$hid, 'sandbox', 'keep-uuid', 'Fornitore Spa', '05555555550', 'F-KEEP', '2026-12-01', '122.00', $this->xml('01234567897', '05555555550', 'F-KEEP'), '', null, null, date('Y-m-d H:i:s')]
        );
        Database::migrate();
        Database::ensureSupplierInvoices();
        $row = Database::fetch('SELECT * FROM sdi_received_invoices WHERE uuid = ?', ['keep-uuid']);
        $this->assertNotNull($row);
        $this->assertSame('F-KEEP', $row['invoice_number']);
        $this->assertTrue(Database::columnExists('sdi_received_invoices', 'origin'));
        $this->assertTrue(Database::tableExists('supplier_invoice_payments'));
        $version = Database::fetch('SELECT MAX(version) AS v FROM schema_migrations');
        $this->assertSame(68, (int) ($version['v'] ?? 0));
    }

    public function testXmlImportReadsLinesAndRejectsExternalEntities(): void
    {
        $userId = $this->company('Xml', 'xml-ff@example.test', '01234567897');
        $hid = Household::ensure($userId);
        $xml = $this->xml('01234567897', '05555555550', 'F-XML', true);
        $parsed = FatturaPaReader::parseFirst($xml);
        $this->assertSame('F-XML', $parsed['number']);
        $this->assertSame('100.00', $parsed['taxable']);
        $this->assertSame('22.00', $parsed['vat']);
        $saved = SupplierInvoiceArchive::save($hid, $userId, [
            'origin' => 'xml',
            'document_type' => $parsed['document_type'],
            'invoice_number' => $parsed['number'],
            'invoice_date' => $parsed['date'],
            'supplier_name' => $parsed['supplier_name'],
            'supplier_vat' => $parsed['supplier_vat'],
            'recipient_vat' => $parsed['recipient_vat'],
            'lines' => $parsed['lines'],
            'summaries' => $parsed['summaries'],
            'installments' => $parsed['installments'],
            'taxable' => $parsed['taxable'],
            'vat' => $parsed['vat'],
            'total' => $parsed['total'],
            'xml_body' => $xml,
            'create_supplier' => true,
        ]);
        $this->assertTrue($saved['created']);
        $row = SupplierInvoiceArchive::owned($saved['id'], $hid);
        $this->assertSame('xml', $row['origin']);
        $this->assertNotEmpty($row['lines']);
        $this->expectException(\RuntimeException::class);
        FatturaPaReader::parseFirst('<!DOCTYPE foo [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><a>&xxe;</a>');
    }

    public function testP7mImportExtractsInvoice(): void
    {
        $userId = $this->company('P7m', 'p7m-ff@example.test', '01234567897');
        $xml = $this->xml('01234567897', '05555555550', 'F-P7M', true);
        $p7m = $this->signP7m($xml);
        $docs = SupplierInvoiceImporter::extractXmlDocuments('fattura.xml.p7m', $p7m);
        $this->assertNotSame('', $docs[0]['xml']);
        $parsed = FatturaPaReader::parseFirst($docs[0]['xml']);
        $this->assertSame('F-P7M', $parsed['number']);
        $tmp = tempnam(sys_get_temp_dir(), 'p7m');
        file_put_contents($tmp, $p7m);
        $preview = SupplierInvoiceImporter::preview($userId, [[
            'name' => 'fattura.xml.p7m',
            'tmp' => $tmp,
            'size' => strlen($p7m),
            'error' => UPLOAD_ERR_OK,
        ]]);
        $this->assertTrue($preview['items'][0]['ok']);
        $results = SupplierInvoiceImporter::confirm($userId, $preview);
        $this->assertNotEmpty($results[0]['id']);
        $row = SupplierInvoiceArchive::owned((int) $results[0]['id'], Household::ensure($userId));
        $this->assertSame('xml', $row['origin']);
        $this->assertSame('F-P7M', $row['invoice_number']);
        @unlink($tmp);
    }

    public function testManualEntryUsesDecimalTotals(): void
    {
        $userId = $this->company('Man', 'man-ff@example.test', '01234567897');
        $hid = Household::ensure($userId);
        $computed = FatturaPaReader::computeLines([
            ['description' => 'Cavo', 'qty' => '2', 'price' => '10.50', 'vat' => '22'],
            ['description' => 'Posa', 'qty' => '1', 'price' => '50', 'vat' => '10'],
        ]);
        $this->assertSame('71.00', $computed['taxable']);
        $this->assertSame('9.62', $computed['vat']);
        $this->assertSame('80.62', $computed['total']);
        $saved = SupplierInvoiceArchive::save($hid, $userId, [
            'origin' => 'manuale',
            'document_type' => 'TD01',
            'invoice_number' => 'M-1',
            'invoice_date' => '2026-12-10',
            'supplier_name' => 'Fornitore Manuale',
            'supplier_vat' => '05555555550',
            'create_supplier' => true,
            'lines' => $computed['lines'],
            'summaries' => $computed['summaries'],
            'installments' => [['due_on' => '2026-12-31', 'amount' => $computed['total']]],
            'taxable' => $computed['taxable'],
            'vat' => $computed['vat'],
            'total' => $computed['total'],
        ]);
        $row = SupplierInvoiceArchive::owned($saved['id'], $hid);
        $this->assertSame('manuale', $row['origin']);
        $this->assertSame('80.62', $row['total_amount']);
        $this->assertGreaterThan(0, (int) $row['deadline_id']);
    }

    public function testDuplicatesAcrossOriginsAndMergeKeepsPayments(): void
    {
        $userId = $this->company('Dup', 'dup-ff@example.test', '01234567897');
        $hid = Household::ensure($userId);
        $manual = SupplierInvoiceArchive::save($hid, $userId, [
            'origin' => 'manuale',
            'document_type' => 'TD01',
            'invoice_number' => 'DUP-1',
            'invoice_date' => '2026-12-01',
            'supplier_name' => 'Fornitore Spa',
            'supplier_vat' => '05555555550',
            'create_supplier' => true,
            'lines' => FatturaPaReader::computeLines([['description' => 'Manuale', 'qty' => '1', 'price' => '100', 'vat' => '22']])['lines'],
            'total' => '122.00',
            'taxable' => '100.00',
            'vat' => '22.00',
            'category_id' => 0,
        ]);
        $accountId = Account::create(['user_id' => $userId, 'name' => 'Cassa', 'type' => 'cash', 'currency' => 'EUR', 'opening_balance' => 0]);
        $invoice = SupplierInvoiceArchive::owned($manual['id'], $hid);
        SupplierInvoicePayments::pay($invoice, $userId, $accountId, '20.00', '2026-12-15');
        $xml = $this->xml('01234567897', '05555555550', 'DUP-1', true);
        $parsed = FatturaPaReader::parseFirst($xml);
        $incoming = SupplierInvoiceArchive::save($hid, $userId, [
            'origin' => 'xml',
            'document_type' => $parsed['document_type'],
            'invoice_number' => $parsed['number'],
            'invoice_date' => $parsed['date'],
            'supplier_name' => $parsed['supplier_name'],
            'supplier_vat' => $parsed['supplier_vat'],
            'lines' => $parsed['lines'],
            'total' => $parsed['total'],
            'xml_body' => $xml,
            'create_supplier' => true,
        ]);
        $this->assertTrue($incoming['created']);
        $this->assertSame($manual['id'], $incoming['duplicate_of']);
        SupplierInvoiceArchive::merge($manual['id'], $incoming['id'], $hid, $userId);
        $merged = SupplierInvoiceArchive::owned($manual['id'], $hid);
        $this->assertSame('xml', $merged['origin']);
        $this->assertSame('20.00', $merged['paid_amount']);
        $this->assertNull(SupplierInvoiceArchive::owned($incoming['id'], $hid));
        $again = SupplierInvoiceArchive::save($hid, $userId, [
            'origin' => 'xml',
            'document_type' => 'TD01',
            'invoice_number' => 'DUP-1',
            'invoice_date' => '2026-12-01',
            'supplier_vat' => '05555555550',
            'supplier_name' => 'Fornitore Spa',
            'total' => '122.00',
            'create_supplier' => true,
        ]);
        $this->assertFalse($again['created']);
    }

    public function testCreditNoteDoesNotCreatePaymentDeadline(): void
    {
        $userId = $this->company('Nc', 'nc-ff@example.test', '01234567897');
        $hid = Household::ensure($userId);
        $xml = $this->xml('01234567897', '05555555550', 'NC-1', true, 'TD04');
        $parsed = FatturaPaReader::parseFirst($xml);
        $this->assertSame('TD04', $parsed['document_type']);
        $saved = SupplierInvoiceArchive::save($hid, $userId, [
            'origin' => 'xml',
            'document_type' => 'TD04',
            'invoice_number' => $parsed['number'],
            'invoice_date' => $parsed['date'],
            'supplier_name' => $parsed['supplier_name'],
            'supplier_vat' => $parsed['supplier_vat'],
            'lines' => $parsed['lines'],
            'total' => $parsed['total'],
            'xml_body' => $xml,
            'create_supplier' => true,
        ]);
        $row = SupplierInvoiceArchive::owned($saved['id'], $hid);
        $this->assertSame('nota_credito', $row['payment_status']);
        $deadlines = Database::fetchAll('SELECT id FROM deadlines WHERE supplier_invoice_id = ?', [$saved['id']]);
        $this->assertSame([], $deadlines);
    }

    public function testPartialPaymentCreatesExpenseAndUpdatesStatus(): void
    {
        $userId = $this->company('Pay', 'pay-ff@example.test', '01234567897');
        $hid = Household::ensure($userId);
        $computed = FatturaPaReader::computeLines([['description' => 'Servizio', 'qty' => '1', 'price' => '100', 'vat' => '22']]);
        $saved = SupplierInvoiceArchive::save($hid, $userId, [
            'origin' => 'manuale',
            'document_type' => 'TD01',
            'invoice_number' => 'P-1',
            'invoice_date' => '2026-12-01',
            'supplier_name' => 'Fornitore Spa',
            'supplier_vat' => '05555555550',
            'create_supplier' => true,
            'lines' => $computed['lines'],
            'total' => $computed['total'],
            'taxable' => $computed['taxable'],
            'vat' => $computed['vat'],
        ]);
        $accountId = Account::create(['user_id' => $userId, 'name' => 'Banca', 'type' => 'bank', 'currency' => 'EUR', 'opening_balance' => 0]);
        $invoice = SupplierInvoiceArchive::owned($saved['id'], $hid);
        SupplierInvoicePayments::pay($invoice, $userId, $accountId, '50.00', '2026-12-20');
        $fresh = SupplierInvoiceArchive::owned($saved['id'], $hid);
        $this->assertSame('parziale', $fresh['payment_status']);
        $this->assertSame('50.00', $fresh['paid_amount']);
        $this->assertSame('72.00', $fresh['remaining_amount']);
        $tx = Database::fetch('SELECT * FROM transactions WHERE supplier_invoice_id = ?', [$saved['id']]);
        $this->assertNotNull($tx);
        $this->assertSame('expense', $tx['type']);
        $this->assertSame(50.0, (float) $tx['amount']);
    }

    public function testWorksWithOpenApiOff(): void
    {
        $this->assertFalse(SdiConfig::enabled());
        $userId = $this->company('Off', 'off-ff@example.test', '01234567897');
        $hid = Household::ensure($userId);
        $saved = SupplierInvoiceArchive::save($hid, $userId, [
            'origin' => 'manuale',
            'invoice_number' => 'OFF-1',
            'invoice_date' => '2026-12-02',
            'supplier_name' => 'Fornitore Off',
            'supplier_vat' => '05555555550',
            'create_supplier' => true,
            'lines' => FatturaPaReader::computeLines([['description' => 'Voce', 'qty' => '1', 'price' => '10', 'vat' => '22']])['lines'],
            'total' => '12.20',
        ]);
        $this->assertTrue($saved['created']);
        $this->assertCount(1, SupplierInvoiceArchive::listed($hid));
        $layout = (string) file_get_contents(dirname(__DIR__) . '/views/layouts/app.php');
        $catalog = (string) file_get_contents(dirname(__DIR__) . '/app/Services/AppMenu.php');
        $invoices = strpos($catalog, "'invoices', '/app/fatture'");
        $supplier = strpos($catalog, "'supplier_invoices', '/app/fatture-fornitori', 'Fatture fornitori'");
        $this->assertNotFalse($invoices);
        $this->assertNotFalse($supplier);
        $this->assertGreaterThan($invoices, $supplier);
        $this->assertStringContainsString('AppMenu::visibleItems', $layout);
        $this->assertStringContainsString('/app/fatture-fornitori', $catalog);
    }

    public function testCompanyIsolation(): void
    {
        $a = $this->company('IsoA', 'isoa-ff@example.test', '01234567897');
        $b = $this->company('IsoB', 'isob-ff@example.test', '09876543217');
        $hidA = Household::ensure($a);
        $hidB = Household::ensure($b);
        $saved = SupplierInvoiceArchive::save($hidA, $a, [
            'origin' => 'manuale',
            'invoice_number' => 'ISO-1',
            'invoice_date' => '2026-12-03',
            'supplier_name' => 'Fornitore A',
            'supplier_vat' => '05555555550',
            'create_supplier' => true,
            'lines' => FatturaPaReader::computeLines([['description' => 'Voce', 'qty' => '1', 'price' => '10', 'vat' => '22']])['lines'],
            'total' => '12.20',
        ]);
        $this->assertNotNull(SupplierInvoiceArchive::owned($saved['id'], $hidA));
        $this->assertNull(SupplierInvoiceArchive::owned($saved['id'], $hidB));
        $this->assertCount(0, SupplierInvoiceArchive::listed($hidB));
        $this->assertNull(SdiService::receivedOwned($saved['id'], $hidB));
    }

    private function company(string $name, string $email, string $vat): int
    {
        $userId = User::create([
            'name' => $name,
            'email' => $email,
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        Household::ensure($userId);
        Household::updateFiscalProfile($userId, [
            'fiscal_name' => $name . ' Srl',
            'vat_number' => $vat,
            'tax_code' => $vat,
            'tax_regime' => 'RF01',
            'fiscal_address' => 'Via Officina 8',
            'fiscal_cap' => '20100',
            'fiscal_city' => 'Milano',
            'fiscal_province' => 'MI',
            'fiscal_country' => 'IT',
        ]);

        return $userId;
    }

    private function xml(string $recipientVat, string $supplierVat, string $number, bool $withLines = false, string $type = 'TD01'): string
    {
        $lines = $withLines ? <<<XML
    <DettaglioLinee>
      <NumeroLinea>1</NumeroLinea>
      <Descrizione>Materiale</Descrizione>
      <Quantita>1.00</Quantita>
      <PrezzoUnitario>100.00</PrezzoUnitario>
      <PrezzoTotale>100.00</PrezzoTotale>
      <AliquotaIVA>22.00</AliquotaIVA>
    </DettaglioLinee>
    <DatiRiepilogo>
      <AliquotaIVA>22.00</AliquotaIVA>
      <ImponibileImporto>100.00</ImponibileImporto>
      <Imposta>22.00</Imposta>
    </DatiRiepilogo>
XML : '';

        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<p:FatturaElettronica versione="FPR12" xmlns:p="http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.2">
  <FatturaElettronicaHeader>
    <DatiTrasmissione>
      <IdTrasmittente><IdPaese>IT</IdPaese><IdCodice>{$supplierVat}</IdCodice></IdTrasmittente>
      <ProgressivoInvio>00001</ProgressivoInvio>
      <FormatoTrasmissione>FPR12</FormatoTrasmissione>
      <CodiceDestinatario>JKKZDGR</CodiceDestinatario>
    </DatiTrasmissione>
    <CedentePrestatore>
      <DatiAnagrafici>
        <IdFiscaleIVA><IdPaese>IT</IdPaese><IdCodice>{$supplierVat}</IdCodice></IdFiscaleIVA>
        <Anagrafica><Denominazione>Fornitore Spa</Denominazione></Anagrafica>
        <RegimeFiscale>RF01</RegimeFiscale>
      </DatiAnagrafici>
      <Sede><Indirizzo>Via Po</Indirizzo><CAP>20100</CAP><Comune>Milano</Comune><Provincia>MI</Provincia><Nazione>IT</Nazione></Sede>
    </CedentePrestatore>
    <CessionarioCommittente>
      <DatiAnagrafici>
        <IdFiscaleIVA><IdPaese>IT</IdPaese><IdCodice>{$recipientVat}</IdCodice></IdFiscaleIVA>
        <Anagrafica><Denominazione>Cliente</Denominazione></Anagrafica>
      </DatiAnagrafici>
      <Sede><Indirizzo>Via Roma</Indirizzo><CAP>00100</CAP><Comune>Roma</Comune><Provincia>RM</Provincia><Nazione>IT</Nazione></Sede>
    </CessionarioCommittente>
  </FatturaElettronicaHeader>
  <FatturaElettronicaBody>
    <DatiGenerali>
      <DatiGeneraliDocumento>
        <TipoDocumento>{$type}</TipoDocumento>
        <Divisa>EUR</Divisa>
        <Data>2026-12-01</Data>
        <Numero>{$number}</Numero>
        <ImportoTotaleDocumento>122.00</ImportoTotaleDocumento>
      </DatiGeneraliDocumento>
    </DatiGenerali>
    <DatiBeniServizi>
{$lines}
    </DatiBeniServizi>
    <DatiPagamento>
      <CondizioniPagamento>TP02</CondizioniPagamento>
      <DettaglioPagamento>
        <ModalitaPagamento>MP05</ModalitaPagamento>
        <DataScadenzaPagamento>2026-12-31</DataScadenzaPagamento>
        <ImportoPagamento>122.00</ImportoPagamento>
      </DettaglioPagamento>
    </DatiPagamento>
  </FatturaElettronicaBody>
</p:FatturaElettronica>
XML;
    }

    private function signP7m(string $xml): string
    {
        $dir = sys_get_temp_dir() . '/ff-p7m-' . bin2hex(random_bytes(4));
        mkdir($dir, 0700, true);
        $key = $dir . '/key.pem';
        $cert = $dir . '/cert.pem';
        $in = $dir . '/in.xml';
        $out = $dir . '/out.p7m';
        file_put_contents($in, $xml);
        $cmd = 'openssl req -x509 -newkey rsa:2048 -keyout ' . escapeshellarg($key) . ' -out ' . escapeshellarg($cert)
            . ' -days 1 -nodes -subj /CN=bizplan-test >/dev/null 2>&1 && openssl cms -sign -binary -in ' . escapeshellarg($in)
            . ' -out ' . escapeshellarg($out) . ' -outform DER -nodetach -inkey ' . escapeshellarg($key)
            . ' -signer ' . escapeshellarg($cert);
        exec($cmd, $unused, $code);
        $this->assertSame(0, $code);
        $bytes = (string) file_get_contents($out);
        foreach (glob($dir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($dir);

        return $bytes;
    }
}
