<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Core\Settings;
use App\Models\CommercialDoc;
use App\Models\Household;
use App\Models\User;
use App\Services\InvoiceIssuer;
use App\Services\InvoiceXmlExporter;
use App\Services\Sdi\SdiConfig;
use App\Services\Sdi\SdiOpenApiClient;
use App\Services\Sdi\SdiService;
use App\Services\Sdi\SdiTransmitterFactory;
use App\Services\SecretBox;

final class SdiOpenApiTest extends DatabaseTestCase
{
    private FakeSdiTransport $http;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::hydrate();
        SdiConfig::ensureDefaults();
        $this->http = new FakeSdiTransport();
        SdiOpenApiClient::setTransport($this->http);
    }

    protected function tearDown(): void
    {
        SdiOpenApiClient::setTransport(null);
        parent::tearDown();
    }

    public function testMigrationCreatesSdiTablesWithoutDroppingInvoices(): void
    {
        $this->assertTrue(Database::tableExists('sdi_companies'));
        $this->assertTrue(Database::tableExists('sdi_transmissions'));
        $this->assertTrue(Database::tableExists('sdi_received_invoices'));
        $this->assertTrue(Database::tableExists('commercial_docs'));
        $version = Database::fetch('SELECT MAX(version) AS v FROM schema_migrations');
        $this->assertSame(67, (int) ($version['v'] ?? 0));
        Database::migrate();
        $this->assertTrue(Database::tableExists('sdi_usage'));
    }

    public function testServiceOffMakesNoOpenApiCallsAndKeepsManualTransmitter(): void
    {
        $this->assertFalse(SdiConfig::enabled());
        $userId = $this->readyCompany('Off', 'off-sdi@example.test', '01234567897');
        $issued = $this->issueInvoice($userId);
        $xml = InvoiceXmlExporter::build($issued, $userId);
        $result = SdiTransmitterFactory::make()->transmit($issued, $xml);
        $this->assertFalse($result['ok']);
        $this->assertSame([], $this->http->calls);
        $verify = SdiOpenApiClient::verifyConnection();
        $this->assertFalse($verify['ok']);
        $this->assertSame([], $this->http->calls);
    }

    public function testInvalidTokenFailsVerificationWithoutLeakingSecret(): void
    {
        $this->storeToken('sandbox', 'tok_invalid_secret_9876');
        $this->http->enqueue(401, ['success' => false, 'message' => 'unauthorized', 'error' => 401]);
        $result = SdiOpenApiClient::verifyConnection('sandbox');
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('Token non valido', $result['message']);
        $this->assertStringNotContainsString('tok_invalid_secret_9876', $result['message']);
        $this->assertFalse($this->http->calledProduction());
        $this->assertStringContainsString('test.sdi.openapi.it', $this->http->calls[0]['url']);
    }

    public function testTokensAreEncryptedAndLastFourOnly(): void
    {
        $plain = 'live_token_value_4242';
        $enc = SecretBox::encrypt($plain);
        $this->assertTrue(SecretBox::isEncrypted($enc));
        $this->assertStringNotContainsString($plain, $enc);
        $this->assertSame($plain, SecretBox::decrypt($enc));
        Settings::put('sdi_token_sandbox_enc', $enc);
        Settings::hydrate();
        $this->assertSame('4242', SdiConfig::tokenLast4('sandbox'));
        $stored = (string) Database::fetch('SELECT setting_value FROM settings WHERE setting_key = ?', ['sdi_token_sandbox_enc'])['setting_value'];
        $this->assertStringNotContainsString($plain, $stored);
        $this->assertTrue(SecretBox::isEncrypted($stored));
    }

    public function testDuplicateSendIsBlockedAfterSuccessAndAfterTimeout(): void
    {
        [$userId, $hid] = $this->enableReadyCompany('Dup', 'dup-sdi@example.test', '01234567897');
        $issued = $this->issueInvoice($userId);
        $xml = InvoiceXmlExporter::build($issued, $userId);
        $this->http->enqueue(200, ['success' => true, 'data' => ['uuid' => '11111111-1111-1111-1111-111111111111']]);
        $first = SdiService::sendIssuedInvoice($issued, $xml, $userId);
        $this->assertTrue($first['ok'], $first['message']);
        $second = SdiService::sendIssuedInvoice($issued, $xml, $userId);
        $this->assertFalse($second['ok']);
        $this->assertStringContainsString('già stata inviata', $second['message']);
        $posts = array_values(array_filter($this->http->calls, static fn (array $c): bool => $c['method'] === 'POST' && str_contains($c['url'], '/invoices')));
        $this->assertCount(1, $posts);

        $issued2 = $this->issueInvoice($userId);
        $xml2 = InvoiceXmlExporter::build($issued2, $userId);
        $this->http->enqueueTimeout();
        $this->http->enqueue(200, ['success' => true, 'data' => [['uuid' => '22222222-2222-2222-2222-222222222222']]]);
        $this->http->enqueue(200, ['success' => true, 'data' => ['uuid' => '22222222-2222-2222-2222-222222222222', 'marking' => 'SENT']]);
        $this->http->enqueue(200, ['success' => true, 'data' => []]);
        $timeout = SdiService::sendIssuedInvoice($issued2, $xml2, $userId);
        $this->assertTrue($timeout['ok'] || str_contains($timeout['message'], 'Timeout') || str_contains($timeout['message'], 'già'));
        $again = SdiService::sendIssuedInvoice($issued2, $xml2, $userId);
        $this->assertFalse($again['ok']);
        $postCount = 0;
        foreach ($this->http->calls as $call) {
            if ($call['method'] === 'POST' && str_contains($call['url'], '/invoices') && str_contains($call['body'], '<')) {
                $postCount++;
            }
        }
        $this->assertSame(2, $postCount);
        $this->assertFalse($this->http->calledProduction());
        unset($hid);
    }

    public function testRejectNotificationStoresReasonAndUnlocksCorrection(): void
    {
        [$userId] = $this->enableReadyCompany('Rej', 'rej-sdi@example.test', '01234567897');
        $issued = $this->issueInvoice($userId);
        $xml = InvoiceXmlExporter::build($issued, $userId);
        $uuid = '33333333-3333-3333-3333-333333333333';
        $this->http->enqueue(200, ['success' => true, 'data' => ['uuid' => $uuid]]);
        $this->assertTrue(SdiService::sendIssuedInvoice($issued, $xml, $userId)['ok']);
        $secret = SdiConfig::callbackSecret();
        $payload = [
            'event' => 'customer-notification',
            'data' => [
                'notification' => [
                    'invoice_uuid' => $uuid,
                    'type' => 'NS',
                    'message' => [
                        'lista_errori' => [
                            'errore' => ['codice' => '00404', 'descrizione' => 'Fattura duplicata'],
                        ],
                    ],
                ],
            ],
        ];
        $cb = SdiService::handleCallback('Bearer ' . $secret, $payload);
        $this->assertTrue($cb['ok']);
        $fresh = CommercialDoc::find((int) $issued['id']);
        $this->assertSame('scartata', (string) ($fresh['sdi_status'] ?? ''));
        $this->assertFalse(CommercialDoc::isLocked($fresh ?? []));
        $tx = SdiService::transmissionsForDoc((int) $issued['id'], (int) $issued['household_id']);
        $this->assertStringContainsString('00404', (string) ($tx[0]['reject_reason'] ?? ''));
    }

    public function testUnauthenticAndRepeatedCallbacks(): void
    {
        [$userId] = $this->enableReadyCompany('Cb', 'cb-sdi@example.test', '01234567897');
        $issued = $this->issueInvoice($userId);
        $xml = InvoiceXmlExporter::build($issued, $userId);
        $uuid = '44444444-4444-4444-4444-444444444444';
        $this->http->enqueue(200, ['success' => true, 'data' => ['uuid' => $uuid]]);
        SdiService::sendIssuedInvoice($issued, $xml, $userId);
        $bad = SdiService::handleCallback('Bearer wrong-secret', [
            'event' => 'customer-notification',
            'data' => ['notification' => ['invoice_uuid' => $uuid, 'type' => 'RC']],
        ]);
        $this->assertFalse($bad['ok']);
        $this->assertSame(401, $bad['status']);
        $secret = SdiConfig::callbackSecret();
        $payload = [
            'event' => 'customer-notification',
            'data' => ['notification' => ['invoice_uuid' => $uuid, 'type' => 'RC']],
        ];
        $one = SdiService::handleCallback('Bearer ' . $secret, $payload);
        $two = SdiService::handleCallback('Bearer ' . $secret, $payload);
        $this->assertTrue($one['ok']);
        $this->assertTrue($two['ok']);
        $this->assertSame('già elaborato', $two['message']);
        $rows = Database::fetchAll('SELECT id FROM sdi_callback_events');
        $this->assertCount(1, $rows);
    }

    public function testReceivedInvoiceDuplicatesAreIgnoredAndCompaniesStayIsolated(): void
    {
        [$userA, $hidA] = $this->enableReadyCompany('IsoA', 'iso-a@example.test', '01234567897');
        [$userB, $hidB] = $this->enableReadyCompany('IsoB', 'iso-b@example.test', '09876543217');
        $xml = $this->supplierXml('01234567897', '05555555550', 'F-100');
        $this->http->enqueue(200, ['success' => true, 'data' => []]);
        // download uses raw body; Fake returns JSON by default. Queue a raw XML response.
        $this->http->queue[] = ['status' => 200, 'body' => $xml, 'error' => '', 'timeout' => false];
        SdiService::importSupplierInvoice([
            'invoice' => [
                'uuid' => '55555555-5555-5555-5555-555555555555',
                'recipient' => ['businessVatNumberCode' => '01234567897'],
            ],
        ], 'sandbox');
        $this->http->queue[] = ['status' => 200, 'body' => $xml, 'error' => '', 'timeout' => false];
        SdiService::importSupplierInvoice([
            'invoice' => [
                'uuid' => '55555555-5555-5555-5555-555555555555',
                'recipient' => ['businessVatNumberCode' => '01234567897'],
            ],
        ], 'sandbox');
        $this->assertCount(1, SdiService::receivedForHousehold($hidA));
        $this->assertCount(0, SdiService::receivedForHousehold($hidB));
        $row = SdiService::receivedForHousehold($hidA)[0];
        $this->assertNull(SdiService::receivedOwned((int) $row['id'], $hidB));
        $this->assertNotNull(SdiService::receivedOwned((int) $row['id'], $hidA));
        unset($userA, $userB);
    }

    public function testQuotaBlocksNewSendsAndKeepsXmlDownloadAvailable(): void
    {
        [$userId, $hid] = $this->enableReadyCompany('Quota', 'quota-sdi@example.test', '01234567897');
        SdiService::saveCompany($hid, ['enabled' => true, 'monthly_quota' => 1], 1);
        Settings::put('sdi_monthly_quota', '1');
        Settings::hydrate();
        $issued = $this->issueInvoice($userId);
        $xml = InvoiceXmlExporter::build($issued, $userId);
        $this->http->enqueue(200, ['success' => true, 'data' => ['uuid' => '66666666-6666-6666-6666-666666666666']]);
        $this->assertTrue(SdiService::sendIssuedInvoice($issued, $xml, $userId)['ok']);
        $issued2 = $this->issueInvoice($userId);
        $xml2 = InvoiceXmlExporter::build($issued2, $userId);
        $blocked = SdiService::sendIssuedInvoice($issued2, $xml2, $userId);
        $this->assertFalse($blocked['ok']);
        $this->assertStringContainsString('Quota mensile', $blocked['message']);
        $this->assertNotSame('', InvoiceXmlExporter::build($issued2, $userId));
    }

    public function testVatCannotBelongToTwoCompanies(): void
    {
        $a = $this->readyCompany('VatA', 'vata@example.test', '01234567897');
        $b = $this->readyCompany('VatB', 'vatb@example.test', '09876543217');
        Settings::put('sdi_enabled', '1');
        Settings::hydrate();
        SdiService::requestVat($a, '01234567897', 'a@example.test');
        $this->expectException(\RuntimeException::class);
        SdiService::requestVat($b, '01234567897', 'b@example.test');
    }

    public function testActivationRequiresSuccessfulVerification(): void
    {
        $result = SdiConfig::save([
            'enabled' => true,
            'environment' => 'sandbox',
            'recipient_code' => 'JKKZDGR',
            'monthly_quota' => 50,
            'monthly_cap' => 500,
            'unit_cost' => '0.10',
            'token_sandbox' => 'abc12345',
        ], 1);
        $this->assertFalse($result['ok']);
        $this->assertFalse(SdiConfig::enabled());
    }

    private function storeToken(string $environment, string $token): void
    {
        Settings::put('sdi_token_' . $environment . '_enc', SecretBox::encrypt($token));
        Settings::hydrate();
    }

    /** @return array{0:int,1:int} */
    private function enableReadyCompany(string $name, string $email, string $vat): array
    {
        $userId = $this->readyCompany($name, $email, $vat);
        $hid = Household::ensure($userId);
        $this->storeToken('sandbox', 'sandbox_token_1234');
        Settings::putMany([
            'sdi_enabled' => '1',
            'sdi_environment' => 'sandbox',
            'sdi_verified_ok' => '1',
            'sdi_verified_environment' => 'sandbox',
            'sdi_monthly_quota' => '50',
            'sdi_monthly_cap' => '500',
        ]);
        Settings::hydrate();
        SdiService::saveCompany($hid, ['enabled' => true, 'monthly_quota' => 50, 'receive_passive' => true], 1);
        SdiService::requestVat($userId, $vat, $email);
        SdiService::approveVat($hid, 1);
        Database::execute(
            'UPDATE sdi_companies SET registered_sandbox = 1, enabled = 1, vat_status = ? WHERE household_id = ?',
            ['approved', $hid]
        );

        return [$userId, $hid];
    }

    private function readyCompany(string $name, string $email, string $vat): int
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
            'invoice_seq_start' => 1,
        ]);

        return $userId;
    }

    /** @return array<string, mixed> */
    private function issueInvoice(int $userId): array
    {
        $hid = Household::ensure($userId);
        $id = CommercialDoc::create([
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
            'lines_json' => CommercialDoc::encodeLines([
                ['description' => 'Intervento', 'unit' => 'Pz', 'qty' => 1, 'price' => 100, 'vat' => 22],
            ]),
            'total_amount' => 100,
            'shared_with_family' => 1,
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
        ]);

        return InvoiceIssuer::issue(CommercialDoc::findOwned($id, $userId), $userId);
    }

    private function supplierXml(string $recipientVat, string $supplierVat, string $number): string
    {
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
        <TipoDocumento>TD01</TipoDocumento>
        <Divisa>EUR</Divisa>
        <Data>2026-12-01</Data>
        <Numero>{$number}</Numero>
        <ImportoTotaleDocumento>122.00</ImportoTotaleDocumento>
      </DatiGeneraliDocumento>
    </DatiGenerali>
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
}
