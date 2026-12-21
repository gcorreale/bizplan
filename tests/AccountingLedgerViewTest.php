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
        $this->assertStringContainsString('gg incasso', $html);
        $this->assertStringContainsString('Descrizione pagamento', $html);
        $this->assertStringContainsString('122,00 €', $html);
        $this->assertStringContainsString('72,00 €', $html);
        $this->assertStringContainsString('Nuova Scheda contabile', $html);
        $this->assertSame(1, substr_count($html, 'Soggetto: Alfa Srl'));
    }

    /** @param list<array<string, mixed>> $items */
    private function render(array $items): string
    {
        $filters = ['from' => '', 'to' => '', 'user_id' => 0, 'q' => '', 'subject' => '', 'cost_center' => ''];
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
