<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Models\Deadline;
use App\Models\Household;
use App\Models\User;

final class DeadlineTest extends DatabaseTestCase
{
    public function testMigrationCreatesDeadlinesAndPaymentMethod(): void
    {
        $tables = array_column(Database::fetchAll("SELECT name FROM sqlite_master WHERE type = 'table'"), 'name');
        $this->assertContains('deadlines', $tables);
        $txCols = array_column(Database::fetchAll('PRAGMA table_info(transactions)'), 'name');
        $this->assertContains('payment_method', $txCols);
        $deadlineCols = array_column(Database::fetchAll('PRAGMA table_info(deadlines)'), 'name');
        $this->assertContains('alert_muted', $deadlineCols);
        $this->assertContains('is_active', $deadlineCols);
        $this->assertContains('payment_method', $deadlineCols);
        $this->assertContains('installment_number', $deadlineCols);
        $this->assertContains('installment_total', $deadlineCols);
        $this->assertContains('installment_group_id', $deadlineCols);
        $this->assertContains('recipient', $deadlineCols);
        $this->assertContains('recipient_type', $deadlineCols);
        $this->assertContains('payer_mode', $deadlineCols);
        $this->assertContains('payer_user_id', $deadlineCols);
        $this->assertContains('payer_other', $deadlineCols);
        $this->assertContains('is_completed', $deadlineCols);
        $this->assertContains('prevent_auto_complete', $deadlineCols);
        $this->assertContains('is_archived', $deadlineCols);
        $this->assertContains('archive_folder_id', $deadlineCols);
        $this->assertContains('archived_at', $deadlineCols);
        $this->assertContains('remind_from', $deadlineCols);
        $this->assertContains('remind_to', $deadlineCols);
        $this->assertContains('remind_all_day', $deadlineCols);
        $this->assertContains('url', $deadlineCols);
        $tables = array_column(Database::fetchAll("SELECT name FROM sqlite_master WHERE type = 'table'"), 'name');
        $this->assertContains('deadline_archive_folders', $tables);
        $this->assertContains('deadline_attachments', $tables);
    }

    public function testDeadlineFormHasAttachmentFieldOnCreateAndEdit(): void
    {
        $deadline = null;
        $old = [];
        $errors = [];
        $people = [];
        $currentUserId = 1;
        $attachments = [];
        ob_start();
        require dirname(__DIR__) . '/views/app/deadline-form.php';
        $create = (string) ob_get_clean();
        $this->assertStringContainsString('enctype="multipart/form-data"', $create);
        $this->assertStringContainsString('name="attachments[]"', $create);
        $this->assertStringContainsString('id="deadline-attachments"', $create);
        $this->assertStringContainsString('name="url"', $create);

        $deadline = [
            'id' => 9,
            'title' => 'Bolletta',
            'due_on' => '2026-12-20',
            'user_id' => 1,
            'shared_with_family' => 1,
            'url' => 'https://example.test/bolletta',
        ];
        $attachments = [[
            'id' => 3,
            'original_name' => 'fattura.pdf',
            'path' => '/uploads/deadlines/abc.pdf',
        ]];
        $canEditDeadline = true;
        ob_start();
        require dirname(__DIR__) . '/views/app/deadline-form.php';
        $edit = (string) ob_get_clean();
        $this->assertStringContainsString('fattura.pdf', $edit);
        $this->assertStringContainsString('/app/scadenze/9/allegati/3', $edit);
        $this->assertStringContainsString('name="remove_attachments[]"', $edit);
        $this->assertStringContainsString('name="url"', $edit);
        $this->assertStringContainsString('href="https://example.test/bolletta"', $edit);

        $canEditDeadline = false;
        ob_start();
        require dirname(__DIR__) . '/views/app/deadline-form.php';
        $view = (string) ob_get_clean();
        $this->assertStringContainsString('fattura.pdf', $view);
        $this->assertStringNotContainsString('name="attachments[]"', $view);
        $this->assertStringNotContainsString('name="remove_attachments[]"', $view);
    }

    public function testDeadlineAttachmentRoundTripAndTrash(): void
    {
        $uid = $this->user('AdaFile', 'ada-deadline-file@example.test');
        Household::ensure($uid);
        $id = Deadline::create([
            'user_id' => $uid,
            'title' => 'Con allegato',
            'due_on' => '2026-12-21',
            'is_active' => 1,
            'shared_with_family' => 0,
        ]);
        $dir = \App\Core\App::path('public/uploads/deadlines');
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $relative = '/uploads/deadlines/demo-scadenza.txt';
        file_put_contents(\App\Core\App::path('public' . $relative), "scadenza\n");
        Deadline::addAttachment($id, $uid, [
            'path' => $relative,
            'mime' => 'text/plain',
            'size' => 9,
            'original' => 'demo-scadenza.txt',
        ]);
        $this->assertCount(1, Deadline::attachments($id));
        $row = Deadline::find($id);
        $this->assertNotNull($row);
        \App\Services\Trash::discardDeadline($row, $uid);
        $this->assertNull(Deadline::find($id));
        $this->assertCount(0, Deadline::attachments($id));
        $trash = Database::fetch('SELECT id FROM trash_items WHERE user_id = ? AND entity_type = ?', [$uid, 'deadline']);
        $this->assertNotNull($trash);
        \App\Services\Trash::restore((int) $trash['id'], $uid);
        $restored = Database::fetch('SELECT id FROM deadlines WHERE user_id = ? AND title = ?', [$uid, 'Con allegato']);
        $this->assertNotNull($restored);
        $this->assertCount(1, Deadline::attachments((int) $restored['id']));
        @unlink(\App\Core\App::path('public' . $relative));
    }

