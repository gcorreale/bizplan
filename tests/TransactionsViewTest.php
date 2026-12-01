<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;

final class TransactionsViewTest extends TestCase
{
    public function testTableSplitsAmountsByTypeAndShowsTotals(): void
    {
        $html = $this->render([
            [
                'id' => 1,
                'user_id' => 7,
                'type' => 'income',
                'amount' => 200,
                'occurred_on' => '2026-10-21',
                'description' => 'Stipendio',
                'category_name' => null,
                'owner_name' => 'Giuseppe',
                'account_name' => 'Poste',
                'hide_from_family' => 0,
                'to_cash' => 0,
            ],
            [
                'id' => 2,
                'user_id' => 7,
                'type' => 'expense',
                'amount' => 40,
                'occurred_on' => '2026-10-22',
                'description' => 'Spesa',
                'category_name' => 'Casa',
                'owner_name' => 'Giuseppe',
                'account_name' => 'Poste',
                'hide_from_family' => 0,
                'to_cash' => 0,
            ],
            [
                'id' => 3,
                'user_id' => 7,
                'type' => 'transfer',
                'amount' => 50,
                'occurred_on' => '2026-10-23',
                'description' => 'Trasferimento',
                'category_name' => null,
                'owner_name' => 'Giuseppe',
                'account_name' => 'Poste',
                'hide_from_family' => 0,
                'to_cash' => 0,
            ],
            [
                'id' => 4,
                'user_id' => 7,
                'type' => 'savings',
                'amount' => 30,
                'occurred_on' => '2026-10-24',
                'description' => 'Versamento',
                'category_name' => null,
                'owner_name' => 'Giuseppe',
                'account_name' => 'Poste',
                'hide_from_family' => 0,
                'to_cash' => 0,
            ],
        ], true);

        $this->assertStringContainsString('Entrate', $html);
        $this->assertStringContainsString('>Uscite</th>', $html);
        $this->assertStringContainsString('>Trasferimenti</th>', $html);
        $this->assertStringContainsString('>Salvadanaio</th>', $html);
        $this->assertStringContainsString('<th colspan="4">Totali</th>', $html);
        $this->assertStringContainsString('+200,00 €', $html);
        $this->assertStringContainsString('−40,00 €', $html);
        $this->assertStringContainsString('>50,00 €<', $html);
        $this->assertStringContainsString('−30,00 €', $html);
        $this->assertStringContainsString('amt-in', $html);
        $this->assertStringContainsString('amt-out', $html);
    }

    public function testSalvadanaioColumnIsHiddenWhenPiggyIsOff(): void
    {
        $html = $this->render([
            [
                'id' => 1,
                'user_id' => 7,
                'type' => 'expense',
                'amount' => 10,
                'occurred_on' => '2026-10-21',
                'description' => 'Caffè',
                'category_name' => null,
                'owner_name' => 'Giuseppe',
                'account_name' => 'Poste',
                'hide_from_family' => 0,
                'to_cash' => 0,
            ],
        ], false);

        $this->assertStringNotContainsString('>Salvadanaio</th>', $html);
        $this->assertStringContainsString('Entrate', $html);
        $this->assertStringContainsString('>Uscite</th>', $html);
        $this->assertStringContainsString('>Trasferimenti</th>', $html);
    }

    public function testFormAllowsFileAndPhotoUpload(): void
    {
        $transaction = null;
        $planned = false;
        $piggyEnabled = false;
        $presetType = '';
        $accounts = [];
        $categories = [];
        $peers = [];
        $peerAccounts = [];
        $attachments = [];
        $authUser = ['name' => 'Giuseppe'];
        ob_start();
        require dirname(__DIR__) . '/views/app/transaction-form.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('enctype="multipart/form-data"', $html);
        $this->assertStringContainsString('name="attachments[]"', $html);
        $this->assertStringContainsString('upload-panel', $html);
        $this->assertStringContainsString('Trascina qui o clicca per scegliere', $html);
        $this->assertStringContainsString('data-upload-form', $html);
        $this->assertStringContainsString('anche foto da smartphone', $html);
        $this->assertStringNotContainsString('name="camera"', $html);
        $this->assertStringNotContainsString('capture="environment"', $html);
    }

    /** @param list<array<string, mixed>> $items */
    private function render(array $items, bool $piggyEnabled): string
    {
        $filters = [
            'type' => '',
            'from' => '',
            'to' => '',
            'user_id' => 0,
            'q' => '',
            'sort' => 'occurred_on',
            'dir' => 'desc',
            'when' => '',
            'category' => '',
        ];
        $shared = [['id' => 7, 'name' => 'Giuseppe']];
        $categoryNames = [];
        $authUser = ['id' => 7];
        ob_start();
        require dirname(__DIR__) . '/views/app/transactions.php';

        return (string) ob_get_clean();
    }
}
