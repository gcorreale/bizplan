<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;

final class TransactionsViewTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
    }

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
        $this->assertStringContainsString('<th colspan="5">Totali</th>', $html);
        $this->assertStringContainsString('Seleziona tutti', $html);
        $this->assertStringContainsString('data-tx-bulk', $html);
        $this->assertStringContainsString('name="azione" value="elimina"', $html);
        $this->assertStringContainsString('title="Visualizza"', $html);
        $this->assertStringContainsString('aria-label="Visualizza"', $html);
        $this->assertStringContainsString('data-record-view', $html);
        $this->assertStringContainsString('data-record-url="/app/movimenti/1/dettaglio"', $html);
        $this->assertStringContainsString('title="Duplica"', $html);
        $this->assertStringContainsString('aria-label="Duplica"', $html);
        $this->assertStringContainsString('/duplica', $html);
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

    public function testFilteredListKeepsReturnPathOnRowActions(): void
    {
        $html = $this->render([
            [
                'id' => 9,
                'user_id' => 7,
                'type' => 'expense',
                'amount' => 12,
                'occurred_on' => '2026-12-24',
                'description' => 'Uscita',
                'category_name' => null,
                'owner_name' => 'Giuseppe',
                'account_name' => 'Bancoposta',
                'hide_from_family' => 0,
                'to_cash' => 0,
            ],
        ], false, [
            'type' => 'expense',
            'from' => '',
            'to' => '',
            'user_id' => 7,
            'q' => 'Uscita',
            'sort' => 'occurred_on',
            'dir' => 'desc',
            'when' => '',
            'category' => '',
        ]);

        $this->assertStringContainsString('name="to" value="/app/movimenti?', $html);
        $this->assertMatchesRegularExpression('/href="\/app\/movimenti\/9\?to=[^"]*type%3Dexpense/', $html);
        $this->assertMatchesRegularExpression('/href="\/app\/movimenti\/9\/duplica\?to=[^"]*q%3DUscita/', $html);
        $this->assertStringContainsString('href="/app/movimenti/nuovo?to=', $html);
        $this->assertStringContainsString('data-record-url="/app/movimenti/9/dettaglio"', $html);
        $this->assertStringContainsString('formaction="/app/movimenti/9/elimina"', $html);
        $bulk = substr($html, (int) strpos($html, 'data-tx-bulk>'));
        $bulk = substr($bulk, 0, (int) strpos($bulk, '</form>'));
        $this->assertStringNotContainsString('<form', $bulk);
    }

    public function testDuplicateFormPostsNewMovementWithSourceValues(): void
    {
        $transaction = [
            'id' => 12,
            'type' => 'expense',
            'amount' => '999.99',
            'occurred_on' => '2026-12-24',
            'description' => 'Uscita originale',
            'account_id' => 3,
            'category_id' => 4,
            'payment_method' => 'cash',
            'hide_from_family' => 1,
            'to_cash' => 0,
            'transfer_to_user_id' => null,
            'transfer_to_account_id' => null,
        ];
        $duplicating = true;
        $planned = false;
        $piggyEnabled = false;
        $presetType = '';
        $accounts = [['id' => 3, 'name' => 'Bancoposta']];
        $categories = [['id' => 4, 'name' => 'Casa']];
        $peers = [];
        $peerAccounts = [];
        $attachments = [];
        $sourceAttachments = 2;
        $backTo = '/app/movimenti?type=expense&q=Uscita';
        $authUser = ['name' => 'Giuseppe'];
        ob_start();
        require dirname(__DIR__) . '/views/app/transaction-form.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Duplica movimento', $html);
        $this->assertStringContainsString('action="/app/movimenti"', $html);
        $this->assertStringNotContainsString('action="/app/movimenti/12"', $html);
        $this->assertStringContainsString('name="duplicate_of" value="12"', $html);
        $this->assertStringContainsString('value="999.99"', $html);
        $this->assertStringContainsString('value="Uscita originale"', $html);
        $this->assertStringContainsString('value="2026-12-24"', $html);
        $this->assertStringContainsString('name="hide_from_family"', $html);
        $this->assertStringContainsString('checked', $html);
        $this->assertStringContainsString('allegati dell\'originale (2) non vengono copiati', $html);
        $this->assertStringContainsString('name="to" value="/app/movimenti?type=expense&amp;q=Uscita"', $html);
        $this->assertStringContainsString('href="/app/movimenti?type=expense&amp;q=Uscita"', $html);
        $this->assertStringContainsString('Registra', $html);
        $this->assertStringNotContainsString('Salva', $html);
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

    /**
     * @param list<array<string, mixed>> $items
     * @param array<string, mixed>|null $filters
     */
    private function render(array $items, bool $piggyEnabled, ?array $filters = null): string
    {
        $filters ??= [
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