    public function testListedAndCalendarHideInactiveAndPrivateOfOthers(): void
    {
        [$ada, $bea] = $this->family();
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Bolletta Ada privata',
            'due_on' => '2026-11-10',
            'is_active' => 1,
            'shared_with_family' => 0,
        ]);
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Mutuo condiviso',
            'due_on' => '2026-11-12',
            'is_active' => 1,
            'shared_with_family' => 1,
        ]);
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Vecchia',
            'due_on' => '2026-11-05',
            'is_active' => 0,
            'shared_with_family' => 1,
        ]);
        Deadline::create([
            'user_id' => $bea,
            'title' => 'Assicurazione Bea',
            'due_on' => '2026-11-15',
            'is_active' => 1,
            'shared_with_family' => 0,
        ]);

        $ids = Household::memberIds($ada);
        // Il referente vede anche le scadenze private dei sottoutenti.
        $this->assertEqualsCanonicalizing(
            ['Bolletta Ada privata', 'Mutuo condiviso', 'Vecchia', 'Assicurazione Bea'],
            array_column(Deadline::listed($ids, $ada), 'title')
        );
        $this->assertEqualsCanonicalizing(
            ['Mutuo condiviso', 'Assicurazione Bea'],
            array_column(Deadline::listed($ids, $bea, false), 'title')
        );
        $this->assertEqualsCanonicalizing(
            ['Mutuo condiviso', 'Assicurazione Bea'],
            array_column(Deadline::inRange($ids, '2026-11-01', '2026-11-30', $bea), 'title')
        );
        $this->assertEqualsCanonicalizing(
            ['Bolletta Ada privata', 'Mutuo condiviso', 'Assicurazione Bea'],
            array_column(Deadline::inRange($ids, '2026-11-01', '2026-11-30', $ada), 'title')
        );
    }

    public function testAlertingFindsNearPastAndCanBeMuted(): void
    {
        $uid = $this->user('Giuseppe', 'giuseppe-deadline@example.test');
        Household::ensure($uid);
        $past = Deadline::create([
            'user_id' => $uid,
            'title' => 'Oltre data',
            'due_on' => '2026-11-20',
            'is_active' => 1,
            'alert_muted' => 0,
            'remind_before_minutes' => 0,
        ]);
        Deadline::create([
            'user_id' => $uid,
            'title' => 'Vicina',
            'due_on' => '2026-11-27',
            'is_active' => 1,
            'alert_muted' => 0,
            'remind_before_minutes' => 1440, // reminder dal 26/11
        ]);
        Deadline::create([
            'user_id' => $uid,
            'title' => 'Lontana',
            'due_on' => '2026-12-20',
            'is_active' => 1,
            'alert_muted' => 0,
            'remind_before_minutes' => 0,
        ]);
        Deadline::create([
            'user_id' => $uid,
            'title' => 'Silenziosa',
            'due_on' => '2026-11-21',
            'is_active' => 1,
            'alert_muted' => 1,
            'remind_before_minutes' => 0,
        ]);
        Deadline::create([
            'user_id' => $uid,
            'title' => 'Troppo presto',
            'due_on' => '2027-01-15',
            'is_active' => 1,
            'alert_muted' => 0,
            'remind_before_minutes' => 0,
        ]);

        // Il filtro SQL usa $today; il reminder della "Vicina" parte 1 giorno prima.
        $titles = array_column(Deadline::alerting([$uid], $uid, '2026-11-26'), 'title');
        $this->assertEqualsCanonicalizing(['Oltre data', 'Vicina'], $titles);

        Deadline::updateById($past, ['alert_muted' => 1]);
        $after = array_column(Deadline::alerting([$uid], $uid, '2026-11-26'), 'title');
        $this->assertSame(['Vicina'], $after);
    }

    public function testZeroMinuteRemindDoesNotAlertFutureSoonDeadlines(): void
    {
        $uid = $this->user('Zero', 'zero-remind-deadline@example.test');
        Household::ensure($uid);
        $today = date('Y-m-d');
        $soon = (new \DateTimeImmutable($today))->modify('+2 days')->format('Y-m-d');
        Deadline::create([
            'user_id' => $uid,
            'title' => 'Oggi zero',
            'due_on' => $today,
            'is_active' => 1,
            'alert_muted' => 0,
            'is_completed' => 0,
            'remind_before_minutes' => 0,
            'remind_all_day' => 1,
        ]);
        $soonId = Deadline::create([
            'user_id' => $uid,
            'title' => 'Vicina zero',
            'due_on' => $soon,
            'is_active' => 1,
            'alert_muted' => 0,
            'is_completed' => 0,
            'remind_before_minutes' => 0,
            'remind_all_day' => 1,
        ]);

        $titles = array_column(Deadline::alerting([$uid], $uid, $today), 'title');
        $this->assertSame(['Oggi zero'], $titles);
        $this->assertFalse(Deadline::isRemindingNow(Deadline::find($soonId) ?? []));
    }

    public function testDeadlinesListKeepsSoonLabelWithoutAlarmChrome(): void
    {
        $today = date('Y-m-d');
        $soon = (new \DateTimeImmutable($today))->modify('+2 days')->format('Y-m-d');
        $items = [[
            'id' => 21,
            'user_id' => 7,
            'title' => 'bbbbbbb',
            'description' => '',
            'due_on' => $soon,
            'amount' => 20,
            'color' => '#C45C26',
            'is_active' => 1,
            'alert_muted' => 0,
            'shared_with_family' => 0,
            'is_completed' => 0,
            'remind_before_minutes' => 0,
            'remind_all_day' => 1,
            'owner_name' => 'Giuseppe',
        ]];
        $alerts = [];
        $currentUserId = 7;
        $authUser = ['id' => 7];
        $showMonthTotal = false;
        $month = substr($today, 0, 7);
        $monthTotal = ['total' => 0.0, 'count' => 0, 'with_amount' => 0];
        $monthOptions = [];
        $recipientFilter = '';
        $payerFilter = '';
        $amountFilter = '';
        $statusFilter = 'aperte';
        $perPage = 25;
        $page = 1;
        $totalRows = 1;
        $totalPages = 1;
        $chi = 'famiglia';
        $scopeLabel = 'Tutta l\'azienda';
        $shared = [['id' => 7, 'name' => 'Giuseppe']];
        $canEditDeadlines = true;
        $printUrl = '/app/scadenze?stampa=1';
        ob_start();
        require dirname(__DIR__) . '/views/app/deadlines.php';
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('bbbbbbb', $html);
        $this->assertStringContainsString('Vicina', $html);
        $this->assertStringContainsString('deadline-row is-soon', $html);
        $this->assertStringNotContainsString('deadline-row is-soon is-alerting', $html);
        $this->assertStringNotContainsString('Disattiva allarme', $html);
        $this->assertStringContainsString('L’allarme (campanello e riga evidenziata)', $html);
    }

    public function testRemindBeforeOptionsAndForms(): void
    {
        $this->assertSame('1h prima', remind_before_label(60));
        $this->assertSame(1440, remind_before_normalize('1440'));
        $this->assertSame(0, remind_before_normalize(999));
        $this->assertSame(-1, remind_before_range_minutes());
        $this->assertSame(-1, remind_before_normalize('-1'));
        $this->assertSame('Dal .. al', remind_before_label(-1));
        $this->assertSame(
            'Dal 01/12/2026 al 05/12/2026',
            remind_before_label(-1, ['remind_from' => '2026-12-01', 'remind_to' => '2026-12-05'])
        );
        $this->assertSame('2026-12-01', remind_datetime_normalize('2026-12-01', true));
        $this->assertSame('2026-12-01 09:30:00', remind_datetime_normalize('2026-12-01 09:30', false));

        $deadline = null;
        $old = [];
        $errors = [];
        $people = [];
        $currentUserId = 1;
        ob_start();
        require dirname(__DIR__) . '/views/app/deadline-form.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Ricorda', $html);
        $this->assertStringContainsString('remind-pills', $html);
        $this->assertStringContainsString('0 min', $html);
        $this->assertStringContainsString('24 h', $html);
        $this->assertStringContainsString('Dal..al', $html);
        $this->assertStringContainsString('name="remind_before_minutes"', $html);
        $this->assertStringContainsString('Ricorda tutto il giorno', $html);
        $this->assertStringContainsString('name="remind_all_day"', $html);
        $this->assertStringContainsString('name="remind_from_date"', $html);
        $this->assertStringContainsString('name="remind_to_date"', $html);
        $this->assertMatchesRegularExpression('/name="remind_all_day"[^>]*checked/', $html);

        $layout = (string) file_get_contents(dirname(__DIR__) . '/views/layouts/app.php');
        $this->assertStringContainsString("'Dashboard'", $layout);
        $this->assertStringNotContainsString("'Panoramica'", $layout);
    }

    public function testArchiveExcludesFromActiveListsAndAlerts(): void
    {
        $uid = $this->user('Archivio', 'archivio-deadline@example.test');
        Household::ensure($uid);
        $openId = Deadline::create([
            'user_id' => $uid,
            'title' => 'Attiva',
            'due_on' => '2026-11-20',
            'is_active' => 1,
            'alert_muted' => 0,
            'remind_before_minutes' => 0,
            'remind_all_day' => 1,
        ]);
        $archivedId = Deadline::create([
            'user_id' => $uid,
            'title' => 'In archivio',
            'due_on' => '2026-11-21',
            'is_active' => 1,
            'alert_muted' => 0,
            'remind_before_minutes' => 0,
            'remind_all_day' => 1,
            'is_archived' => 1,
            'archived_at' => '2026-11-01 10:00:00',
        ]);
        $folderId = \App\Models\DeadlineArchiveFolder::findOrCreateByName($uid, 'Bollette 2025');
        Deadline::updateById($archivedId, ['archive_folder_id' => $folderId]);

        $titles = array_column(Deadline::listed([$uid], $uid), 'title');
        $this->assertSame(['Attiva'], $titles);
        $this->assertEqualsCanonicalizing(
            ['In archivio'],
            array_column(Deadline::listed([$uid], $uid, true, ['status' => 'archived']), 'title')
        );
        $this->assertEqualsCanonicalizing(
            ['Attiva'],
            array_column(Deadline::inRange([$uid], '2026-11-01', '2026-11-30', $uid), 'title')
        );
        $alertTitles = array_column(Deadline::alerting([$uid], $uid, '2026-11-26'), 'title');
        $this->assertSame(['Attiva'], $alertTitles);
        $this->assertFalse(Deadline::isRemindingNow(Deadline::find($archivedId) ?? [], strtotime('2026-11-26 12:00:00')));

        Deadline::updateById($openId, [
            'is_archived' => 1,
            'archive_folder_id' => $folderId,
            'archived_at' => '2026-11-26 12:00:00',
            'alert_muted' => 1,
        ]);
        $this->assertSame([], array_column(Deadline::listed([$uid], $uid, false), 'title'));
        $restored = Deadline::listed([$uid], $uid, true, ['status' => 'archived', 'archive_folder_id' => $folderId]);
        $this->assertCount(2, $restored);
        $this->assertSame('Bollette 2025', (string) ($restored[0]['archive_folder_name'] ?? ''));
    }

    public function testRemindRangeAndAllDayLogic(): void
    {
        $uid = $this->user('Range', 'range-deadline@example.test');
        Household::ensure($uid);
        $rangeId = Deadline::create([
            'user_id' => $uid,
            'title' => 'Intervallo',
            'due_on' => '2026-12-20',
            'is_active' => 1,
            'alert_muted' => 0,
            'remind_before_minutes' => remind_before_range_minutes(),
            'remind_from' => '2026-12-01',
            'remind_to' => '2026-12-05',
            'remind_all_day' => 1,
        ]);
        $timedId = Deadline::create([
            'user_id' => $uid,
            'title' => 'Orario',
            'due_on' => '2026-12-20',
            'is_active' => 1,
            'alert_muted' => 0,
            'remind_before_minutes' => remind_before_range_minutes(),
            'remind_from' => '2026-12-10 09:00:00',
            'remind_to' => '2026-12-10 11:00:00',
            'remind_all_day' => 0,
        ]);
        $minutesId = Deadline::create([
            'user_id' => $uid,
            'title' => '24h',
            'due_on' => '2026-12-02',
            'is_active' => 1,
            'alert_muted' => 0,
            'remind_before_minutes' => 1440,
            'remind_all_day' => 1,
        ]);

        $range = Deadline::find($rangeId) ?? [];
        $this->assertTrue(Deadline::isRemindingNow($range, strtotime('2026-12-03 15:00:00')));
        $this->assertFalse(Deadline::isRemindingNow($range, strtotime('2026-11-30 12:00:00')));
        $this->assertFalse(Deadline::isRemindingNow($range, strtotime('2026-12-06 00:00:01')));

        $timed = Deadline::find($timedId) ?? [];
        $this->assertTrue(Deadline::isRemindingNow($timed, strtotime('2026-12-10 10:00:00')));
        $this->assertFalse(Deadline::isRemindingNow($timed, strtotime('2026-12-10 08:00:00')));
        $this->assertFalse(Deadline::isRemindingNow($timed, strtotime('2026-12-10 12:00:00')));

        $alerts = array_column(Deadline::alerting([$uid], $uid, '2026-12-03'), 'title');
        $this->assertContains('Intervallo', $alerts);
        $this->assertContains('24h', $alerts);
        $this->assertNotContains('Orario', $alerts);
        unset($minutesId);
    }

    public function testPaymentMethodsHelper(): void
    {
        $methods = payment_methods();
        $this->assertSame('Contanti', $methods['cash']);
        $this->assertSame('Bancomat', $methods['debit']);
        $this->assertSame('Carta di credito', $methods['credit']);
        $this->assertSame('Bonifico', $methods['transfer']);
        $this->assertSame('Giroconto', $methods['giro']);
        $this->assertSame('Rate', $methods['installments']);
        $this->assertSame('Altro', $methods['other']);
        $this->assertSame('Bancomat', payment_method_label('debit'));
        $this->assertSame('', payment_method_label('unknown'));
        $this->assertSame('Rata 3/12', deadline_payment_label([
            'payment_method' => 'installments',
            'installment_number' => 3,
            'installment_total' => 12,
        ]));
        $this->assertSame(5, deadline_days_left('2026-12-01', '2026-11-26'));
        $this->assertSame('tra 5 giorni', deadline_days_label(5));
        $this->assertSame('oggi', deadline_days_label(0));
        $this->assertSame('scaduta da 2 giorni', deadline_days_label(-2));
        $this->assertSame('Mensile', installment_cadences()['monthly']);
        $this->assertSame('Bimestrale', installment_cadences()['bimonthly']);
        $this->assertSame(2, installment_cadence_months('bimonthly'));
        $this->assertSame('2027-01-15', installment_due_on('2026-11-15', 'bimonthly', 1));
        $this->assertSame('2027-02-15', installment_due_on('2026-11-15', 'quarterly', 1));
        $this->assertSame('2027-11-15', installment_due_on('2026-11-15', 'annual', 1));
    }

    public function testMonthTotalSumsActiveAmounts(): void
    {
        [$ada] = $this->family();
        $ids = Household::memberIds($ada);
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Bolletta',
            'due_on' => '2026-11-28',
            'amount' => 40.5,
            'is_active' => 1,
            'shared_with_family' => 0,
            'payment_method' => 'transfer',
        ]);
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Rata auto',
            'due_on' => '2026-11-30',
            'amount' => 120,
            'is_active' => 1,
            'shared_with_family' => 0,
            'payment_method' => 'installments',
            'installment_number' => 4,
            'installment_total' => 24,
        ]);
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Dicembre',
            'due_on' => '2026-12-05',
            'amount' => 99,
            'is_active' => 1,
            'shared_with_family' => 0,
        ]);
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Senza importo',
            'due_on' => '2026-11-15',
            'is_active' => 1,
            'shared_with_family' => 0,
        ]);
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Disattiva',
            'due_on' => '2026-11-10',
            'amount' => 500,
            'is_active' => 0,
            'shared_with_family' => 0,
        ]);

        $nov = Deadline::monthTotal($ids, $ada, '2026-11');
        $this->assertSame(2, $nov['with_amount']);
        $this->assertSame(3, $nov['count']);
        $this->assertEqualsWithDelta(160.5, $nov['total'], 0.001);
        $dec = Deadline::monthTotal($ids, $ada, '2026-12');
        $this->assertEqualsWithDelta(99.0, $dec['total'], 0.001);
    }

    public function testTransactionFormShowsPaymentMethodSelect(): void
    {
        $transaction = null;
        $old = [];
        $errors = [];
        $accounts = [['id' => 1, 'name' => 'Poste']];
        $categories = [['id' => 2, 'name' => 'Casa']];
        $peers = [];
        $peerAccounts = [];
        $piggyEnabled = false;
        $presetType = '';
        ob_start();
        require dirname(__DIR__) . '/views/app/transaction-form.php';
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('Modalità di pagamento', $html);
        $this->assertStringContainsString('Contanti', $html);
        $this->assertStringContainsString('Bancomat', $html);
        $this->assertStringContainsString('Carta di credito', $html);
        $this->assertStringContainsString('Bonifico', $html);
        $this->assertStringContainsString('Giroconto', $html);
        $this->assertStringContainsString('Rate', $html);
        $this->assertStringContainsString('Altro', $html);
        $this->assertStringContainsString('name="payment_method"', $html);
    }

    public function testDeadlineFormShowsPaymentAndInstallments(): void
    {
        $deadline = null;
        $old = [];
        $errors = [];
        ob_start();
        require dirname(__DIR__) . '/views/app/deadline-form.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Modalità di pagamento', $html);
        $this->assertStringContainsString('Rate', $html);
        $this->assertStringContainsString('Destinatario', $html);
        $this->assertStringContainsString('name="recipient"', $html);
        $this->assertStringContainsString('Tipo destinatario', $html);
        $this->assertStringContainsString('name="recipient_type"', $html);
        $this->assertStringContainsString('Centro di costo', $html);
        $this->assertLessThan(
            (int) strpos($html, 'name="cost_center"'),
            (int) strpos($html, 'name="recipient_type"')
        );
        $this->assertStringContainsString('Chi paga', $html);
        $this->assertStringContainsString('name="payer_choice"', $html);
        $this->assertStringContainsString('class="switch"', $html);
        $this->assertStringContainsString('name="payment_method"', $html);
        $this->assertStringContainsString('data-deadline-installments', $html);
        $this->assertStringContainsString('name="installment_total"', $html);
        $this->assertStringContainsString('name="installment_cadence"', $html);
        $this->assertStringContainsString('name="amount_mode"', $html);
        $this->assertStringContainsString('data-amount-it', $html);
        $this->assertStringContainsString('max="200"', $html);
        $this->assertStringContainsString('Ripeti l’importo', $html);
        $this->assertStringContainsString('Dividi l’importo', $html);
        $this->assertStringNotContainsString('name="installment_number"', $html);
        $this->assertStringContainsString('rata 1', $html);
    }

    public function testAmountItParseAndFormat(): void
    {
        $this->assertSame(5660.91, parse_amount_it('5.660,91'));
        $this->assertSame(100000.0, parse_amount_it('100.000'));
        $this->assertSame(100000.0, parse_amount_it('100000'));
        $this->assertSame(1234.5, parse_amount_it('1.234,5'));
        $this->assertSame(1000.5, parse_amount_it('1000.5'));
        $this->assertNull(parse_amount_it(''));
        $this->assertSame('5.660,91', format_amount_it(5660.91));
        $this->assertSame('100.000,00', format_amount_it(100000));
        $this->assertSame('5.660,91 €', money(5660.91));
    }

    public function testInstallmentAmountsRepeatAndDivide(): void
    {
        $this->assertSame([100.0, 100.0, 100.0], installment_amounts(100.0, 3, 'repeat'));
        $this->assertSame([33.34, 33.33, 33.33], installment_amounts(100.0, 3, 'divide'));
        $this->assertSame([null, null], installment_amounts(null, 2, 'divide'));
    }

    public function testAutoCompletePastAndPreventReopenLoop(): void
    {
        $uid = $this->user('Giuseppe', 'giuseppe-complete@example.test');
        Household::ensure($uid);
        $past = Deadline::create([
            'user_id' => $uid,
            'title' => 'Oltre data auto',
            'due_on' => '2026-11-20',
            'is_active' => 1,
            'is_completed' => 0,
            'prevent_auto_complete' => 0,
            'alert_muted' => 0,
        ]);
        $future = Deadline::create([
            'user_id' => $uid,
            'title' => 'Futura',
            'due_on' => '2026-12-01',
            'is_active' => 1,
            'is_completed' => 0,
        ]);
        $reopened = Deadline::create([
            'user_id' => $uid,
            'title' => 'Riaperta',
            'due_on' => '2026-11-18',
            'is_active' => 1,
            'is_completed' => 0,
            'prevent_auto_complete' => 1,
        ]);

        $n = Deadline::autoCompletePast([$uid], '2026-11-26');
        $this->assertSame(1, $n);
        $pastRow = Deadline::find($past);
        $this->assertSame(1, (int) $pastRow['is_completed']);
        $this->assertSame(1, (int) $pastRow['alert_muted']);
        $this->assertSame(0, (int) Deadline::find($future)['is_completed']);
        $this->assertSame(0, (int) Deadline::find($reopened)['is_completed']);

        $ids = Household::memberIds($uid);
        $this->assertSame(
            ['Riaperta', 'Futura'],
            array_column(Deadline::listed($ids, $uid, true, ['status' => 'open']), 'title')
        );
        $this->assertSame(
            ['Oltre data auto'],
            array_column(Deadline::listed($ids, $uid, true, ['status' => 'completed']), 'title')
        );
        $alerts = Deadline::alerting([$uid], $uid, '2026-11-26');
        $this->assertSame(['Riaperta'], array_column($alerts, 'title'));
    }

    public function testRecipientAndPayerFilters(): void
    {
        [$ada, $bea] = $this->family();
        $ids = Household::memberIds($ada);
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Luce',
            'due_on' => '2026-11-10',
            'amount' => 50,
            'is_active' => 1,
            'recipient' => 'Enel Energia',
            'payment_method' => 'transfer',
            'payer_mode' => 'self',
            'payer_user_id' => $ada,
        ]);
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Gas',
            'due_on' => '2026-11-12',
            'amount' => 40,
            'is_active' => 1,
            'recipient' => 'Italgas',
            'payer_mode' => 'other',
            'payer_other' => 'Nonno Mario',
        ]);
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Mutuo Bea',
            'due_on' => '2026-11-13',
            'is_active' => 1,
            'payer_mode' => 'member',
            'payer_user_id' => $bea,
        ]);
        $enel = Deadline::listed($ids, $ada, true, ['recipient' => 'enel']);
        $this->assertCount(1, $enel);
        $this->assertSame('Luce', $enel[0]['title']);
        $this->assertSame(['Gas'], array_column(Deadline::listed($ids, $ada, true, ['payer' => 'nonno']), 'title'));
        $this->assertSame(['Gas'], array_column(Deadline::listed($ids, $ada, true, ['payer' => 'altro']), 'title'));
        $this->assertSame(['Luce'], array_column(Deadline::listed($ids, $ada, true, ['payer' => 'io']), 'title'));
        $this->assertSame(['Mutuo Bea'], array_column(Deadline::listed($ids, $ada, true, ['payer' => 'Bea']), 'title'));
        $this->assertSame(['Mutuo Bea'], array_column(Deadline::listed($ids, $ada, true, ['title' => 'mutuo']), 'title'));
        $this->assertSame(['Luce'], array_column(Deadline::listed($ids, $ada, true, ['title' => 'Luce']), 'title'));
        $this->assertSame(
            ['Gas'],
            array_column(Deadline::listed($ids, $ada, true, ['date_from' => '2026-11-12', 'date_to' => '2026-11-12']), 'title')
        );
    }

    public function testSharedDeadlineShowsActionsForEditorAndDuplicateInstallmentsForm(): void
    {
        [$ada, $bea] = $this->family();
        $id = Deadline::create([
            'user_id' => $ada,
            'title' => 'Polizza condivisa',
            'due_on' => '2026-11-18',
            'amount' => 285,
            'payment_method' => 'installments',
            'installment_number' => 1,
            'installment_total' => 12,
            'is_active' => 1,
            'is_completed' => 0,
            'shared_with_family' => 1,
        ]);
        $accessible = Deadline::findAccessible($id, $bea, \App\Models\HouseholdAccess::ACTION_VIEW);
        $this->assertSame('Polizza condivisa', $accessible['title']);

        $items = [$accessible + ['owner_name' => 'Ada']];
        $alerts = [];
        $today = '2026-12-01';
        $currentUserId = $bea;
        $authUser = ['id' => $bea];
        $showMonthTotal = false;
        $month = '2026-12';
        $monthTotal = ['total' => 0.0, 'count' => 0, 'with_amount' => 0];
        $monthOptions = [];
        $titleFilter = '';
        $recipientFilter = '';
        $recipientTypeFilter = '';
        $payerFilter = '';
        $amountFilter = '';
        $statusFilter = 'aperte';
        $perPage = 25;
        $page = 1;
        $totalRows = 1;
        $totalPages = 1;
        $chi = 'famiglia';
        $scopeLabel = 'Tutta l\'azienda';
        $shared = [['id' => $ada, 'name' => 'Ada'], ['id' => $bea, 'name' => 'Bea']];
        $canEditDeadlines = true;
        $printUrl = '/app/scadenze?stampa=1';
        ob_start();
        require dirname(__DIR__) . '/views/app/deadlines.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('/completa', $html);
        $this->assertStringContainsString('Modifica', $html);
        $this->assertStringContainsString('title="Visualizza"', $html);
        $this->assertStringContainsString('data-record-view', $html);
        $this->assertStringContainsString('title="Duplica"', $html);
        $this->assertStringContainsString('aria-label="Duplica"', $html);
        $this->assertStringContainsString('btn-icon-only', $html);
        $this->assertStringContainsString('title="Disattiva"', $html);
        $this->assertStringContainsString('aria-label="Disattiva"', $html);
        $this->assertStringContainsString('/app/scadenze/' . $id . '/attiva', $html);
        $this->assertStringNotContainsString('data-deadline-active-toggle', $html);
        $this->assertStringNotContainsString('switch-sm', $html);
        $this->assertStringContainsString('Completata', $html);

        $deadline = null;
        $duplicating = true;
        $old = [
            'title' => 'Polizza condivisa',
            'due_on' => '2026-11-18',
            'amount' => 285,
            'payment_method' => 'installments',
            'installment_total' => 12,
            'installment_cadence' => 'monthly',
            'amount_mode' => 'repeat',
            'shared_with_family' => '1',
            'is_active' => '1',
            'is_completed' => '0',
        ];
        $errors = [];
        $people = $shared;
        $currentUserId = $bea;
        $canEditDeadline = true;
        ob_start();
        require dirname(__DIR__) . '/views/app/deadline-form.php';
        $dup = (string) ob_get_clean();
        $this->assertStringContainsString('Duplica scadenza', $dup);
        $this->assertStringContainsString('name="title"', $dup);
        $this->assertStringContainsString('name="amount"', $dup);
        $this->assertStringContainsString('name="recipient"', $dup);
        $this->assertStringContainsString('name="url"', $dup);
        $this->assertStringContainsString('name="installment_total"', $dup);
        $this->assertStringContainsString('name="installment_cadence"', $dup);
        $this->assertStringContainsString('Crea duplicato', $dup);
    }

    public function testPrintKeepsAmountAndRecipientFilters(): void
    {
        [$ada] = $this->family();
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Bolletta filtrata',
            'due_on' => '2026-12-10',
            'amount' => 88.5,
            'recipient' => 'Enel',
            'is_active' => 1,
            'is_completed' => 0,
            'shared_with_family' => 0,
        ]);
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Altra',
            'due_on' => '2026-12-11',
            'amount' => 10,
            'recipient' => 'Altro',
            'is_active' => 1,
            'is_completed' => 0,
            'shared_with_family' => 0,
        ]);
        $ids = Household::memberIds($ada);
        $filtered = Deadline::listed($ids, $ada, true, [
            'recipient' => 'Enel',
            'amount_raw' => '88,50',
            'amount' => 88.5,
            'status' => 'open',
        ]);
        $this->assertCount(1, $filtered);
        $this->assertSame('Bolletta filtrata', $filtered[0]['title']);

        $recipientFilter = 'Enel';
        $amountFilter = '88,50';
        $statusFilter = 'aperte';
        $printUrl = '/app/scadenze?' . http_build_query([
            'destinatario' => $recipientFilter,
            'importo' => $amountFilter,
            'stato' => $statusFilter,
            'chi' => 'famiglia',
            'stampa' => '1',
        ]);
        $items = $filtered;
        $alerts = [];
        $today = '2026-11-30';
        $currentUserId = $ada;
        $authUser = ['id' => $ada];
        $showMonthTotal = false;
        $month = '2026-11';
        $monthTotal = ['total' => 0.0, 'count' => 0, 'with_amount' => 0];
        $monthOptions = [];
        $payerFilter = '';
        $perPage = 25;
        $page = 1;
        $totalRows = 1;
        $totalPages = 1;
        $chi = 'famiglia';
        $scopeLabel = 'Tutta l\'azienda';
        $shared = [['id' => $ada, 'name' => 'Ada']];
        ob_start();
        require dirname(__DIR__) . '/views/app/deadlines-print.php';
        $printHtml = (string) ob_get_clean();
        $this->assertStringContainsString('Bolletta filtrata', $printHtml);
        $this->assertStringNotContainsString('Altra', $printHtml);
        $this->assertStringContainsString('Destinatario: Enel', $printHtml);
        $this->assertStringContainsString('Importo: 88,50', $printHtml);
    }

    public function testCostCenterFilterAndOptions(): void
    {
        [$ada] = $this->family();
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Bar luce',
            'due_on' => '2026-12-01',
            'cost_center' => 'Bar',
            'is_active' => 1,
            'is_completed' => 0,
            'shared_with_family' => 0,
        ]);
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Sede affitto',
            'due_on' => '2026-12-02',
            'cost_center' => 'Sede',
            'is_active' => 1,
            'is_completed' => 0,
            'shared_with_family' => 0,
        ]);
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Senza CdC',
            'due_on' => '2026-12-03',
            'cost_center' => '',
            'is_active' => 1,
            'is_completed' => 0,
            'shared_with_family' => 0,
        ]);
        $ids = Household::memberIds($ada);
        $this->assertSame(['Bar', 'Sede'], Deadline::costCenters($ids, $ada));
        $this->assertSame(
            ['Bar luce'],
            array_column(Deadline::listed($ids, $ada, true, ['cost_center' => 'Bar']), 'title')
        );
        $this->assertSame(
            ['Sede affitto'],
            array_column(Deadline::listed($ids, $ada, true, ['cost_center' => 'sede']), 'title')
        );

        $costCenterFilter = 'Bar';
        $costCenterOptions = Deadline::costCenters($ids, $ada);
        $items = Deadline::listed($ids, $ada, true, ['cost_center' => $costCenterFilter, 'status' => 'open']);
        $alerts = [];
        $today = '2026-11-30';
        $currentUserId = $ada;
        $authUser = ['id' => $ada];
        $showMonthTotal = false;
        $month = '2026-12';
        $monthTotal = ['total' => 0.0, 'count' => 0, 'with_amount' => 0];
        $monthOptions = [];
        $titleFilter = '';
        $dateFrom = '';
        $dateTo = '';
        $recipientFilter = '';
        $recipientTypeFilter = '';
        $payerFilter = '';
        $amountFilter = '';
        $statusFilter = 'aperte';
        $perPage = 25;
        $page = 1;
        $totalRows = 1;
        $totalPages = 1;
        $chi = 'famiglia';
        $scopeLabel = 'Tutta l\'azienda';
        $shared = [['id' => $ada, 'name' => 'Ada']];
        $canEditDeadlines = true;
        $printUrl = '/app/scadenze?' . http_build_query([
            'centro_costo' => $costCenterFilter,
            'stato' => $statusFilter,
            'chi' => 'famiglia',
            'stampa' => '1',
        ]);
        ob_start();
        require dirname(__DIR__) . '/views/app/deadlines.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('name="centro_costo[]"', $html);
        $this->assertStringContainsString('<input type="hidden" name="centro_costo[]" value="Bar">', $html);
        $this->assertStringContainsString('Bar luce', $html);
        $this->assertStringNotContainsString('Sede affitto', $html);
        $this->assertMatchesRegularExpression('/name="to" value="[^"]*centro_costo=Bar/', $html);
        $this->assertStringContainsString('centro_costo=Bar', $html);

        ob_start();
        require dirname(__DIR__) . '/views/app/deadlines-print.php';
        $printHtml = (string) ob_get_clean();
        $this->assertStringContainsString('Centro di costo: Bar', $printHtml);
        $this->assertStringContainsString('Bar luce', $printHtml);
        $this->assertStringNotContainsString('Sede affitto', $printHtml);

        $controller = new \App\Controllers\App\DeadlineController();
        $method = new \ReflectionMethod($controller, 'listUrlFromFilters');
        $method->setAccessible(true);
        $req = new \App\Core\Request('POST', '/app/scadenze/massive', [], [
            'centro_costo' => 'Bar',
            'stato' => 'tutte',
        ], []);
        $this->assertSame(
            '/app/scadenze?centro_costo=Bar&stato=tutte',
            $method->invoke($controller, $req)
        );
    }

    public function testMultipleCostCenterFilter(): void
    {
        [$ada] = $this->family();
        $due = date('Y-m-d', strtotime('+20 days'));
        foreach (['Bar luce' => 'Bar', 'Sede affitto' => 'Sede', 'Flotta bollo' => 'Flotta'] as $title => $center) {
            Deadline::create([
                'user_id' => $ada,
                'title' => $title,
                'due_on' => $due,
                'cost_center' => $center,
                'is_active' => 1,
                'is_completed' => 0,
                'shared_with_family' => 0,
            ]);
        }
        for ($i = 0; $i < 10; $i++) {
            Deadline::create([
                'user_id' => $ada,
                'title' => 'Rata ' . $i,
                'due_on' => $due,
                'cost_center' => 'Bar',
                'is_active' => 1,
                'is_completed' => 0,
                'shared_with_family' => 0,
            ]);
        }
        $ids = Household::memberIds($ada);
        $this->assertCount(12, Deadline::listed($ids, $ada, true, ['cost_centers' => ['Bar', 'sede']]));
        $this->assertCount(13, Deadline::listed($ids, $ada, true, ['cost_centers' => []]));

        $controller = new \App\Controllers\App\DeadlineController();
        if (session_status() !== PHP_SESSION_ACTIVE) {
            \App\Core\Session::start();
        }
        $_SESSION = [];
        \App\Core\Auth::loginUser(User::find($ada));
        $render = static function (array $query) use ($controller): string {
            try {
                $controller->index(new \App\Core\Request('GET', '/app/scadenze', $query, [], []));
            } catch (\App\Core\HttpFlowException $e) {
                return $e->body;
            }
            self::fail('index doveva terminare con html');
        };

        $query = ['centro_costo' => ['', 'Bar', 'sede', 'bar', 'Ignoto']];
        $html = $render($query);
        $this->assertStringContainsString('Bar luce', $html);
        $this->assertStringContainsString('Sede affitto', $html);
        $this->assertStringNotContainsString('Flotta bollo', $html);
        $this->assertSame(1, substr_count($html, '<input type="hidden" name="centro_costo[]" value="Bar">'));
        $this->assertSame(1, substr_count($html, '<input type="hidden" name="centro_costo[]" value="Sede">'));
        $this->assertStringNotContainsString('Ignoto', $html);
        $this->assertStringContainsString('<option value="Bar" hidden disabled>Bar</option>', $html);
        $this->assertStringContainsString('name="to" value="/app/scadenze?centro_costo%5B0%5D=Bar&amp;centro_costo%5B1%5D=Sede"', $html);
        $this->assertStringContainsString('href="/app/scadenze">Azzera</a>', $html);

        $combined = $render($query + ['titolo' => 'affitto']);
        $this->assertStringContainsString('Sede affitto', $combined);
        $this->assertStringNotContainsString('Bar luce', $combined);

        $paged = $render($query + ['per_page' => '10']);
        $this->assertStringContainsString('centro_costo%5B0%5D=Bar&amp;centro_costo%5B1%5D=Sede&amp;per_page=10&amp;page=2', $paged);
        $this->assertSame(2, substr_count($paged, '<input type="hidden" name="centro_costo[]" value="Sede">'));

        $print = $render($query + ['stampa' => '1']);
        $this->assertStringContainsString('Centri di costo: Bar, Sede', $print);
        $this->assertStringContainsString('Sede affitto', $print);
        $this->assertStringNotContainsString('Flotta bollo', $print);

        $single = $render(['centro_costo' => 'Flotta']);
        $this->assertStringContainsString('Flotta bollo', $single);
        $this->assertStringNotContainsString('Bar luce', $single);
        $this->assertStringContainsString('<input type="hidden" name="centro_costo[]" value="Flotta">', $single);

        $all = $render(['centro_costo' => ['']]);
        $this->assertStringContainsString('Flotta bollo', $all);
        $this->assertStringContainsString('Bar luce', $all);
        $this->assertStringNotContainsString('name="centro_costo[]" value=', $all);

        $method = new \ReflectionMethod($controller, 'listUrlFromFilters');
        $method->setAccessible(true);
        $req = new \App\Core\Request('POST', '/app/scadenze/massive', [], [
            'centro_costo' => ['', 'Bar', 'Sede'],
            'stato' => 'tutte',
        ], []);
        $this->assertSame(
            '/app/scadenze?centro_costo%5B0%5D=Bar&centro_costo%5B1%5D=Sede&stato=tutte',
            $method->invoke($controller, $req)
        );
    }

    public function testRecipientTypeFilter(): void
    {
        [$ada] = $this->family();
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Fornitura',
            'due_on' => '2026-12-01',
            'recipient_type' => 'fornitore',
            'is_active' => 1,
            'shared_with_family' => 0,
        ]);
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Mutuo',
            'due_on' => '2026-12-02',
            'recipient_type' => 'banca',
            'is_active' => 1,
            'shared_with_family' => 0,
        ]);
        $ids = Household::memberIds($ada);
        $this->assertSame(
            ['Fornitura'],
            array_column(Deadline::listed($ids, $ada, true, ['recipient_type' => 'fornitore']), 'title')
        );
    }

    public function testAmountFilterMatchesExactImporto(): void
    {
        [$ada] = $this->family();
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Rata 120',
            'due_on' => '2026-12-01',
            'amount' => 120,
            'is_active' => 1,
            'shared_with_family' => 0,
        ]);
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Rata 1.234,56',
            'due_on' => '2026-12-02',
            'amount' => 1234.56,
            'is_active' => 1,
            'shared_with_family' => 0,
        ]);
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Senza importo',
            'due_on' => '2026-12-03',
            'amount' => null,
            'is_active' => 1,
            'shared_with_family' => 0,
        ]);
        $ids = Household::memberIds($ada);
        $this->assertSame(
            ['Rata 120'],
            array_column(Deadline::listed($ids, $ada, true, ['amount_raw' => '120', 'amount' => 120.0]), 'title')
        );
        $this->assertSame(
            ['Rata 1.234,56'],
            array_column(Deadline::listed($ids, $ada, true, ['amount_raw' => '1.234,56', 'amount' => 1234.56]), 'title')
        );
        $this->assertSame(
            [],
            array_column(Deadline::listed($ids, $ada, true, ['amount_raw' => 'abc', 'amount' => null]), 'title')
        );
    }

    public function testInstallmentSeriesDates(): void
    {
        [$ada] = $this->family();
        $ids = Household::memberIds($ada);
        $group = 'grp-mutuo-test';

        Deadline::create([
            'user_id' => $ada,
            'title' => 'Mutuo',
            'due_on' => '2026-11-15',
            'amount' => 100,
            'is_active' => 1,
            'payment_method' => 'installments',
            'installment_number' => 1,
            'installment_total' => 3,
            'installment_group_id' => $group,
            'recipient' => 'Banca',
            'is_completed' => 1,
        ]);
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Mutuo',
            'due_on' => installment_due_on('2026-11-15', 'monthly', 1),
            'amount' => 100,
            'is_active' => 1,
            'payment_method' => 'installments',
            'installment_number' => 2,
            'installment_total' => 3,
            'installment_group_id' => $group,
            'recipient' => 'Banca',
        ]);
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Mutuo',
            'due_on' => installment_due_on('2026-11-15', 'monthly', 2),
            'amount' => 100,
            'is_active' => 1,
            'payment_method' => 'installments',
            'installment_number' => 3,
            'installment_total' => 3,
            'installment_group_id' => $group,
            'recipient' => 'Banca',
        ]);
        $banca = Deadline::listed($ids, $ada, true, ['recipient' => 'Banca']);
        $this->assertCount(3, $banca);
        // Aperte prima (is_completed ASC), poi la rata già pagata.
        $this->assertSame(['2026-12-15', '2027-01-15', '2026-11-15'], array_column($banca, 'due_on'));
        $this->assertSame($group, $banca[0]['installment_group_id']);
        $this->assertSame($group, $banca[2]['installment_group_id']);
        $this->assertSame(1, (int) $banca[0]['_series_paid']);
        $this->assertSame(2, (int) $banca[0]['_series_open']);
        $this->assertSame(3, (int) $banca[0]['_series_total']);
        $this->assertSame('1 pagata · 2 da pagare', deadline_installment_progress($banca[0]));
    }

    public function testDeadlinesPageAndSidebarLabel(): void
    {
        $layout = (string) file_get_contents(dirname(__DIR__) . '/views/layouts/app.php');
        $this->assertStringContainsString('AppMenu::visibleItems', $layout);
        $catalog = (string) file_get_contents(dirname(__DIR__) . '/app/Services/AppMenu.php');
        $this->assertStringContainsString("'deadlines', '/app/scadenze', 'Scadenze', 'bell'", $catalog);

        $items = [[
            'id' => 1,
            'user_id' => 7,
            'title' => 'Rata auto',
            'description' => '',
            'due_on' => '2026-11-20',
            'amount' => 120,
            'color' => '#C45C26',
            'is_active' => 1,
            'alert_muted' => 0,
            'shared_with_family' => 0,
            'payment_method' => 'installments',
            'installment_number' => 3,
            'installment_total' => 12,
            'recipient' => 'Dealer Auto',
            'is_completed' => 0,
            'owner_name' => 'Giuseppe',
        ]];
        $alerts = $items;
        $today = '2026-11-26';
        $currentUserId = 7;
        $authUser = ['id' => 7];
        $showMonthTotal = true;
        $month = '2026-11';
        $monthTotal = ['total' => 120.0, 'count' => 1, 'with_amount' => 1];
        $monthOptions = [['value' => '2026-11', 'label' => 'novembre 2026']];
        $recipientFilter = '';
        $payerFilter = '';
        $amountFilter = '';
        $statusFilter = 'tutte';
        $perPage = 25;
        $page = 1;
        $totalRows = 40;
        $totalPages = 2;
        $chi = 'famiglia';
        $scopeLabel = 'Tutta l\'azienda';
        $shared = [['id' => 7, 'name' => 'Giuseppe'], ['id' => 8, 'name' => 'Ada']];
        $canEditDeadlines = true;
        $printUrl = '/app/scadenze?destinatario=Dealer&importo=120&stato=tutte&chi=famiglia&stampa=1';
        ob_start();
        require dirname(__DIR__) . '/views/app/deadlines.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Rata auto', $html);
        $this->assertStringContainsString('Scaduta', $html);
        $this->assertStringNotContainsString('>Passata<', $html);
        $this->assertStringNotContainsString("'past' => 'Passata'", $html);
        $this->assertStringContainsString('scaduta da 6 giorni', $html);
        $this->assertStringContainsString('Centri di costo', $html);
        $this->assertStringContainsString('name="centro_costo[]"', $html);
        $this->assertStringContainsString('for="deadline-centro-costo"', $html);
        $this->assertStringContainsString('Rata 3/12', $html);
        $this->assertStringContainsString('Dealer Auto', $html);
        $this->assertStringContainsString('Totale mese', $html);
        $this->assertStringContainsString('Debiti da pagare', $html);
        $this->assertStringContainsString('Titolo', $html);
        $this->assertStringContainsString('name="titolo"', $html);
        $this->assertStringContainsString('for="deadline-titolo"', $html);
        $this->assertStringContainsString('name="dal"', $html);
        $this->assertStringContainsString('name="al"', $html);
        $this->assertStringContainsString('for="deadline-dal"', $html);
        $this->assertStringContainsString('for="deadline-al"', $html);
        $this->assertStringContainsString('Destinatario', $html);
        $this->assertStringContainsString('name="chi_paga"', $html);
        $this->assertStringContainsString('name="importo"', $html);
        $this->assertStringContainsString('for="deadline-importo"', $html);
        $this->assertStringContainsString('name="tipo_destinatario"', $html);
        $this->assertStringContainsString('Tipo destinatario', $html);
        $this->assertStringContainsString('deadline-search-layout', $html);
        $this->assertStringContainsString('deadline-search-row', $html);
        $this->assertStringContainsString('deadline-search-toolbar', $html);
        $this->assertStringContainsString('Risultati', $html);
        $this->assertStringContainsString('data-deadline-delete', $html);
        $this->assertStringContainsString('name="chi"', $html);
        $this->assertStringContainsString('name="stato"', $html);
        $this->assertStringContainsString('> Cerca</button>', $html);
        $this->assertStringNotContainsString('> Filtra</button>', $html);
        $this->assertStringContainsString('page-action-mobile-sticky', $html);
        $this->assertStringContainsString('deadline-pager-goto', $html);
        $this->assertStringContainsString('id="deadline-page-goto"', $html);
        $this->assertStringContainsString('name="page"', $html);
        $this->assertStringContainsString('>Vai</button>', $html);
        $this->assertStringContainsString('Completata', $html);
        $this->assertStringContainsString('/completa', $html);
        $this->assertStringContainsString('Solo io', $html);
        $this->assertStringContainsString('Tutta l\'azienda', $html);
        $this->assertStringContainsString('Tutti tranne me', $html);
        $this->assertStringContainsString('Ada', $html);
        $this->assertStringContainsString('Stampa', $html);
        $this->assertStringContainsString('data-print-sheet', $html);
        $this->assertStringContainsString('data-print-form="#deadline-filters"', $html);
        $this->assertStringContainsString('id="deadline-filters"', $html);
        $this->assertStringContainsString('stampa=1', $html);
        $this->assertStringContainsString('destinatario=Dealer', $html);
        $this->assertStringContainsString('importo=120', $html);
        $this->assertStringContainsString('data-deadline-sum-out', $html);
        $this->assertStringContainsString('Completa', $html);
        $this->assertStringContainsString('deadline-amount-col', $html);
        $this->assertStringContainsString('Tutte (anche completate)', $html);
        $this->assertStringContainsString('Condividi con l\'azienda', $html);
        $this->assertStringContainsString('Non condividere', $html);
        $this->assertStringContainsString('Annulla', $html);
        $this->assertStringContainsString('Elimina', $html);
        $this->assertStringContainsString('value="completa"', $html);
        $this->assertStringContainsString('name="azione" value="riapri" data-confirm="Riaprire le scadenze selezionate?"', $html);
        $this->assertLessThan(strpos($html, 'value="riapri"'), strpos($html, 'value="completa"'));
        $this->assertStringContainsString('value="condividi"', $html);
        $this->assertStringContainsString('value="nascondi"', $html);
        $this->assertStringContainsString('value="archivia"', $html);
        $this->assertStringContainsString('value="elimina"', $html);
        $this->assertStringContainsString('Archiviate', $html);
        $this->assertStringContainsString('Archivia', $html);
        $this->assertStringContainsString('data-deadline-archive-folder', $html);
        $this->assertStringContainsString('title="Duplica"', $html);
        $this->assertStringContainsString('aria-label="Duplica"', $html);
        $this->assertStringContainsString('btn-icon-only', $html);
        $this->assertStringContainsString('is-ringing', $html);
        $this->assertStringContainsString('title="Disattiva"', $html);
        $this->assertStringContainsString('aria-label="Disattiva"', $html);
        $this->assertStringContainsString('/attiva', $html);
        $this->assertStringNotContainsString('data-deadline-active-toggle', $html);
        $this->assertStringNotContainsString('switch-sm', $html);
        $this->assertStringNotContainsString('class="switch', $html);
        $this->assertStringContainsString('recipient', (string) file_get_contents(dirname(__DIR__) . '/database/schema.sql'));
        $this->assertStringContainsString('is_completed', (string) file_get_contents(dirname(__DIR__) . '/database/schema.sql'));
        $this->assertSame('Io', deadline_payer_label(['payer_mode' => 'self'], 7, []));
        $this->assertSame('Nonno', deadline_payer_label(['payer_mode' => 'other', 'payer_other' => 'Nonno'], 7, []));
        $this->assertSame('Ada', deadline_payer_label(
            ['payer_mode' => 'member', 'payer_user_id' => 8],
            7,
            [['id' => 8, 'name' => 'Ada']]
        ));
    }

    public function testSafeAppPathRejectsOpenRedirects(): void
    {
        $this->assertSame('/app/scadenze?titolo=x&page=2', safe_app_path('/app/scadenze?titolo=x&page=2', '/app/scadenze'));
        $this->assertSame('/app', safe_app_path('/app', '/app/scadenze'));
        $this->assertSame('/app/scadenze', safe_app_path('https://evil.example/phish', '/app/scadenze'));
        $this->assertSame('/app/scadenze', safe_app_path('//evil.example/phish', '/app/scadenze'));
        $this->assertSame('/app/scadenze', safe_app_path('/login', '/app/scadenze'));
        $this->assertSame('/app/scadenze', safe_app_path('/application', '/app/scadenze'));
        $this->assertSame('/app/scadenze', safe_app_path(" /app/scadenze\r\nLocation: https://evil.example", '/app/scadenze'));
    }

    public function testListAndFormKeepFiltersAfterEditActions(): void
    {
        $items = [[
            'id' => 42,
            'user_id' => 7,
            'title' => 'Filtro test',
            'description' => '',
            'due_on' => '2026-12-15',
            'amount' => 50,
            'color' => '#C45C26',
            'is_active' => 1,
            'alert_muted' => 0,
            'shared_with_family' => 0,
            'payment_method' => '',
            'recipient' => 'Enel',
            'is_completed' => 0,
            'owner_name' => 'Ada',
        ]];
        $alerts = [];
        $today = '2026-12-01';
        $currentUserId = 7;
        $authUser = ['id' => 7];
        $showMonthTotal = false;
        $month = '2026-12';
        $monthTotal = ['total' => 0.0, 'count' => 0, 'with_amount' => 0];
        $monthOptions = [];
        $titleFilter = 'Filtro';
        $dateFrom = '2026-12-01';
        $dateTo = '2026-12-31';
        $recipientFilter = 'Enel';
        $recipientTypeFilter = 'fornitore';
        $costCenterFilter = 'Sede';
        $costCenterOptions = ['Bar', 'Sede'];
        $payerFilter = 'Ada';
        $amountFilter = '50';
        $statusFilter = 'tutte';
        $perPage = 10;
        $page = 2;
        $totalRows = 12;
        $totalPages = 2;
        $chi = 'io';
        $scopeLabel = 'Solo tu';
        $shared = [['id' => 7, 'name' => 'Ada']];
        $canEditDeadlines = true;
        $printUrl = '/app/scadenze?stampa=1';
        ob_start();
        require dirname(__DIR__) . '/views/app/deadlines.php';
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('name="to"', $html);
        $this->assertMatchesRegularExpression('/name="to" value="[^"]*titolo=Filtro/', $html);
        $this->assertMatchesRegularExpression('/name="to" value="[^"]*destinatario=Enel/', $html);
        $this->assertMatchesRegularExpression('/name="to" value="[^"]*centro_costo=Sede/', $html);
        $this->assertMatchesRegularExpression('/name="to" value="[^"]*page=2/', $html);
        $this->assertMatchesRegularExpression('/name="to" value="[^"]*per_page=10/', $html);
        $this->assertMatchesRegularExpression('/name="to" value="[^"]*chi=io/', $html);
        $this->assertMatchesRegularExpression('/href="\/app\/scadenze\/42\?to=[^"]*titolo%3DFiltro/', $html);
        $this->assertMatchesRegularExpression('/href="\/app\/scadenze\/42\/duplica\?to=[^"]*page%3D2/', $html);
        $this->assertMatchesRegularExpression('/href="\/app\/scadenze\/nuova\?to=[^"]*stato%3Dtutte/', $html);

        $listReturn = '/app/scadenze?titolo=Filtro&destinatario=Enel&stato=tutte&per_page=10&page=2&chi=io';
        $deadline = $items[0];
        $old = [];
        $errors = [];
        $people = $shared;
        $canEditDeadline = true;
        $backTo = $listReturn;
        ob_start();
        require dirname(__DIR__) . '/views/app/deadline-form.php';
        $form = (string) ob_get_clean();
        $this->assertStringContainsString('href="' . e($listReturn) . '"', $form);
        $this->assertStringContainsString('name="to"', $form);
        $this->assertStringContainsString('value="' . e($listReturn) . '"', $form);

        $controller = new \App\Controllers\App\DeadlineController();
        $method = new \ReflectionMethod($controller, 'backTo');
        $method->setAccessible(true);
        $req = new \App\Core\Request('POST', '/app/scadenze/42', [], ['to' => $listReturn], []);
        $this->assertSame($listReturn, $method->invoke($controller, $req, '/app/scadenze'));
        $evil = new \App\Core\Request('POST', '/app/scadenze/42', [], ['to' => 'https://evil.example'], []);
        $this->assertSame('/app/scadenze', $method->invoke($controller, $evil, '/app/scadenze'));
        $fromFilters = new \App\Core\Request('POST', '/app/scadenze/massive', [], [
            'titolo' => 'Filtro',
            'stato' => 'tutte',
            'page' => '2',
        ], []);
        $this->assertSame(
            '/app/scadenze?titolo=Filtro&stato=tutte&page=2',
            $method->invoke($controller, $fromFilters, '/app/scadenze')
        );
        $cal = new \App\Core\Request('POST', '/app/scadenze/42/duplica', [], ['to' => 'calendario'], []);
        $this->assertSame('/app/avvenimenti', $method->invoke($controller, $cal, '/app/scadenze'));
    }

    public function testDeadlinesListOffersShareViaEmailAndWhatsApp(): void
    {
        $items = [[
            'id' => 42,
            'user_id' => 7,
            'title' => 'Bolletta luce',
            'description' => '',
            'due_on' => '2026-12-20',
            'amount' => 120.5,
            'color' => '#C45C26',
            'is_active' => 1,
            'alert_muted' => 0,
            'shared_with_family' => 0,
            'is_completed' => 0,
            'remind_before_minutes' => 0,
            'remind_all_day' => 1,
            'recipient' => 'Enel Energia',
            'owner_name' => 'Ada',
        ]];
        $alerts = [];
        $today = '2026-12-01';
        $currentUserId = 7;
        $authUser = ['id' => 7];
        $showMonthTotal = false;
        $month = '2026-12';
        $monthTotal = ['total' => 0.0, 'count' => 0, 'with_amount' => 0];
        $monthOptions = [];
        $titleFilter = '';
        $recipientFilter = '';
        $recipientTypeFilter = '';
        $payerFilter = '';
        $amountFilter = '';
        $statusFilter = 'aperte';
        $perPage = 25;
        $page = 1;
        $totalRows = 1;
        $totalPages = 1;
        $chi = 'famiglia';
        $scopeLabel = 'Tutta l\'azienda';
        $shared = [['id' => 7, 'name' => 'Ada']];
        $canEditDeadlines = true;
        $printUrl = '/app/scadenze?stampa=1';
        ob_start();
        require dirname(__DIR__) . '/views/app/deadlines.php';
        $html = (string) ob_get_clean();

        $body = "Bolletta luce\nData: 20/12/2026\nImporto: 120,50 €\nDestinatario: Enel Energia";
        $this->assertStringContainsString('title="Condividi"', $html);
        $this->assertStringContainsString('aria-label="Condividi"', $html);
        $this->assertStringContainsString('class="share-menu"', $html);
        $this->assertStringContainsString('mailto:?subject=' . e(rawurlencode('Scadenza: Bolletta luce')) . '&body=' . e(rawurlencode($body)), $html);
        $this->assertStringContainsString('https://wa.me/?text=' . e(rawurlencode($body)), $html);
        $this->assertStringContainsString('Email', $html);
        $this->assertStringContainsString('WhatsApp', $html);
        $this->assertStringContainsString('title="Visualizza"', $html);
        $this->assertStringContainsString('title="Modifica"', $html);
        $this->assertStringContainsString('title="Duplica"', $html);
        $this->assertStringContainsString("Condividi con l'azienda", $html);

        $items[0]['user_id'] = 8;
        $currentUserId = 7;
        ob_start();
        require dirname(__DIR__) . '/views/app/deadlines.php';
        $viewOnly = (string) ob_get_clean();
        $this->assertStringContainsString('title="Condividi"', $viewOnly);
        $this->assertStringContainsString('https://wa.me/?text=' . e(rawurlencode($body)), $viewOnly);
        $this->assertStringNotContainsString('title="Modifica"', $viewOnly);
    }

    /** @return array{0:int,1:int} */
    private function family(): array
    {
        $ada = $this->user('Ada', 'ada-deadline@example.test');
        $bea = $this->user('Bea', 'bea-deadline@example.test');
        Household::ensure($ada);
        $invite = Household::invite($ada, 'bea-deadline@example.test');
        Household::acceptToken($bea, $invite['token']);

        return [$ada, $bea];
    }

    public function testMobileOverflowGuardsInCssAndAssetVersion(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__) . '/public/assets/css/app.css');
        $layout = (string) file_get_contents(dirname(__DIR__) . '/views/layouts/app.php');

        $this->assertStringContainsString('/assets/css/app.css?v=171', $layout);
        $this->assertStringContainsString('html { font-size: var(--fs-base); overflow-x: hidden; max-width: 100%; }', $css);
        $this->assertStringContainsString('overflow-x: hidden; overflow-x: clip;', $css);
        $this->assertStringContainsString('minmax(min(160px, 100%), 1fr)', $css);
        $this->assertStringContainsString('.deadline-search input:not([type="checkbox"]):not([type="radio"])', $css);
        $this->assertStringContainsString('.deadline-search input[type="checkbox"]', $css);
        $this->assertStringContainsString('.page-action-deadlines .btn { min-width: 0; }', $css);
        $this->assertStringContainsString('.page-action-mobile-sticky', $css);
        $this->assertStringContainsString('overflow-x: hidden;', $css);
        $this->assertMatchesRegularExpression(
            '/\.page-action-mobile-sticky\s*\{[^}]*flex-direction:\s*column/s',
            $css
        );
        $this->assertStringContainsString(".deadline-search-actions {\n    width: 100%;\n    flex-direction: column;", $css);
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
