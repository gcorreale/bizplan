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
        $this->assertStringContainsString('name="ritenuta"', $html);
        $this->assertSame(1, substr_count($html, 'Soggetto: Alfa Srl'));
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
        $this->assertStringContainsString('220,00 €', $html);
        $this->assertStringContainsString('200,00 €', $html);
        $this->assertStringContainsString('1.020,00 €', $html);
        $this->assertStringContainsString('data-ledger-form', $html);
        $this->assertStringContainsString('ledger-amounts-row', $html);
        $this->assertStringContainsString('ledger-pay-row', $html);
        $this->assertStringContainsString('Descrizione pagamento', $html);
        $this->assertStringNotContainsString('<script', $html);
    }

    /** @param list<array<string, mixed>> $items */
    private function render(array $items): string
    {
        $filters = ['from' => '', 'to' => '', 'user_id' => 0, 'q' => '', 'subject' => '', 'cost_center' => '', 'withholding' => ''];
        $shared = [];
        $subjects = ['Alfa Srl'];
        $costCenters = ['Sede'];
        $perPage = 25;
        $page = 1;
        $totalRows = count($items);
        $totalPages = 1;
        $currentUserId = 7;
        $printUrl = '/app/schede-contabili?stampa=1';
        $filtered = $items;
        $authUser = ['id' => 7];
        ob_start();
        require dirname(__DIR__) . '/views/app/ledgers.php';

        return (string) ob_get_clean();
    }
}
