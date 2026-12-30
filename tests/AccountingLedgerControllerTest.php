<?php

declare(strict_types=1);

namespace Tests;

use App\Controllers\App\AccountingLedgerController;
use App\Core\App;
use App\Core\Auth;
use App\Core\HttpFlowException;
use App\Core\Request;
use App\Core\Session;
use App\Models\AccountingLedger;
use App\Models\Household;
use App\Models\User;

final class AccountingLedgerControllerTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (session_status() !== PHP_SESSION_ACTIVE) {
            Session::start();
        }
        $_SESSION = [];
    }

    public function testDuplicateOpensPrefilledNewFormAndStoreLeavesOriginalUntouched(): void
    {
        $uid = $this->user('Ada', 'ada-dup@example.test');
        Household::ensure($uid);
        $sourceId = AccountingLedger::create([
            'user_id' => $uid,
            'subject' => 'Studio Verdi',
            'invoice_on' => '2026-07-01',
            'description' => 'Parcella luglio',
            'taxable_amount' => 1000,
            'pension_fund_percent' => 4,
            'pension_fund_amount' => 40,
            'vat_percent' => 22,
            'vat_amount' => 228.8,
            'total_amount' => 1268.8,
            'debit_amount' => 1268.8,
            'credit_amount' => 0,
            'withholding_percent' => 20,
            'withholding_amount' => 200,
            'net_amount' => 1068.8,
            'collection_days' => 30,
            'paid_on' => '',
            'payment_description' => 'Bonifico 30 gg',
            'cost_center' => 'Sede',
            'notes' => 'Nota originale',
            'hide_from_family' => 0,
        ]);
        $dir = App::path('public/uploads/ledgers');
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        file_put_contents(App::path('public/uploads/ledgers/dup-test.txt'), "x\n");
        AccountingLedger::addAttachment($sourceId, $uid, [
            'path' => '/uploads/ledgers/dup-test.txt',
            'mime' => 'text/plain',
            'size' => 2,
            'original' => 'fattura.txt',
        ]);
        $this->login($uid);

        $flow = $this->invoke('duplicate', $this->request('GET', '/app/schede-contabili/' . $sourceId . '/duplica', [], $sourceId));
        $this->assertSame('html', $flow->kind);
        $html = $flow->body;
        $this->assertStringContainsString('Duplica scheda contabile', $html);
        $this->assertStringContainsString('action="/app/schede-contabili"', $html);
        $this->assertStringNotContainsString('action="/app/schede-contabili/' . $sourceId . '"', $html);
        $this->assertStringContainsString('name="duplicate_of" value="' . $sourceId . '"', $html);
        $this->assertStringContainsString('value="Studio Verdi"', $html);
        $this->assertStringContainsString('value="Parcella luglio"', $html);
        $this->assertStringContainsString('value="4,00"', $html);
        $this->assertStringContainsString('value="1.268,80"', $html);
        $this->assertStringContainsString('Nota originale', $html);
        $this->assertStringContainsString('allegati dell\'originale (1) non vengono copiati', $html);
        $this->assertStringNotContainsString('fattura.txt', $html);

        $flow = $this->invoke('store', $this->request('POST', '/app/schede-contabili', [
            'subject' => 'Studio Verdi',
            'invoice_on' => '2026-08-01',
            'description' => 'Parcella agosto',
            'taxable_amount' => '2.000,00',
            'pension_fund_percent' => '4',
            'vat_percent' => '22',
            'withholding_percent' => '20',
            'debit_amount' => '2.537,60',
            'credit_amount' => '0',
            'payment_description' => 'Bonifico 30 gg',
            'cost_center' => 'Sede',
            'notes' => 'Copia modificata',
            'duplicate_of' => (string) $sourceId,
        ]));
        $this->assertSame('redirect', $flow->kind);

        $original = AccountingLedger::find($sourceId);
        $this->assertNotNull($original);
        $this->assertSame('Parcella luglio', $original['description']);
        $this->assertSame(1268.8, (float) $original['total_amount']);
        $this->assertCount(1, AccountingLedger::attachments($sourceId));

        $copy = \App\Core\Database::fetch('SELECT * FROM accounting_ledgers WHERE id <> ? AND user_id = ?', [$sourceId, $uid]);
        $this->assertNotNull($copy);
        $this->assertSame('Parcella agosto', $copy['description']);
        $this->assertSame(80.0, (float) $copy['pension_fund_amount']);
        $this->assertSame(457.6, (float) $copy['vat_amount']);
        $this->assertSame(2537.6, (float) $copy['total_amount']);
        $this->assertSame(400.0, (float) $copy['withholding_amount']);
        $this->assertSame(2137.6, (float) $copy['net_amount']);
        $this->assertCount(0, AccountingLedger::attachments((int) $copy['id']));
        $this->assertStringContainsString('duplicata', (string) ($_SESSION['_flash']['success'] ?? ''));
        @unlink(App::path('public/uploads/ledgers/dup-test.txt'));
    }

    public function testDuplicateRespectsHouseholdVisibility(): void
    {
        [$owner, $member, $stranger] = $this->triangle();
        $hidden = $this->simpleLedger($owner, 1);
        $shared = $this->simpleLedger($owner, 0);

        $this->login($stranger);
        $flow = $this->invoke('duplicate', $this->request('GET', '/app/schede-contabili/' . $shared . '/duplica', [], $shared));
        $this->assertSame('abort', $flow->kind);
        $this->assertSame(404, $flow->status);

        $this->login($member);
        $flow = $this->invoke('duplicate', $this->request('GET', '/app/schede-contabili/' . $hidden . '/duplica', [], $hidden));
        $this->assertSame('abort', $flow->kind);
        $this->assertSame(404, $flow->status);
        $flow = $this->invoke('duplicate', $this->request('GET', '/app/schede-contabili/' . $shared . '/duplica', [], $shared));
        $this->assertSame('html', $flow->kind);
        $this->assertStringContainsString('Duplica scheda contabile', $flow->body);
    }

    public function testStoreKeepsManualOverridesAndNegativeAmounts(): void
    {
        $uid = $this->user('Ada', 'ada-manual@example.test');
        Household::ensure($uid);
        $this->login($uid);
        $flow = $this->invoke('store', $this->request('POST', '/app/schede-contabili', [
            'subject' => 'Cliente Nota',
            'invoice_on' => '2026-09-01',
            'description' => 'Nota di credito',
            'taxable_amount' => '-1.000,00',
            'pension_fund_percent' => '4',
            'vat_percent' => '22',
            'vat_amount' => '-230,00',
            'vat_amount_manual' => '1',
            'total_amount' => '999,00',
            'total_amount_manual' => '0',
            'withholding_percent' => '0',
            'debit_amount' => '0',
            'credit_amount' => '-1.270,00',
            'payment_description' => 'Compensazione',
            'cost_center' => 'Sede',
        ]));
        $this->assertSame('redirect', $flow->kind);
        $row = \App\Core\Database::fetch('SELECT * FROM accounting_ledgers WHERE user_id = ?', [$uid]);
        $this->assertNotNull($row);
        $this->assertSame(-1000.0, (float) $row['taxable_amount']);
        $this->assertSame(-40.0, (float) $row['pension_fund_amount']);
        $this->assertSame(-230.0, (float) $row['vat_amount']);
        $this->assertSame(-1270.0, (float) $row['total_amount']);
        $this->assertSame(-1270.0, (float) $row['net_amount']);
        $this->assertSame(-1270.0, (float) $row['credit_amount']);
        $flags = AccountingLedger::manualFlags($row);
        $this->assertTrue($flags['vat_amount']);
        $this->assertFalse($flags['total_amount']);
    }

    public function testDescriptionIsOptionalOnStoreAndUpdate(): void
    {
        $uid = $this->user('Ada', 'ada-nodesc@example.test');
        Household::ensure($uid);
        $this->login($uid);
        $body = [
            'subject' => 'Cliente Senza Descrizione',
            'invoice_on' => '2026-10-01',
            'description' => '',
            'taxable_amount' => '100',
            'vat_percent' => '22',
            'debit_amount' => '122',
            'credit_amount' => '0',
            'payment_description' => 'Bonifico',
            'cost_center' => 'Sede',
        ];
        $flow = $this->invoke('store', $this->request('POST', '/app/schede-contabili', $body));
        $this->assertSame('redirect', $flow->kind);
        $row = \App\Core\Database::fetch('SELECT * FROM accounting_ledgers WHERE user_id = ?', [$uid]);
        $this->assertNotNull($row);
        $this->assertSame('', (string) $row['description']);

        $id = $this->simpleLedger($uid, 0);
        $flow = $this->invoke('update', $this->request('POST', '/app/schede-contabili/' . $id, $body, $id));
        $this->assertSame('redirect', $flow->kind);
        $updated = AccountingLedger::find($id);
        $this->assertNotNull($updated);
        $this->assertSame('', (string) $updated['description']);
        $this->assertSame('Cliente Senza Descrizione', (string) $updated['subject']);
    }

    public function testOpeningLedgerFromFilteredListReturnsToSameFilters(): void
    {
        $uid = $this->user('Ada', 'ada-return@example.test');
        Household::ensure($uid);
        $this->login($uid);
        $id = $this->simpleLedger($uid, 0);
        $back = '/app/schede-contabili?from=2026-01-01&to=2026-12-31&q=Fattura&soggetto=Soggetto+0'
            . '&centro_costo%5B0%5D=Sede&centro_costo%5B1%5D=Bar&fornitore=Soggetto+0&stato=aperte&per_page=50&page=2';
        $escaped = htmlspecialchars($back, ENT_QUOTES, 'UTF-8');
        $returnQuery = htmlspecialchars('?' . http_build_query(['to' => $back]), ENT_QUOTES, 'UTF-8');

        $edit = new Request('GET', '/app/schede-contabili/' . $id, ['to' => $back], [], []);
        $edit->setParams(['id' => (string) $id]);
        $flow = $this->invoke('edit', $edit);
        $this->assertStringContainsString('<a href="' . $escaped . '">← Schede contabili</a>', $flow->body);
        $this->assertStringContainsString('<input type="hidden" name="to" value="' . $escaped . '">', $flow->body);
        $this->assertStringContainsString('href="/app/schede-contabili/' . $id . '/duplica' . $returnQuery . '"', $flow->body);

        $body = [
            'subject' => 'Soggetto 0',
            'invoice_on' => '2026-03-01',
            'description' => 'Fattura aggiornata',
            'taxable_amount' => '100',
            'vat_percent' => '22',
            'debit_amount' => '122',
            'credit_amount' => '0',
            'payment_description' => 'Bonifico',
            'cost_center' => 'Sede',
        ];
        $flow = $this->invoke('update', $this->request('POST', '/app/schede-contabili/' . $id, $body + ['to' => $back], $id));
        $this->assertSame('redirect', $flow->kind);
        $this->assertSame($back, $flow->target);
        $this->assertSame('Fattura aggiornata', (string) AccountingLedger::find($id)['description']);

        $dup = new Request('GET', '/app/schede-contabili/' . $id . '/duplica', ['to' => $back], [], []);
        $dup->setParams(['id' => (string) $id]);
        $flow = $this->invoke('duplicate', $dup);
        $this->assertStringContainsString('<a href="' . $escaped . '">← Schede contabili</a>', $flow->body);
        $this->assertStringContainsString('<input type="hidden" name="to" value="' . $escaped . '">', $flow->body);
        $flow = $this->invoke('store', $this->request('POST', '/app/schede-contabili', $body + ['to' => $back, 'duplicate_of' => (string) $id]));
        $this->assertSame($back, $flow->target);

        $flow = $this->invoke('create', new Request('GET', '/app/schede-contabili/nuova', ['to' => $back], [], []));
        $this->assertStringContainsString('<a href="' . $escaped . '">← Schede contabili</a>', $flow->body);

        foreach (['https://evil.example/app/schede-contabili', '//evil.example/app', '/login?x=1'] as $evil) {
            $flow = $this->invoke('update', $this->request('POST', '/app/schede-contabili/' . $id, $body + ['to' => $evil], $id));
            $this->assertSame('/app/schede-contabili', $flow->target);
        }

        $plain = new Request('GET', '/app/schede-contabili/' . $id, [], [], []);
        $plain->setParams(['id' => (string) $id]);
        $flow = $this->invoke('edit', $plain);
        $this->assertStringContainsString('<a href="/app/schede-contabili">← Schede contabili</a>', $flow->body);
        $this->assertStringNotContainsString('name="to"', $flow->body);
        $flow = $this->invoke('update', $this->request('POST', '/app/schede-contabili/' . $id, $body, $id));
        $this->assertSame('/app/schede-contabili', $flow->target);
    }

    public function testSearchByAmountFiltersListTotalsPrintAndReturn(): void
    {
        $uid = $this->user('Ada', 'ada-search-amount@example.test');
        Household::ensure($uid);
        $this->login($uid);
        $id = $this->simpleLedger($uid, 0);
        $other = $this->simpleLedger($uid, 1);
        AccountingLedger::updateById($other, ['taxable_amount' => 1000, 'vat_amount' => 220, 'total_amount' => 1220, 'net_amount' => 1220, 'debit_amount' => 1220]);

        $flow = $this->invoke('index', new Request('GET', '/app/schede-contabili', ['q' => '1.220,00'], [], []));
        $this->assertStringContainsString('placeholder="Soggetto, descrizione, note, pagamento o importo (es. 1.220,00)…"', $flow->body);
        $this->assertStringContainsString('value="1.220,00"', $flow->body);
        $this->assertStringContainsString('1 risultato', $flow->body);
        $this->assertStringContainsString('Imponibile 1.000,00 € · Cassa 0,00 € · IVA 220,00 € · Totale 1.220,00 €', $flow->body);
        $this->assertStringContainsString('/app/schede-contabili/' . $other . '?to=', $flow->body);
        $this->assertStringNotContainsString('/app/schede-contabili/' . $id . '?to=', $flow->body);
        $this->assertStringContainsString('q=1.220%2C00&amp;stampa=1', $flow->body);
        $this->assertStringContainsString('<input type="hidden" name="to" value="/app/schede-contabili?q=1.220%2C00">', $flow->body);

        $flow = $this->invoke('index', new Request('GET', '/app/schede-contabili', ['q' => '1.220,00', 'stampa' => '1'], [], []));
        $this->assertStringContainsString('Cerca: 1.220,00', $flow->body);
        $this->assertStringContainsString('1.220,00 €', $flow->body);
        $this->assertStringNotContainsString('122,00 €', $flow->body);

        $flow = $this->invoke('index', new Request('GET', '/app/schede-contabili', ['q' => 'Soggetto 0'], [], []));
        $this->assertStringContainsString('1 risultato', $flow->body);
        $this->assertStringContainsString('/app/schede-contabili/' . $id . '?to=', $flow->body);
        $this->assertStringContainsString('Subtotale Soggetto 0', $flow->body);
    }

    public function testIndexShowsSubjectSubtotalsThatFollowSupplierAndSubjectFilters(): void
    {
        $uid = $this->user('Ada', 'ada-subtotale@example.test');
        Household::ensure($uid);
        $this->login($uid);
        AccountingLedger::create([
            'user_id' => $uid,
            'subject' => 'Alfa Srl',
            'invoice_on' => '2026-01-10',
            'description' => 'Fattura Alfa',
            'taxable_amount' => 100,
            'vat_percent' => 22,
            'vat_amount' => 22,
            'total_amount' => 122,
            'debit_amount' => 122,
            'credit_amount' => 0,
            'withholding_percent' => 0,
            'withholding_amount' => 0,
            'net_amount' => 122,
            'collection_days' => null,
            'paid_on' => '',
            'payment_description' => 'Bonifico',
            'cost_center' => 'Sede',
            'notes' => '',
            'hide_from_family' => 0,
        ]);
        AccountingLedger::create([
            'user_id' => $uid,
            'subject' => 'Alfa Srl',
            'invoice_on' => '2026-02-01',
            'description' => 'Incasso Alfa',
            'taxable_amount' => 0,
            'vat_percent' => 0,
            'vat_amount' => 0,
            'total_amount' => 0,
            'debit_amount' => 0,
            'credit_amount' => 50,
            'withholding_percent' => 0,
            'withholding_amount' => 0,
            'net_amount' => 0,
            'collection_days' => null,
            'paid_on' => '',
            'payment_description' => 'Bonifico ricevuto',
            'cost_center' => 'Sede',
            'notes' => '',
            'hide_from_family' => 0,
        ]);
        AccountingLedger::create([
            'user_id' => $uid,
            'subject' => 'Beta Spa',
            'invoice_on' => '2026-03-01',
            'description' => 'Fattura Beta',
            'taxable_amount' => 200,
            'vat_percent' => 22,
            'vat_amount' => 44,
            'total_amount' => 244,
            'debit_amount' => 244,
            'credit_amount' => 0,
            'withholding_percent' => 0,
            'withholding_amount' => 0,
            'net_amount' => 244,
            'collection_days' => null,
            'paid_on' => '',
            'payment_description' => 'Bonifico',
            'cost_center' => 'Bar',
            'notes' => '',
            'hide_from_family' => 0,
        ]);

        $flow = $this->invoke('index', new Request('GET', '/app/schede-contabili', [], [], []));
        $html = $flow->body;
        $this->assertStringContainsString('Subtotale Alfa Srl', $html);
        $this->assertStringContainsString('Subtotale Beta Spa', $html);
        $this->assertStringContainsString('name="fornitore"', $html);
        $this->assertStringContainsString('Imponibile 300,00 €', $html);
        $alfa = substr($html, (int) strpos($html, 'Subtotale Alfa Srl'), 800);
        $this->assertStringContainsString('100,00 €', $alfa);
        $this->assertStringContainsString('50,00 €', $alfa);
        $this->assertStringContainsString('72,00 €', $alfa);

        $flow = $this->invoke('index', new Request('GET', '/app/schede-contabili', ['fornitore' => 'Alfa Srl'], [], []));
        $this->assertStringContainsString('Subtotale Alfa Srl', $flow->body);
        $this->assertStringNotContainsString('Subtotale Beta Spa', $flow->body);
        $this->assertStringContainsString('Imponibile 100,00 €', $flow->body);
        $this->assertStringContainsString('72,00 €', $flow->body);

        $flow = $this->invoke('index', new Request('GET', '/app/schede-contabili', ['soggetto' => 'Beta Spa'], [], []));
        $this->assertStringContainsString('Subtotale Beta Spa', $flow->body);
        $this->assertStringNotContainsString('Subtotale Alfa Srl', $flow->body);
        $this->assertStringContainsString('Imponibile 200,00 €', $flow->body);

        $flow = $this->invoke('index', new Request('GET', '/app/schede-contabili', ['stampa' => '1'], [], []));
        $this->assertStringContainsString('Subtotale Alfa Srl', $flow->body);
        $this->assertStringContainsString('Subtotale Beta Spa', $flow->body);
        $this->assertStringContainsString('Totali · 3 schede stampate', $flow->body);
    }

    public function testOtherRequiredFieldsStillBlockSave(): void
    {
        $uid = $this->user('Ada', 'ada-required@example.test');
        Household::ensure($uid);
        $this->login($uid);
        $_SERVER['HTTP_REFERER'] = '/app/schede-contabili/nuova';
        $flow = $this->invoke('store', $this->request('POST', '/app/schede-contabili', [
            'subject' => 'X',
            'invoice_on' => '2026-10-01',
            'description' => '',
            'taxable_amount' => '100',
            'vat_percent' => '22',
            'debit_amount' => '0',
            'credit_amount' => '0',
            'payment_description' => '',
            'cost_center' => 'Sede',
        ]));
        unset($_SERVER['HTTP_REFERER']);
        $this->assertSame('redirect', $flow->kind);
        $this->assertSame('/app/schede-contabili/nuova', $flow->target);
        $this->assertNull(\App\Core\Database::fetch('SELECT id FROM accounting_ledgers WHERE user_id = ?', [$uid]));
    }

    public function testIndexFiltersSeveralCostCentersInListTotalsAndPrint(): void
    {
        $uid = $this->user('Ada', 'ada-centri@example.test');
        Household::ensure($uid);
        $this->login($uid);
        foreach (['Sede' => 100, 'Bar' => 200, 'Flotta' => 400] as $center => $amount) {
            AccountingLedger::create([
                'user_id' => $uid,
                'subject' => 'Cliente ' . $center,
                'invoice_on' => '2026-04-01',
                'description' => 'Fattura ' . $center,
                'taxable_amount' => $amount,
                'vat_percent' => 0,
                'vat_amount' => 0,
                'total_amount' => $amount,
                'debit_amount' => $amount,
                'credit_amount' => 0,
                'withholding_percent' => 0,
                'withholding_amount' => 0,
                'net_amount' => $amount,
                'collection_days' => null,
                'paid_on' => '',
                'payment_description' => 'Bonifico',
                'cost_center' => $center,
                'notes' => '',
                'hide_from_family' => 0,
            ]);
        }

        $query = ['centro_costo' => ['', 'Sede', 'bar', 'sede']];
        $flow = $this->invoke('index', new Request('GET', '/app/schede-contabili', $query, [], []));
        $this->assertSame('html', $flow->kind);
        $html = $flow->body;
        $this->assertStringContainsString('Soggetto: Cliente Sede', $html);
        $this->assertStringContainsString('Soggetto: Cliente Bar', $html);
        $this->assertStringNotContainsString('Soggetto: Cliente Flotta', $html);
        $this->assertStringContainsString('Imponibile 300,00 €', $html);
        $this->assertStringContainsString('Subtotale Cliente Sede', $html);
        $this->assertStringContainsString('Subtotale Cliente Bar', $html);
        $this->assertStringNotContainsString('Subtotale Cliente Flotta', $html);
        $this->assertSame(1, substr_count($html, '<input type="hidden" name="centro_costo[]" value="Sede">'));
        $this->assertSame(1, substr_count($html, '<input type="hidden" name="centro_costo[]" value="bar">'));
        $this->assertStringContainsString('<option value="Bar" hidden disabled>Bar</option>', $html);
        $this->assertStringContainsString('<option value="Flotta" >Flotta</option>', $html);
        $this->assertStringContainsString('centro_costo%5B0%5D=Sede&amp;centro_costo%5B1%5D=bar', $html);

        $flow = $this->invoke('index', new Request('GET', '/app/schede-contabili', $query + ['stampa' => '1'], [], []));
        $this->assertSame('html', $flow->kind);
        $print = $flow->body;
        $this->assertStringContainsString('Centri di costo: Sede, bar', $print);
        $this->assertStringContainsString('Totali · 2 schede stampate', $print);
        $this->assertStringContainsString('300,00 €', $print);
        $this->assertStringNotContainsString('Cliente Flotta', $print);

        $flow = $this->invoke('index', new Request('GET', '/app/schede-contabili', ['centro_costo' => 'Flotta'], [], []));
        $this->assertStringContainsString('Soggetto: Cliente Flotta', $flow->body);
        $this->assertStringNotContainsString('Soggetto: Cliente Sede', $flow->body);

        $flow = $this->invoke('index', new Request('GET', '/app/schede-contabili', [], [], []));
        $this->assertStringContainsString('Imponibile 700,00 €', $flow->body);
        $this->assertStringContainsString('<span class="cat-pills-all muted">Tutti i centri</span>', $flow->body);
        $this->assertStringNotContainsString('name="centro_costo[]" value=', $flow->body);
    }

    public function testBulkCompleteShareAndHideFollowDeadlinePermissions(): void
    {
        [$owner, $member, $stranger] = $this->triangle();
        $memberShared = $this->simpleLedger($member, 0);
        $memberHidden = $this->simpleLedger($member, 1);
        $ownerShared = $this->simpleLedger($owner, 0);
        $foreign = $this->simpleLedger($stranger, 0);
        $back = '/app/schede-contabili?centro_costo%5B0%5D=Sede&stato=aperte';

        $this->login($member);
        $flow = $this->invoke('bulk', $this->request('POST', '/app/schede-contabili/massive', [
            'azione' => 'completa',
            'ids' => [(string) $memberShared, (string) $memberHidden, (string) $foreign],
            'to' => $back,
        ]));
        $this->assertSame('redirect', $flow->kind);
        $this->assertSame($back, $flow->target);
        $this->assertSame(1, (int) AccountingLedger::find($memberShared)['is_completed']);
        $this->assertSame(1, (int) AccountingLedger::find($memberHidden)['is_completed']);
        $this->assertSame(0, (int) AccountingLedger::find($foreign)['is_completed']);
        $this->assertSame(122.0, (float) AccountingLedger::find($memberShared)['total_amount']);
        $this->assertSame(122.0, (float) AccountingLedger::find($memberShared)['debit_amount']);
        $this->assertSame('2 schede contabili completate. 1 saltata (senza permesso).', $_SESSION['_flash']['success'] ?? '');

        $this->invoke('bulk', $this->request('POST', '/app/schede-contabili/massive', [
            'azione' => 'nascondi',
            'ids' => [(string) $memberShared, (string) $ownerShared],
            'to' => $back,
        ]));
        $this->assertSame(1, (int) AccountingLedger::find($memberShared)['hide_from_family']);
        $this->assertSame(0, (int) AccountingLedger::find($ownerShared)['hide_from_family']);

        $this->login($owner);
        $flow = $this->invoke('bulk', $this->request('POST', '/app/schede-contabili/massive', [
            'azione' => 'condividi',
            'ids' => [(string) $memberShared, (string) $memberHidden],
            'to' => $back,
        ]));
        $this->assertSame($back, $flow->target);
        $this->assertSame(0, (int) AccountingLedger::find($memberShared)['hide_from_family']);
        $this->assertSame(0, (int) AccountingLedger::find($memberHidden)['hide_from_family']);
        $this->assertSame('2 schede contabili condivise con l\'azienda.', $_SESSION['_flash']['success'] ?? '');

        $this->invoke('bulk', $this->request('POST', '/app/schede-contabili/massive', [
            'azione' => 'nascondi',
            'ids' => [(string) $ownerShared],
            'to' => $back,
        ]));
        $this->assertSame(1, (int) AccountingLedger::find($ownerShared)['hide_from_family']);
        $this->assertSame('1 scheda contabile non più condivisa.', $_SESSION['_flash']['success'] ?? '');

        $flow = $this->invoke('bulk', $this->request('POST', '/app/schede-contabili/massive', [
            'azione' => 'completa',
            'to' => $back,
        ]));
        $this->assertSame($back, $flow->target);
        $this->assertSame('Seleziona almeno una scheda contabile.', $_SESSION['_flash']['error'] ?? '');
        $flow = $this->invoke('bulk', $this->request('POST', '/app/schede-contabili/massive', [
            'azione' => 'elimina',
            'ids' => [(string) $ownerShared],
            'to' => 'https://evil.example/app',
        ]));
        $this->assertSame('/app/schede-contabili', $flow->target);
        $this->assertNotNull(AccountingLedger::find($ownerShared));
    }

    public function testBulkReopenSkipsOpenAndForbiddenLedgers(): void
    {
        [$owner, $member, $stranger] = $this->triangle();
        $done = $this->simpleLedger($member, 0);
        $doneHidden = $this->simpleLedger($member, 1);
        $open = $this->simpleLedger($member, 0);
        $foreign = $this->simpleLedger($stranger, 0);
        foreach ([$done, $doneHidden, $foreign] as $id) {
            AccountingLedger::updateById($id, ['is_completed' => 1]);
        }
        $back = '/app/schede-contabili?centro_costo%5B0%5D=Sede&centro_costo%5B1%5D=Bar&stato=completate';
        $this->login($owner);
        $flow = $this->invoke('bulk', $this->request('POST', '/app/schede-contabili/massive', [
            'azione' => 'riapri',
            'ids' => [(string) $done, (string) $doneHidden, (string) $open, (string) $foreign],
            'to' => $back,
        ]));
        $this->assertSame('redirect', $flow->kind);
        $this->assertSame($back, $flow->target);
        $this->assertSame('2 schede contabili riaperte. 1 saltata (già aperta). 1 saltata (senza permesso).', $_SESSION['_flash']['success'] ?? '');
        $this->assertSame(0, (int) AccountingLedger::find($done)['is_completed']);
        $this->assertSame(0, (int) AccountingLedger::find($doneHidden)['is_completed']);
        $this->assertSame(1, (int) AccountingLedger::find($doneHidden)['hide_from_family']);
        $this->assertSame(0, (int) AccountingLedger::find($open)['is_completed']);
        $this->assertSame(1, (int) AccountingLedger::find($foreign)['is_completed']);
        $this->assertSame(122.0, (float) AccountingLedger::find($done)['total_amount']);
        $this->assertSame(122.0, (float) AccountingLedger::find($done)['debit_amount']);
    }

    public function testCompleteTogglesSingleLedgerAndKeepsFilters(): void
    {
        $uid = $this->user('Ada', 'ada-toggle@example.test');
        Household::ensure($uid);
        $this->login($uid);
        $id = $this->simpleLedger($uid, 0);
        $back = '/app/schede-contabili?stato=completate';
        $flow = $this->invoke('complete', $this->request('POST', '/app/schede-contabili/' . $id . '/completa', ['to' => $back], $id));
        $this->assertSame($back, $flow->target);
        $this->assertSame(1, (int) AccountingLedger::find($id)['is_completed']);
        $this->invoke('complete', $this->request('POST', '/app/schede-contabili/' . $id . '/completa', ['to' => $back], $id));
        $this->assertSame(0, (int) AccountingLedger::find($id)['is_completed']);
        $this->assertSame('Scheda contabile riaperta.', $_SESSION['_flash']['success'] ?? '');

        AccountingLedger::updateById($id, ['is_completed' => 1]);
        $flow = $this->invoke('index', new Request('GET', '/app/schede-contabili', ['stato' => 'aperte'], [], []));
        $this->assertStringContainsString('Nessuna scheda contabile con questi filtri.', $flow->body);
        $flow = $this->invoke('index', new Request('GET', '/app/schede-contabili', ['stato' => 'completate'], [], []));
        $this->assertStringContainsString('<tr class="ledger-row is-done">', $flow->body);
        $this->assertStringContainsString('<span class="tx-badge is-done">Completata</span>', $flow->body);
        $this->assertStringContainsString('<input type="hidden" name="to" value="/app/schede-contabili?stato=completate">', $flow->body);
        $this->assertStringContainsString('stato=completate&amp;stampa=1', $flow->body);
    }

    public function testStoreRejectsNegativePercent(): void
    {
        $uid = $this->user('Ada', 'ada-neg-pct@example.test');
        Household::ensure($uid);
        $this->login($uid);
        $_SERVER['HTTP_REFERER'] = '/app/schede-contabili/nuova';
        $flow = $this->invoke('store', $this->request('POST', '/app/schede-contabili', [
            'subject' => 'X',
            'invoice_on' => '2026-09-01',
            'description' => 'Y',
            'taxable_amount' => '100',
            'pension_fund_percent' => '-4',
            'vat_percent' => '22',
            'debit_amount' => '0',
            'credit_amount' => '0',
            'payment_description' => 'Z',
            'cost_center' => 'Sede',
        ]));
        unset($_SERVER['HTTP_REFERER']);
        $this->assertSame('redirect', $flow->kind);
        $this->assertSame('/app/schede-contabili/nuova', $flow->target);
        $this->assertNull(\App\Core\Database::fetch('SELECT id FROM accounting_ledgers WHERE user_id = ?', [$uid]));
    }

    private function simpleLedger(int $userId, int $hidden): int
    {
        return AccountingLedger::create([
            'user_id' => $userId,
            'subject' => 'Soggetto ' . $hidden,
            'invoice_on' => '2026-03-01',
            'description' => 'Fattura',
            'taxable_amount' => 100,
            'vat_percent' => 22,
            'vat_amount' => 22,
            'total_amount' => 122,
            'debit_amount' => 122,
            'credit_amount' => 0,
            'withholding_percent' => 0,
            'withholding_amount' => 0,
            'net_amount' => 122,
            'collection_days' => null,
            'paid_on' => '',
            'payment_description' => 'Bonifico',
            'cost_center' => 'Sede',
            'notes' => '',
            'hide_from_family' => $hidden,
        ]);
    }

    /** @param array<string, mixed> $body */
    private function request(string $method, string $path, array $body = [], ?int $id = null): Request
    {
        $request = new Request($method, $path, [], $body, []);
        if ($id !== null) {
            $request->setParams(['id' => (string) $id]);
        }

        return $request;
    }

    private function invoke(string $method, Request $request): HttpFlowException
    {
        try {
            (new AccountingLedgerController())->{$method}($request);
            $this->fail($method . ' doveva terminare con html/redirect/abort');
        } catch (HttpFlowException $e) {
            return $e;
        }
    }

    private function login(int $userId): void
    {
        $user = User::find($userId);
        $this->assertNotNull($user);
        Auth::loginUser($user);
    }

    /** @return array{0:int,1:int,2:int} */
    private function triangle(): array
    {
        $owner = $this->user('Owner', 'owner-dup@example.test');
        $member = $this->user('Member', 'member-dup@example.test');
        $stranger = $this->user('Stranger', 'stranger-dup@example.test');
        Household::ensure($owner);
        Household::ensure($member);
        Household::ensure($stranger);
        $invite = Household::invite($owner, 'member-dup@example.test');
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
