<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;

final class AccountingLedgerViewTest extends TestCase
{
    public function testListGroupsBySubjectAndShowsPartitarioColumns(): void
    {
        $html = $this->render([
            [
                'id' => 1,
                'user_id' => 7,
                'subject' => 'Alfa Srl',
                'invoice_on' => '2026-01-10',
                'description' => 'Fattura 10',
                'taxable_amount' => 100,
                'vat_amount' => 22,
                'total_amount' => 122,
                'debit_amount' => 122,
                'credit_amount' => 0,
                'balance' => 122,
                'collection_days' => 30,
                'payment_description' => 'Bonifico 30 gg',
                'cost_center' => 'Sede',
                'hide_from_family' => 0,
                'owner_name' => 'Ada',
            ],
            [
                'id' => 2,
                'user_id' => 7,
                'subject' => 'Alfa Srl',
                'invoice_on' => '2026-02-01',
                'description' => 'Incasso',
                'taxable_amount' => 0,
                'vat_amount' => 0,
                'total_amount' => 0,
                'debit_amount' => 0,
                'credit_amount' => 50,
                'balance' => 72,
                'collection_days' => 22,
                'payment_description' => 'Bonifico ricevuto',
                'cost_center' => 'Sede',
                'hide_from_family' => 0,
                'owner_name' => 'Ada',
            ],
        ]);

        $this->assertStringContainsString('Soggetto: Alfa Srl', $html);
        $this->assertStringContainsString('Data fattura', $html);
        $this->assertStringContainsString('Imponibile', $html);
        $this->assertStringContainsString('Rit. %', $html);
        $this->assertStringContainsString('Ritenuta', $html);
        $this->assertStringContainsString('Netto', $html);
        $this->assertStringContainsString('gg incasso', $html);
        $this->assertStringContainsString('Descrizione pagamento', $html);
        $this->assertStringContainsString('122,00 €', $html);
        $this->assertStringContainsString('72,00 €', $html);
        $this->assertStringContainsString('Nuova Scheda contabile', $html);
        $this->assertStringContainsString('name="fornitore"', $html);
        $this->assertStringContainsString('>Fornitore</label>', $html);
        $this->assertStringNotContainsString('name="ritenuta"', $html);
        $this->assertSame(1, substr_count($html, 'Soggetto: Alfa Srl'));
        $this->assertStringContainsString('Subtotale Alfa Srl', $html);
        $this->assertStringContainsString('class="ledger-subject ledger-subtotal"', $html);
        $this->assertStringContainsString('class="table-wrap ledger-table-wrap"', $html);
        $this->assertStringContainsString('Imponibile 100,00 € · Cassa 0,00 € · IVA 22,00 € · Totale 122,00 €', $html);
    }

    public function testListShowsSubtotalPerSubjectOnFilteredRows(): void
    {
        $html = $this->render([
            [
                'id' => 1,
                'user_id' => 7,
                'subject' => 'Alfa Srl',
                'invoice_on' => '2026-01-10',
                'description' => 'Fattura Alfa',
                'taxable_amount' => 100,
                'vat_amount' => 22,
                'total_amount' => 122,
                'net_amount' => 122,
                'debit_amount' => 122,
                'credit_amount' => 0,
                'balance' => 122,
                'payment_description' => 'Bonifico',
                'hide_from_family' => 0,
                'owner_name' => 'Ada',
            ],
            [
                'id' => 2,
                'user_id' => 7,
                'subject' => 'Alfa Srl',
                'invoice_on' => '2026-02-01',
                'description' => 'Incasso Alfa',
                'taxable_amount' => 0,
                'vat_amount' => 0,
                'total_amount' => 0,
                'net_amount' => 0,
                'debit_amount' => 0,
                'credit_amount' => 50,
                'balance' => 72,
                'payment_description' => 'Bonifico ricevuto',
                'hide_from_family' => 0,
                'owner_name' => 'Ada',
            ],
            [
                'id' => 3,
                'user_id' => 7,
                'subject' => 'Beta Spa',
                'invoice_on' => '2026-03-01',
                'description' => 'Fattura Beta',
                'taxable_amount' => 200,
                'vat_amount' => 44,
                'total_amount' => 244,
                'net_amount' => 244,
                'debit_amount' => 244,
                'credit_amount' => 0,
                'balance' => 244,
                'payment_description' => 'Bonifico',
                'hide_from_family' => 0,
                'owner_name' => 'Ada',
            ],
        ]);
        $this->assertSame(1, substr_count($html, 'Subtotale Alfa Srl'));
        $this->assertSame(1, substr_count($html, 'Subtotale Beta Spa'));
        $alfa = substr($html, (int) strpos($html, 'Subtotale Alfa Srl'), 700);
        $this->assertStringContainsString('100,00 €', $alfa);
        $this->assertStringContainsString('22,00 €', $alfa);
        $this->assertStringContainsString('122,00 €', $alfa);
        $this->assertStringContainsString('50,00 €', $alfa);
        $this->assertStringContainsString('72,00 €', $alfa);
        $beta = substr($html, (int) strpos($html, 'Subtotale Beta Spa'), 700);
        $this->assertStringContainsString('200,00 €', $beta);
        $this->assertStringContainsString('244,00 €', $beta);
        $this->assertStringContainsString('Imponibile 300,00 € · Cassa 0,00 € · IVA 66,00 € · Totale 366,00 €', $html);
        $this->assertStringContainsString('name="fornitore"', $html);

        $filtered = $this->render([
            [
                'id' => 3,
                'user_id' => 7,
                'subject' => 'Beta Spa',
                'invoice_on' => '2026-03-01',
                'description' => 'Fattura Beta',
                'taxable_amount' => 200,
                'vat_amount' => 44,
                'total_amount' => 244,
                'net_amount' => 244,
                'debit_amount' => 244,
                'credit_amount' => 0,
                'balance' => 244,
                'payment_description' => 'Bonifico',
                'hide_from_family' => 0,
                'owner_name' => 'Ada',
            ],
        ], ['subject' => 'Beta Spa']);
        $this->assertStringContainsString('Subtotale Beta Spa', $filtered);
        $this->assertStringNotContainsString('Subtotale Alfa Srl', $filtered);
        $this->assertStringContainsString('Imponibile 200,00 €', $filtered);
    }

    public function testFormShowsNotesBoxAndLiveWithholdingTotals(): void
    {
        $ledger = [
            'id' => 9,
            'subject' => 'Alfa Srl',
            'invoice_on' => '2026-01-10',
            'description' => 'Fattura 10',
            'taxable_amount' => 1000,
            'vat_percent' => 22,
            'vat_amount' => 220,
            'total_amount' => 1220,
            'withholding_percent' => 20,
            'debit_amount' => 1220,
            'credit_amount' => 0,
            'paid_on' => '',
            'collection_days' => 30,
            'payment_description' => 'Bonifico',
            'cost_center' => 'Sede',
            'notes' => 'Nota di prova',
            'hide_from_family' => 0,
        ];
        $old = [];
        $errors = [];
        $attachments = [];
        ob_start();
        require dirname(__DIR__) . '/views/app/ledger-form.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('NOTE', $html);
        $this->assertStringContainsString('name="notes"', $html);
        $this->assertStringContainsString('Nota di prova', $html);
        $this->assertStringContainsString('Ritenuta d\'acconto %', $html);
        $this->assertStringContainsString('IVA %', $html);
        $this->assertStringContainsString('name="vat_percent"', $html);
        $this->assertStringContainsString('name="vat_amount" autocomplete="off" value="220,00"', $html);
        $this->assertStringContainsString('name="total_amount" autocomplete="off" value="1.220,00"', $html);
        $this->assertStringContainsString('name="withholding_amount" autocomplete="off" value="200,00"', $html);
        $this->assertStringContainsString('name="net_amount" autocomplete="off" value="1.020,00"', $html);
        $this->assertStringContainsString('Cassa %', $html);
        $this->assertStringContainsString('name="pension_fund_amount" autocomplete="off" value="0,00"', $html);
        $this->assertStringNotContainsString('is-manual', $html);
        $this->assertStringContainsString('name="vat_amount_manual" value="0"', $html);
        $this->assertStringContainsString('/app/schede-contabili/9/duplica', $html);
        $this->assertStringContainsString('data-ledger-form', $html);
        $this->assertStringContainsString('ledger-amounts-row', $html);
        $this->assertStringContainsString('ledger-pay-row', $html);
        $this->assertStringContainsString('Descrizione pagamento', $html);
        $this->assertMatchesRegularExpression('/<div class="field field-span ledger-description-field">\s*<label for="ledger-description">/', $html);
        $this->assertStringNotContainsString('<script', $html);
    }

    public function testFormMarksStoredManualAmountAndKeepsNegativeValues(): void
    {
        $html = $this->renderForm([
            'id' => 10,
            'subject' => 'Cliente Nota',
            'invoice_on' => '2026-02-01',
            'description' => 'Nota di credito',
            'taxable_amount' => '-1000',
            'pension_fund_percent' => '4',
            'pension_fund_amount' => '-40',
            'vat_percent' => '22',
            'vat_amount' => '-230',
            'total_amount' => '-1270',
            'withholding_percent' => '0',
            'withholding_amount' => '0',
            'net_amount' => '-1270',
            'debit_amount' => '0',
            'credit_amount' => '-1270',
            'paid_on' => '',
            'collection_days' => null,
            'payment_description' => 'Compensazione',
            'cost_center' => 'Sede',
            'notes' => '',
            'hide_from_family' => 0,
        ]);
        $this->assertStringContainsString('value="-1.000,00"', $html);
        $this->assertStringContainsString('name="pension_fund_amount" autocomplete="off" value="-40,00"', $html);
        $this->assertStringContainsString('name="vat_amount" autocomplete="off" value="-230,00"', $html);
        $this->assertStringContainsString('name="vat_amount_manual" value="1"', $html);
        $this->assertStringContainsString('name="total_amount_manual" value="0"', $html);
        $this->assertStringContainsString('name="total_amount" autocomplete="off" value="-1.270,00"', $html);
        $this->assertSame(1, substr_count($html, 'is-manual'));
        $this->assertSame(1, substr_count($html, 'data-ledger-tag>manuale<'));
        $this->assertStringContainsString('data-ledger-recalc="vat_amount">', $html);
        $this->assertStringContainsString('data-ledger-recalc="total_amount" hidden>', $html);
    }

    public function testDuplicateFormPostsNewLedgerWithSourceValues(): void
    {
        $ledger = null;
        $duplicate = [
            'id' => 12,
            'subject' => 'Studio Verdi',
            'invoice_on' => '2026-07-01',
            'description' => 'Parcella luglio',
            'taxable_amount' => '1000',
            'pension_fund_percent' => '4',
            'pension_fund_amount' => '40',
            'vat_percent' => '22',
            'vat_amount' => '228.8',
            'total_amount' => '1268.8',
            'withholding_percent' => '20',
            'withholding_amount' => '200',
            'net_amount' => '1068.8',
            'debit_amount' => '1268.8',
            'credit_amount' => '0',
            'paid_on' => '',
            'collection_days' => 30,
            'payment_description' => 'Bonifico',
            'cost_center' => 'Sede',
            'notes' => 'Nota',
            'hide_from_family' => 1,
        ];
        $sourceAttachments = 2;
        $old = [];
        $errors = [];
        $attachments = [];
        ob_start();
        require dirname(__DIR__) . '/views/app/ledger-form.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Duplica scheda contabile', $html);
        $this->assertStringContainsString('action="/app/schede-contabili"', $html);
        $this->assertStringContainsString('name="duplicate_of" value="12"', $html);
        $this->assertStringContainsString('value="Parcella luglio"', $html);
        $this->assertStringContainsString('name="pension_fund_amount" autocomplete="off" value="40,00"', $html);
        $this->assertStringContainsString('name="vat_amount" autocomplete="off" value="228,80"', $html);
        $this->assertStringContainsString('name="net_amount" autocomplete="off" value="1.068,80"', $html);
        $this->assertStringContainsString('allegati dell\'originale (2) non vengono copiati', $html);
        $this->assertStringContainsString('name="hide_from_family" value="1" checked', $html);
        $this->assertStringContainsString('> Registra</button>', $html);
        $this->assertStringNotContainsString('is-manual', $html);
        $this->assertStringNotContainsString('/12/duplica', $html);
    }

    public function testListOffersDuplicateSelectionSumsAndNegativeAmounts(): void
    {
        $html = $this->render([
            [
                'id' => 3,
                'user_id' => 7,
                'subject' => 'Cliente Nota',
                'invoice_on' => '2026-03-01',
                'description' => 'Nota di credito',
                'taxable_amount' => -1000,
                'pension_fund_percent' => 4,
                'pension_fund_amount' => -40,
                'vat_amount' => -228.8,
                'total_amount' => -1268.8,
                'withholding_percent' => 0,
                'withholding_amount' => 0,
                'net_amount' => -1268.8,
                'debit_amount' => 0,
                'credit_amount' => -1268.8,
                'balance' => 1268.8,
                'collection_days' => null,
                'payment_description' => 'Compensazione',
                'cost_center' => 'Sede',
                'hide_from_family' => 0,
                'owner_name' => 'Ada',
            ],
        ]);
        $this->assertStringContainsString('-1.268,80 €', $html);
        $this->assertStringContainsString('-40,00 €', $html);
        $this->assertStringContainsString('4,00%', $html);
        $this->assertStringContainsString('data-ledger-select-all', $html);
        $this->assertStringContainsString('data-ledger-sum-out', $html);
        $this->assertStringContainsString('data-taxable-amount="-1000.00"', $html);
        $this->assertStringContainsString('data-pension-fund-amount="-40.00"', $html);
        $this->assertStringContainsString('data-total-amount="-1268.80"', $html);
        $this->assertStringContainsString('data-credit-amount="-1268.80"', $html);
        $this->assertStringContainsString('href="/app/schede-contabili/3/duplica"', $html);
        $this->assertStringContainsString('Imponibile -1.000,00 € · Cassa -40,00 € · IVA -228,80 € · Totale -1.268,80 €', $html);
        $this->assertStringContainsString('colspan="16"', $html);

        $items = [
            [
                'subject' => 'Cliente Nota',
                'invoice_on' => '2026-03-01',
                'description' => 'Nota di credito',
                'taxable_amount' => -1000,
                'pension_fund_percent' => 4,
                'pension_fund_amount' => -40,
                'vat_amount' => -228.8,
                'total_amount' => -1268.8,
                'withholding_percent' => 0,
                'withholding_amount' => 0,
                'net_amount' => -1268.8,
                'debit_amount' => 0,
                'credit_amount' => -1268.8,
                'balance' => 1268.8,
                'payment_description' => 'Compensazione',
            ],
        ];
        $filters = [];
        $shared = [];
        $settings = [];
        ob_start();
        require dirname(__DIR__) . '/views/app/ledgers-print.php';
        $print = (string) ob_get_clean();
        $this->assertStringContainsString('<th class="num">Cassa</th>', $print);
        $this->assertStringContainsString('-1.268,80 €', $print);
        $this->assertStringContainsString('1.268,80 €', $print);
    }

    public function testEmptyDescriptionRendersInFormListAndPrint(): void
    {
        $form = $this->renderForm(['id' => 3, 'subject' => 'Alfa Srl', 'invoice_on' => '2026-01-10', 'description' => '']);
        $this->assertMatchesRegularExpression('/<input id="ledger-description" name="description" maxlength="240" value="">/', $form);
        $this->assertMatchesRegularExpression('/<input id="ledger-pay-desc" name="payment_description" required/', $form);
        $row = [
            'id' => 4,
            'user_id' => 7,
            'subject' => 'Alfa Srl',
            'invoice_on' => '2026-01-10',
            'description' => '',
            'taxable_amount' => 100,
            'vat_amount' => 22,
            'total_amount' => 122,
            'debit_amount' => 122,
            'credit_amount' => 0,
            'balance' => 122,
            'collection_days' => 30,
            'payment_description' => 'Bonifico senza descrizione',
            'cost_center' => 'Sede',
            'hide_from_family' => 0,
            'owner_name' => 'Ada',
        ];
        $list = $this->render([$row]);
        $this->assertStringContainsString('Bonifico senza descrizione', $list);
        $this->assertStringContainsString('122,00 €', $list);
        $items = [$row];
        $filters = [];
        $shared = [];
        $settings = [];
        ob_start();
        require dirname(__DIR__) . '/views/app/ledgers-print.php';
        $print = (string) ob_get_clean();
        $this->assertStringContainsString('Bonifico senza descrizione', $print);
        $this->assertStringContainsString('Totali · 1 scheda stampata', $print);
    }

    /** @param array<string, mixed> $ledger */
    private function renderForm(array $ledger): string
    {
        $old = [];
        $errors = [];
        $attachments = [];
        ob_start();
        require dirname(__DIR__) . '/views/app/ledger-form.php';

        return (string) ob_get_clean();
    }

    public function testCostCenterFilterUsesRemovablePills(): void
    {
        $html = $this->render([], ['cost_centers' => ['Sede', 'Bar']]);
        $this->assertMatchesRegularExpression('/<div class="field" data-cat-picker>\s*<label for="schede-centro">Centri di costo<\/label>\s*<select id="schede-centro" name="centro_costo\[\]" data-cat-add>/', $html);
        $this->assertStringContainsString('<option value="">Aggiungi un centro di costo</option>', $html);
        $this->assertStringContainsString('<option value="Sede" hidden disabled>Sede</option>', $html);
        $this->assertStringContainsString('<button type="button" data-cat-remove aria-label="Rimuovi Bar">×</button>', $html);
        $this->assertStringContainsString('<input type="hidden" name="centro_costo[]" value="Bar">', $html);
        $this->assertStringNotContainsString(' style=', substr($html, (int) strpos($html, 'data-cat-picker'), 900));

        $all = $this->render([]);
        $this->assertStringContainsString('<span class="cat-pills-all muted">Tutti i centri</span>', $all);
        $this->assertStringContainsString('<option value="Sede" >Sede</option>', $all);
    }

    public function testListOffersDeadlineStyleBulkActions(): void
    {
        $row = [
            'id' => 9,
            'user_id' => 7,
            'subject' => 'Cliente Chiuso',
            'invoice_on' => '2026-04-01',
            'description' => 'Saldo aprile',
            'taxable_amount' => 100,
            'vat_amount' => 22,
            'total_amount' => 122,
            'net_amount' => 122,
            'debit_amount' => 122,
            'credit_amount' => 0,
            'balance' => 122,
            'cost_center' => 'Sede',
            'hide_from_family' => 0,
            'is_completed' => 1,
            'owner_name' => 'Ada',
        ];
        $html = $this->render([$row], ['cost_centers' => ['Sede', 'Bar'], 'status' => 'completed'], 3);
        $this->assertStringContainsString('<form method="post" action="/app/schede-contabili/massive" data-ledger-select>', $html);
        $this->assertStringContainsString('<input type="hidden" name="to" value="/app/schede-contabili?centro_costo%5B0%5D=Sede&amp;centro_costo%5B1%5D=Bar&amp;stato=completate">', $html);
        $this->assertStringContainsString('name="azione" value="completa"', $html);
        $this->assertStringContainsString('name="azione" value="riapri" data-confirm="Riaprire le schede contabili selezionate?"', $html);
        $this->assertLessThan(strpos($html, 'value="condividi"'), strpos($html, 'value="riapri"'));
        $this->assertStringContainsString("Condividi con l'azienda</button>", $html);
        $this->assertStringContainsString('name="azione" value="nascondi"', $html);
        $this->assertStringContainsString('Non condividere</button>', $html);
        $this->assertStringContainsString('name="ids[]"', $html);
        $this->assertStringContainsString('value="9"', $html);
        $this->assertStringContainsString('<tr class="ledger-row is-done">', $html);
        $this->assertStringContainsString('<span class="tx-badge is-done">Completata</span>', $html);
        $this->assertStringContainsString('formaction="/app/schede-contabili/9/completa"', $html);
        $this->assertStringContainsString('formaction="/app/schede-contabili/9/elimina"', $html);
        $return = '?to=%2Fapp%2Fschede-contabili%3Fcentro_costo%255B0%255D%3DSede%26centro_costo%255B1%255D%3DBar%26stato%3Dcompletate';
        $this->assertStringContainsString('href="/app/schede-contabili/9' . $return . '"', $html);
        $this->assertStringContainsString('href="/app/schede-contabili/9/duplica' . $return . '"', $html);
        $this->assertStringContainsString('href="/app/schede-contabili/nuova' . $return . '"', $html);
        $this->assertStringContainsString('<a class="btn btn-ghost btn-sm" href="/app/schede-contabili">', $html);
        $this->assertStringContainsString('title="Riapri"', $html);
        $this->assertStringContainsString('aria-label="Riapri"', $html);
        $this->assertStringContainsString('btn-icon-only', $html);
        $this->assertStringContainsString('<option value="completate" selected>Completate</option>', $html);
        $this->assertStringContainsString('<input type="hidden" name="centro_costo[]" value="Bar">', substr($html, (int) strpos($html, 'deadline-pager-goto')));

        $bulk = substr($html, (int) strpos($html, 'data-ledger-select>'));
        $bulk = substr($bulk, 0, (int) strpos($bulk, '</form>'));
        $this->assertStringNotContainsString('<form', $bulk);
        $this->assertStringNotContainsString(' style=', substr($html, (int) strpos($html, 'ledger-select-bar'), 1400));

        $row['is_completed'] = 0;
        $open = $this->render([$row]);
        $this->assertStringContainsString('<tr class="ledger-row">', $open);
        $this->assertStringContainsString('title="Completata"', $open);
        $this->assertStringContainsString('aria-label="Completata"', $open);
        $this->assertStringContainsString('title="Visualizza"', $open);
        $this->assertStringContainsString('aria-label="Visualizza"', $open);
        $this->assertStringContainsString('data-record-url="/app/schede-contabili/9/dettaglio"', $open);
        $this->assertStringContainsString('title="Modifica"', $open);
        $this->assertStringContainsString('title="Duplica"', $open);
        $this->assertStringContainsString('aria-label="Duplica"', $open);
        $dupPos = strpos($open, 'title="Duplica"');
        $this->assertNotFalse($dupPos);
        $dupHtml = substr($open, (int) $dupPos, 500);
        $this->assertStringContainsString('<rect x="9" y="9" width="10" height="10" rx="1.5"/>', $dupHtml);
        $this->assertStringNotContainsString('M12 5v14M5 12h14', $dupHtml);
        $this->assertStringContainsString('title="Elimina"', $open);
        $this->assertStringContainsString('ledger-row-actions', $open);
        $this->assertStringNotContainsString('> Completata</button>', $open);
        $this->assertStringNotContainsString('> Modifica</a>', $open);
        $this->assertStringContainsString('href="/app/schede-contabili/9"', $open);
        $this->assertStringContainsString('href="/app/schede-contabili/9/duplica"', $open);
        $this->assertStringContainsString('href="/app/schede-contabili/nuova"', $open);
        $this->assertStringContainsString('<option value="" selected>Tutte (anche completate)</option>', $open);
    }

    public function testListOffersShareViaEmailAndWhatsApp(): void
    {
        $row = [
            'id' => 9,
            'user_id' => 7,
            'subject' => 'Alfa Srl',
            'invoice_on' => '2026-01-10',
            'description' => 'Fattura 10',
            'taxable_amount' => 100,
            'vat_amount' => 22,
            'total_amount' => 122,
            'debit_amount' => 122,
            'credit_amount' => 0,
            'balance' => 122,
            'collection_days' => 30,
            'payment_description' => 'Bonifico 30 gg',
            'cost_center' => 'Sede',
            'hide_from_family' => 0,
            'owner_name' => 'Ada',
        ];
        $html = $this->render([$row]);
        $body = "Fattura 10\nData: 10/01/2026\nImporto: 122,00 €\nSoggetto: Alfa Srl";
        $this->assertStringContainsString('title="Condividi"', $html);
        $this->assertStringContainsString('aria-label="Condividi"', $html);
        $this->assertStringContainsString('class="share-menu"', $html);
        $this->assertStringContainsString('mailto:?subject=' . e(rawurlencode('Scheda contabile: Fattura 10')) . '&body=' . e(rawurlencode($body)), $html);
        $this->assertStringContainsString('https://wa.me/?text=' . e(rawurlencode($body)), $html);
        $this->assertStringContainsString('Email', $html);
        $this->assertStringContainsString('WhatsApp', $html);
        $this->assertStringContainsString('title="Visualizza"', $html);
        $this->assertStringContainsString('title="Modifica"', $html);
        $this->assertStringContainsString('title="Duplica"', $html);
        $this->assertStringContainsString('title="Elimina"', $html);
        $this->assertStringContainsString('Subtotale Alfa Srl', $html);
    }

    /**
     * @param list<array<string, mixed>> $items
     * @param array<string, mixed> $filterOverrides
     */
    private function render(array $items, array $filterOverrides = [], int $pages = 1): string
    {
        $filters = array_merge(['from' => '', 'to' => '', 'user_id' => 0, 'q' => '', 'subject' => '', 'cost_centers' => [], 'supplier' => '', 'status' => ''], $filterOverrides);
        $shared = [];
        $subjects = ['Alfa Srl'];
        $costCenters = ['Bar', 'Sede'];
        $perPage = 25;
        $page = 1;
        $totalRows = count($items);
        $totalPages = $pages;
        $currentUserId = 7;
        $printUrl = '/app/schede-contabili?stampa=1';
        $filtered = $items;
        $authUser = ['id' => 7];
        ob_start();
        require dirname(__DIR__) . '/views/app/ledgers.php';

        return (string) ob_get_clean();
    }
}
