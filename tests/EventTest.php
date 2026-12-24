<?php

declare(strict_types=1);

namespace Tests;

use App\Controllers\App\EventController;
use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpFlowException;
use App\Core\Request;
use App\Core\Session;
use App\Models\Deadline;
use App\Models\Event;
use App\Models\Household;
use App\Models\User;
use ReflectionMethod;

final class EventTest extends DatabaseTestCase
{
    public function testMigrationAddsInterestedPersonAndShareFlag(): void
    {
        $names = array_column(Database::fetchAll('PRAGMA table_info(events)'), 'name');

        $this->assertContains('interested_user_id', $names);
        $this->assertContains('shared_with_family', $names);
        $this->assertContains('cost_center', $names);
        $this->assertContains('url', $names);
        $this->assertContains('remind_from', $names);
        $this->assertContains('remind_to', $names);
        $this->assertContains('remind_all_day', $names);
        $this->assertContains('alert_muted', $names);
        $this->assertContains('is_active', $names);
        $this->assertTrue(Database::tableExists('event_attachments'));
    }

    public function testEventFormsHaveAttachmentFieldOnCreateAndEdit(): void
    {
        $createViews = [
            (string) file_get_contents(dirname(__DIR__) . '/views/app/events.php'),
            (string) file_get_contents(dirname(__DIR__) . '/views/partials/calendar-week.php'),
        ];
        foreach ($createViews as $html) {
            $this->assertStringContainsString('enctype="multipart/form-data"', $html);
            $this->assertStringContainsString('record-attachments.php', $html);
            $this->assertStringContainsString('$remindAllowRange = true', $html);
            $this->assertStringContainsString('$showRemindAllDay = true', $html);
        }

        $event = [
            'id' => 4,
            'title' => 'Riunione',
            'start_at' => '2026-12-10 09:00:00',
            'end_at' => '',
            'all_day' => 0,
            'color' => '#1F5C45',
            'shared_with_family' => 0,
            'interested_user_id' => 1,
            'cost_center' => '',
            'url' => 'https://example.test/riunione',
            'description' => '',
            'location' => '',
            'remind_before_minutes' => 0,
        ];
        $old = [];
        $people = [];
        $authUser = ['id' => 1];
        $attachments = [[
            'id' => 8,
            'original_name' => 'ordine.pdf',
            'path' => '/uploads/events/ordine.pdf',
        ]];
        $canEditEvent = true;
        ob_start();
        require dirname(__DIR__) . '/views/app/event-form.php';
        $edit = (string) ob_get_clean();
        $this->assertStringContainsString('enctype="multipart/form-data"', $edit);
        $this->assertStringContainsString('name="attachments[]"', $edit);
        $this->assertStringContainsString('ordine.pdf', $edit);
        $this->assertStringContainsString('/app/avvenimenti/4/allegati/8', $edit);
        $this->assertStringContainsString('name="remove_attachments[]"', $edit);
        $this->assertStringContainsString('name="url"', $edit);
        $this->assertStringContainsString('href="https://example.test/riunione"', $edit);
        $this->assertStringContainsString('Dal..al', $edit);
        $this->assertStringContainsString('name="remind_from_date"', $edit);
        $this->assertStringContainsString('Ricorda tutto il giorno', $edit);

        $canEditEvent = false;
        ob_start();
        require dirname(__DIR__) . '/views/app/event-form.php';
        $view = (string) ob_get_clean();
        $this->assertStringContainsString('ordine.pdf', $view);
        $this->assertStringNotContainsString('name="attachments[]"', $view);
        $this->assertStringContainsString('permesso di visualizzazione', $view);

        $duplicating = true;
        $sourceAttachments = 1;
        $attachments = [];
        $canEditEvent = true;
        $old = [];
        ob_start();
        require dirname(__DIR__) . '/views/app/event-form.php';
        $dup = (string) ob_get_clean();
        $this->assertStringContainsString('Duplica evento', $dup);
        $this->assertStringContainsString('action="/app/avvenimenti/4/duplica"', $dup);
        $this->assertStringContainsString('name="title"', $dup);
        $this->assertStringContainsString('name="location"', $dup);
        $this->assertStringContainsString('name="start_at"', $dup);
        $this->assertStringContainsString('name="end_at"', $dup);
        $this->assertStringContainsString('name="interested_user_id"', $dup);
        $this->assertStringContainsString('name="shared_with_family"', $dup);
        $this->assertStringContainsString('name="color"', $dup);
        $this->assertStringContainsString('name="all_day"', $dup);
        $this->assertStringContainsString('name="cost_center"', $dup);
        $this->assertStringContainsString('name="url"', $dup);
        $this->assertStringContainsString('name="description"', $dup);
        $this->assertStringContainsString('name="remind_before_minutes"', $dup);
        $this->assertStringContainsString('Dal..al', $dup);
        $this->assertStringContainsString('name="remind_from_date"', $dup);
        $this->assertStringContainsString('name="remind_to_date"', $dup);
        $this->assertStringContainsString('Ricorda tutto il giorno', $dup);
        $this->assertStringContainsString('name="attachments[]"', $dup);
        $this->assertStringContainsString('Crea duplicato', $dup);
        $this->assertStringNotContainsString('readonly', $dup);
        $this->assertStringContainsString('Riunione', $dup);
    }

    public function testEventAttachmentRoundTripAndTrash(): void
    {
        $uid = $this->user('AdaEventFile', 'ada-event-file@example.test');
        Household::ensure($uid);
        $id = Event::create([
            'user_id' => $uid,
            'interested_user_id' => $uid,
            'title' => 'Con file',
            'start_at' => '2026-12-22 10:00:00',
            'shared_with_family' => 0,
        ]);
        $dir = \App\Core\App::path('public/uploads/events');
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $relative = '/uploads/events/demo-evento.txt';
        file_put_contents(\App\Core\App::path('public' . $relative), "evento\n");
        Event::addAttachment($id, $uid, [
            'path' => $relative,
            'mime' => 'text/plain',
            'size' => 7,
            'original' => 'demo-evento.txt',
        ]);
        $this->assertCount(1, Event::attachments($id));
        $row = Event::find($id);
        $this->assertNotNull($row);
        \App\Services\Trash::discardEvent($row, $uid);
        $this->assertNull(Event::find($id));
        $trash = Database::fetch('SELECT id FROM trash_items WHERE user_id = ? AND entity_type = ?', [$uid, 'event']);
        $this->assertNotNull($trash);
        \App\Services\Trash::restore((int) $trash['id'], $uid);
        $restored = Database::fetch('SELECT id FROM events WHERE user_id = ? AND title = ?', [$uid, 'Con file']);
        $this->assertNotNull($restored);
        $this->assertCount(1, Event::attachments((int) $restored['id']));
        @unlink(\App\Core\App::path('public' . $relative));
    }

    public function testEventCostCenterPersistsAndIsListed(): void
    {
        $uid = $this->user('Ada', 'ada-cdc-event@example.test');
        Household::ensure($uid);
        Event::create([
            'user_id' => $uid,
            'interested_user_id' => $uid,
            'title' => 'Riunione flotta',
            'start_at' => '2026-12-10 09:00:00',
            'cost_center' => 'Flotta',
            'shared_with_family' => 0,
        ]);
        Event::create([
            'user_id' => $uid,
            'interested_user_id' => $uid,
            'title' => 'Senza centro',
            'start_at' => '2026-12-11 09:00:00',
            'cost_center' => '',
            'shared_with_family' => 0,
        ]);

        $rows = Event::inRange([$uid], '2026-12-01 00:00:00', '2026-12-31 23:59:59', $uid);
        $byTitle = [];
        foreach ($rows as $row) {
            $byTitle[(string) $row['title']] = $row;
        }
        $this->assertSame('Flotta', (string) ($byTitle['Riunione flotta']['cost_center'] ?? ''));
        $this->assertSame(['Flotta'], Event::costCenters([$uid], $uid));
    }

    public function testEventRemindRangeExpandsAndFiresLikeDeadlines(): void
    {
        $row = [
            'id' => 9,
            'title' => 'Sopralluogo',
            'start_at' => '2026-12-20 09:00:00',
            'remind_before_minutes' => remind_before_range_minutes(),
            'remind_from' => '2026-12-10',
            'remind_to' => '2026-12-12',
        ];
        $this->assertSame(
            ['2026-12-10', '2026-12-11', '2026-12-12', '2026-12-20'],
            event_calendar_dates($row)
        );
        $expanded = event_expand_calendar_occurrences([$row], '2026-12-10', '2026-12-12');
        $this->assertSame(['2026-12-10', '2026-12-11', '2026-12-12'], array_column($expanded, '_calendar_on'));

        $uid = $this->user('AdaRange', 'ada-event-range@example.test');
        Household::ensure($uid);
        $id = Event::create([
            'user_id' => $uid,
            'interested_user_id' => $uid,
            'title' => 'Intervallo evento',
            'start_at' => '2026-12-20 09:00:00',
            'remind_before_minutes' => remind_before_range_minutes(),
            'remind_from' => '2026-12-10',
            'remind_to' => '2026-12-12',
            'remind_all_day' => 1,
            'alert_muted' => 0,
            'shared_with_family' => 0,
        ]);
        $saved = Event::find($id) ?? [];
        $this->assertTrue(Event::isRemindingNow($saved, strtotime('2026-12-11 15:00:00')));
        $this->assertFalse(Event::isRemindingNow($saved, strtotime('2026-12-09 12:00:00')));
        $this->assertFalse(Event::isRemindingNow($saved, strtotime('2026-12-13 00:00:01')));
        $this->assertContains('Intervallo evento', array_column(Event::alerting([$uid], $uid, '2026-12-11'), 'title'));
        $this->assertNotContains('Intervallo evento', array_column(Event::alerting([$uid], $uid, '2026-12-20'), 'title'));

        $found = Event::inCalendarRange([$uid], '2026-12-10 00:00:00', '2026-12-12 23:59:59', $uid);
        $this->assertSame(['Intervallo evento'], array_column($found, 'title'));
        $this->assertSame([], Event::inRange([$uid], '2026-12-10 00:00:00', '2026-12-12 23:59:59', $uid));

        $event = $saved;
        $old = [];
        $people = [];
        $authUser = ['id' => $uid];
        $canEditEvent = true;
        ob_start();
        require dirname(__DIR__) . '/views/app/event-form.php';
        $editHtml = (string) ob_get_clean();
        $this->assertStringContainsString('Dal..al', $editHtml);
        $this->assertStringContainsString('value="2026-12-10"', $editHtml);
        $this->assertStringContainsString('value="2026-12-12"', $editHtml);
        $this->assertStringContainsString('Ricorda tutto il giorno', $editHtml);
    }

    public function testMigrationAddsEventRemindColumnsWithoutBlockingBoot(): void
    {
        Database::execute('ALTER TABLE events DROP COLUMN remind_from');
        Database::execute('ALTER TABLE events DROP COLUMN remind_to');
        Database::execute('ALTER TABLE events DROP COLUMN remind_all_day');
        Database::execute('ALTER TABLE events DROP COLUMN alert_muted');
        Database::execute('DELETE FROM schema_migrations WHERE version >= 60');
        Database::migrate();
        $names = array_column(Database::fetchAll('PRAGMA table_info(events)'), 'name');
        $this->assertContains('remind_from', $names);
        $this->assertContains('remind_to', $names);
        $this->assertContains('remind_all_day', $names);
        $this->assertContains('alert_muted', $names);
        $version = Database::fetch('SELECT MAX(version) AS v FROM schema_migrations');
        $this->assertSame(61, (int) ($version['v'] ?? 0));
    }

    public function testMigrationAddsEventActiveColumnWithoutBlockingBoot(): void
    {
        Database::execute('ALTER TABLE events DROP COLUMN is_active');
        Database::execute('DELETE FROM schema_migrations WHERE version >= 61');
        Database::migrate();
        $names = array_column(Database::fetchAll('PRAGMA table_info(events)'), 'name');
        $this->assertContains('is_active', $names);
        $version = Database::fetch('SELECT MAX(version) AS v FROM schema_migrations');
        $this->assertSame(61, (int) ($version['v'] ?? 0));
        $uid = $this->user('Ada Attivo', 'ada-event-active@example.test');
        Household::ensure($uid);
        $id = Event::create([
            'user_id' => $uid,
            'interested_user_id' => $uid,
            'title' => 'Dopo migrazione',
            'start_at' => '2026-12-08 09:00:00',
            'shared_with_family' => 0,
        ]);
        $this->assertSame(1, (int) Event::find($id)['is_active']);
    }

    public function testDeadlineRemindRangeExpandsOnCalendarDaysWithoutDuplicates(): void
    {
        $row = [
            'id' => 7,
            'title' => 'Bolletta',
            'due_on' => '2026-12-05',
            'remind_before_minutes' => remind_before_range_minutes(),
            'remind_from' => '2026-12-01',
            'remind_to' => '2026-12-05',
        ];
        $this->assertSame(
            ['2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04', '2026-12-05'],
            deadline_calendar_dates($row)
        );

        $expanded = deadline_expand_calendar_occurrences([$row], '2026-12-02', '2026-12-04');
        $this->assertSame(
            ['2026-12-02', '2026-12-03', '2026-12-04'],
            array_column($expanded, '_calendar_on')
        );
        $this->assertCount(3, $expanded);
        $this->assertSame(7, (int) $expanded[0]['id']);

        $dueOnly = [
            'id' => 8,
            'due_on' => '2026-12-10',
            'remind_before_minutes' => 1440,
        ];
        $this->assertSame(['2026-12-10'], deadline_calendar_dates($dueOnly));
    }

    public function testDeadlineInRangeIncludesRemindOverlapOutsideDueMonth(): void
    {
        $uid = $this->user('Bea', 'bea-remind-cal@example.test');
        Household::ensure($uid);
        Deadline::create([
            'user_id' => $uid,
            'title' => 'Rata gennaio con ricorda a dicembre',
            'due_on' => '2027-01-15',
            'is_active' => 1,
            'is_completed' => 0,
            'remind_before_minutes' => remind_before_range_minutes(),
            'remind_from' => '2026-12-28',
            'remind_to' => '2027-01-05',
            'remind_all_day' => 1,
            'shared_with_family' => 0,
        ]);
        Deadline::create([
            'user_id' => $uid,
            'title' => 'Archiviata fuori',
            'due_on' => '2026-12-30',
            'is_active' => 1,
            'is_completed' => 0,
            'is_archived' => 1,
            'remind_before_minutes' => remind_before_range_minutes(),
            'remind_from' => '2026-12-01',
            'remind_to' => '2026-12-31',
            'shared_with_family' => 0,
        ]);

        $found = Deadline::inRange([$uid], '2026-12-01', '2026-12-31', $uid);
        $this->assertSame(['Rata gennaio con ricorda a dicembre'], array_column($found, 'title'));

        $days = deadline_expand_calendar_occurrences($found, '2026-12-01', '2026-12-31');
        $this->assertSame(
            ['2026-12-28', '2026-12-29', '2026-12-30', '2026-12-31'],
            array_column($days, '_calendar_on')
        );
    }

    public function testFamilySeesOnlySharedEvents(): void
    {
        [$ada, $bea] = $this->family();
        $from = '2026-11-01 00:00:00';
        $to = '2026-11-30 23:59:59';
        Event::create([
            'user_id' => $ada,
            'interested_user_id' => $ada,
            'title' => 'Privato',
            'start_at' => '2026-11-02 09:00:00',
            'shared_with_family' => 0,
        ]);
        Event::create([
            'user_id' => $ada,
            'interested_user_id' => $bea,
            'title' => 'Visita',
            'start_at' => '2026-11-03 09:00:00',
            'shared_with_family' => 1,
        ]);
        Event::create([
            'user_id' => $bea,
            'interested_user_id' => $bea,
            'title' => 'Bea sola',
            'start_at' => '2026-11-04 09:00:00',
            'shared_with_family' => 0,
        ]);

        $ids = Household::memberIds($ada);
        // Il referente vede anche i privati dei sottoutenti.
        $this->assertEqualsCanonicalizing(
            ['Privato', 'Visita', 'Bea sola'],
            array_column(Event::inRange($ids, $from, $to, $ada), 'title')
        );
        $this->assertEqualsCanonicalizing(
            ['Visita', 'Bea sola'],
            array_column(Event::inRange($ids, $from, $to, $bea), 'title')
        );

        $seenByBea = Event::inRange([$ada], $from, $to, $bea);
        $this->assertSame(['Visita'], array_column($seenByBea, 'title'));
        $this->assertSame('Bea', $seenByBea[0]['interested_name']);
        $this->assertSame('Ada', $seenByBea[0]['owner_name']);
        $this->assertEqualsCanonicalizing(
            ['Privato', 'Visita'],
            array_column(Event::inRange([$ada], $from, $to, $ada), 'title')
        );
    }

    public function testUpcomingHidesPrivateEventsOfOthers(): void
    {
        [$ada, $bea] = $this->family();
        Event::create([
            'user_id' => $ada,
            'interested_user_id' => $ada,
            'title' => 'Privato',
            'start_at' => '2027-01-02 09:00:00',
            'shared_with_family' => 0,
        ]);
        Event::create([
            'user_id' => $ada,
            'interested_user_id' => $bea,
            'title' => 'Visita',
            'start_at' => '2027-01-03 09:00:00',
            'shared_with_family' => 1,
        ]);

        $titles = array_column(Event::upcoming(Household::memberIds($bea), $bea, 5), 'title');

        $this->assertSame(['Visita'], $titles);
        $this->assertContains('Privato', array_column(Event::upcoming(Household::memberIds($ada), $ada, 5), 'title'));
    }

    public function testPersonFieldDefaultsToMeAndListsTheFamily(): void
    {
        $html = $this->personField(7, [
            ['id' => 3, 'name' => 'Ada'],
            ['id' => 7, 'name' => 'Giuseppe'],
            ['id' => 9, 'name' => 'Chiara'],
        ], 7, false);

        $this->assertStringContainsString('Persona interessata', $html);
        $this->assertStringContainsString('Condividi avvenimento con l\'azienda', $html);
        $this->assertStringNotContainsString('Persona collegata', $html);
        $this->assertStringNotContainsString('>Nessuna<', $html);
        $this->assertStringContainsString('value="7" selected>Io', $html);
        $this->assertStringContainsString('>Ada<', $html);
        $this->assertStringContainsString('>Chiara<', $html);
        $this->assertStringNotContainsString('>Giuseppe<', $html);
        $this->assertStringNotContainsString('checked', $html);
    }

    public function testPersonFieldKeepsTheChosenMemberAndTheShareFlag(): void
    {
        $html = $this->personField(7, [
            ['id' => 7, 'name' => 'Giuseppe'],
            ['id' => 9, 'name' => 'Chiara'],
        ], 9, true);

        $this->assertStringContainsString('value="9" selected>Chiara', $html);
        $this->assertStringContainsString('value="7" >Io', $html);
        $this->assertStringContainsString('checked', $html);
        $this->assertStringNotContainsString('accettano l\'invito', $html);
    }

    public function testPersonFieldExplainsAnEmptyFamily(): void
    {
        $html = $this->personField(7, [
            ['id' => 7, 'name' => 'Giuseppe'],
        ], 7, false);

        $this->assertStringContainsString('accettano l\'invito', $html);
    }

    public function testScopeDefaultsToSoloIoAndHonorsExplicitChi(): void
    {
        $controller = new EventController();
        $scope = new ReflectionMethod(EventController::class, 'scope');
        $shared = [
            ['id' => 7, 'name' => 'Giuseppe'],
            ['id' => 9, 'name' => 'Chiara'],
        ];
        $ids = [7, 9];

        [$soloIds, $soloChi, $soloLabel] = $scope->invoke($controller, 'io', 7, $shared, $ids);
        $this->assertSame([7], $soloIds);
        $this->assertSame('io', $soloChi);
        $this->assertSame('Solo i tuoi appuntamenti', $soloLabel);

        [$familyIds, $familyChi] = $scope->invoke($controller, 'famiglia', 7, $shared, $ids);
        $this->assertSame([7, 9], $familyIds);
        $this->assertSame('famiglia', $familyChi);

        [$emptyChiIds, $emptyChi] = $scope->invoke($controller, '', 7, $shared, $ids);
        $this->assertSame([7], $emptyChiIds);
        $this->assertSame('io', $emptyChi);
    }

    public function testMonthLinksKeepTheChiFilterAndDefaultViewIsAzienda(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            Session::start();
        }
        $_SESSION = [];
        $chi = 'famiglia';
        $year = 2026;
        $month = 11;
        $selectedDay = 0;
        $scopeLabel = 'Tutta l\'azienda';
        $currentUserId = 1;
        $shared = [['id' => 1, 'name' => 'Ada'], ['id' => 2, 'name' => 'Bea']];
        $events = [];
        $daysInMonth = 30;
        $startWeekday = 7;
        $authUser = ['id' => 1];
        ob_start();
        require dirname(__DIR__) . '/views/app/events.php';
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('chi=famiglia', $html);
        $this->assertStringContainsString('value="famiglia" selected', $html);
        $this->assertStringContainsString('year=2026&amp;month=12&amp;chi=famiglia', $html);
        $this->assertStringContainsString('year=2026&amp;month=10&amp;chi=famiglia', $html);
        $this->assertStringContainsString('id="cal-tipo"', $html);
        $this->assertStringContainsString('id="cal-centro-costo"', $html);
        $this->assertStringContainsString('name="centro_costo"', $html);
        $this->assertStringContainsString('>Tutti</option>', $html);
        $this->assertStringContainsString('id="cal-q"', $html);
        $this->assertStringContainsString('id="cal-dal"', $html);
        $this->assertStringContainsString('id="cal-al"', $html);
        $this->assertStringContainsString('name="dal"', $html);
        $this->assertStringContainsString('name="al"', $html);
        $this->assertStringContainsString('Titolo, luogo, destinatario', $html);
        $this->assertStringContainsString('name="cost_center"', $html);
        $this->assertStringContainsString('name="url"', $html);
        $this->assertStringContainsString('Centro di costo', $html);
        $this->assertStringContainsString('Filtra', $html);
        $this->assertStringContainsString('Stampa', $html);
        $this->assertStringContainsString('stampa=1', $html);
        $this->assertStringContainsString('data-print-sheet', $html);
        $this->assertStringContainsString('data-print-form="#cal-filters"', $html);
        $this->assertStringContainsString('id="cal-filters"', $html);
        $this->assertStringContainsString('cal-view-toggle', $html);
        $this->assertStringContainsString('Solo eventi', $html);
        $this->assertStringContainsString('Solo scadenze', $html);
        $this->assertStringContainsString('Elenco', $html);
        $this->assertStringContainsString('Mensile', $html);
        $this->assertStringContainsString('Settimanale', $html);
        $this->assertStringContainsString('data-cal-vista-link="settimanale"', $html);
        $this->assertStringContainsString('id="cal-goto-date"', $html);
        $this->assertStringContainsString('name="data"', $html);
        $this->assertStringContainsString('Vai alla data', $html);
        $this->assertStringContainsString('cal-goto-date', $html);
        $this->assertStringContainsString('calendar-wrap', $html);
        $this->assertStringNotContainsString('Vista attuale:', $html);
        $calendarPos = strpos($html, 'class="calendar"');
        $sheetPos = strpos($html, 'id="day-sheet"');
        $this->assertNotFalse($calendarPos);
        $this->assertNotFalse($sheetPos);
        $this->assertLessThan($sheetPos, $calendarPos, 'Il dettaglio giorno deve stare sotto la griglia.');

        $chi = 'io';
        $scopeLabel = 'Solo i tuoi appuntamenti';
        ob_start();
        require dirname(__DIR__) . '/views/app/events.php';
        $soloHtml = (string) ob_get_clean();
        $this->assertStringContainsString('value="io" selected', $soloHtml);
        $this->assertStringContainsString('Vista attuale:', $soloHtml);

        $vista = 'elenco';
        $tipo = 'scadenze';
        $events = [];
        $deadlines = [[
            'id' => 11,
            'user_id' => 1,
            'title' => 'Rata leasing',
            'due_on' => '2026-11-12',
            'amount' => 200,
            'color' => '#C45C26',
            'alert_muted' => 0,
            'payment_method' => 'installments',
            'installment_number' => 2,
            'installment_total' => 4,
            'installment_group_id' => 'g1',
            '_series_paid' => 1,
            '_series_open' => 3,
            '_series_total' => 4,
            'owner_name' => 'Ada',
            'shared_with_family' => 0,
        ]];
        ob_start();
        require dirname(__DIR__) . '/views/app/events.php';
        $listHtml = (string) ob_get_clean();
        $this->assertStringContainsString('Elenco del mese', $listHtml);
        $this->assertStringContainsString('Rata leasing', $listHtml);
        $this->assertStringContainsString('1 pagata · 3 da pagare', $listHtml);
        $this->assertStringContainsString('vista=elenco', $listHtml);
        $this->assertStringContainsString('tipo=scadenze', $listHtml);
        $this->assertStringContainsString('data-auto-submit', $listHtml);
        $this->assertStringContainsString('id="cal-per-page"', $listHtml);
        $this->assertStringNotContainsString('class="calendar"', $listHtml);
        $this->assertStringContainsString('id="cal-bulk"', $listHtml);
        $this->assertStringContainsString('action="/app/avvenimenti/massive"', $listHtml);
        $this->assertStringContainsString('name="deadline_ids[]"', $listHtml);
        $this->assertStringContainsString('Disattiva</button>', $listHtml);
        $this->assertStringContainsString('Elimina</button>', $listHtml);
        $this->assertStringContainsString('Seleziona tutti', $listHtml);
        $this->assertStringContainsString('/app/scadenze/11/duplica?to=', $listHtml);
        $this->assertStringContainsString('title="Duplica"', $listHtml);
        $this->assertStringContainsString('title="Modifica"', $listHtml);
        $this->assertStringContainsString('title="Visualizza"', $listHtml);
        $this->assertStringContainsString('data-record-url="/app/scadenze/11/dettaglio"', $listHtml);
        $this->assertStringContainsString('btn-icon-only', $listHtml);
        $this->assertStringNotContainsString('Duplica</a>', $listHtml);
        $this->assertStringContainsString('id="cal-stato"', $listHtml);
        $this->assertStringContainsString('Stato eventi', $listHtml);

        $q = 'leasing';
        ob_start();
        require dirname(__DIR__) . '/views/app/events.php';
        $searchHtml = (string) ob_get_clean();
        $this->assertStringContainsString('name="q" value="leasing"', $searchHtml);
        $this->assertStringContainsString('name="to" value="/app/avvenimenti?', $searchHtml);
        $this->assertStringContainsString('q=leasing', $searchHtml);
        $this->assertStringContainsString('q=leasing', $searchHtml);
        $this->assertStringContainsString('Azzera', $searchHtml);
        $this->assertStringContainsString('Mese corrente', $searchHtml);
        $this->assertStringContainsString('Mese precedente', $searchHtml);
        $this->assertStringContainsString('Mese prossimo', $searchHtml);
        $this->assertStringContainsString('>Tutti</a>', $searchHtml);
        $this->assertMatchesRegularExpression('/Mese precedente<\/a>/', $searchHtml);
        $this->assertStringContainsString('year=2026&amp;month=10&amp;chi=io&amp;tipo=scadenze&amp;vista=elenco&amp;q=leasing', $searchHtml);
        $this->assertStringContainsString('year=2026&amp;month=12&amp;chi=io&amp;tipo=scadenze&amp;vista=elenco&amp;q=leasing', $searchHtml);
        $this->assertStringContainsString('periodo=tutti', $searchHtml);
    }

    public function testPeriodButtonsKeepSearchAndAllPeriodsListsOtherMonths(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            Session::start();
        }
        $_SESSION = [];

        $uid = $this->user('Ada Periodo', 'ada-periodo@example.test');
        Household::ensure($uid);
        Event::create([
            'user_id' => $uid,
            'interested_user_id' => $uid,
            'title' => 'Leasing novembre',
            'start_at' => '2026-11-12 09:00:00',
            'shared_with_family' => 0,
        ]);
        Event::create([
            'user_id' => $uid,
            'interested_user_id' => $uid,
            'title' => 'Leasing dicembre',
            'start_at' => '2026-12-08 09:00:00',
            'shared_with_family' => 0,
        ]);
        Event::create([
            'user_id' => $uid,
            'interested_user_id' => $uid,
            'title' => 'Riunione dicembre',
            'start_at' => '2026-12-09 09:00:00',
            'shared_with_family' => 0,
        ]);
        $user = User::find($uid);
        $this->assertNotNull($user);
        Auth::loginUser($user);

        $monthHtml = $this->calendarHtml([
            'year' => '2026',
            'month' => '12',
            'chi' => 'famiglia',
            'q' => 'leasing',
        ]);
        $this->assertStringContainsString('Leasing dicembre', $monthHtml);
        $this->assertStringNotContainsString('Leasing novembre', $monthHtml);
        $this->assertStringNotContainsString('Riunione dicembre', $monthHtml);
        $this->assertStringContainsString('name="q" value="leasing"', $monthHtml);
        $this->assertStringContainsString('year=2026&amp;month=11&amp;chi=famiglia&amp;q=leasing', $monthHtml);
        $this->assertStringContainsString('year=2027&amp;month=1&amp;chi=famiglia&amp;q=leasing', $monthHtml);

        $prevHtml = $this->calendarHtml([
            'year' => '2026',
            'month' => '11',
            'chi' => 'famiglia',
            'q' => 'leasing',
        ]);
        $this->assertStringContainsString('Leasing novembre', $prevHtml);
        $this->assertStringNotContainsString('Leasing dicembre', $prevHtml);
        $this->assertStringContainsString('name="q" value="leasing"', $prevHtml);

        $allHtml = $this->calendarHtml([
            'year' => '2026',
            'month' => '12',
            'chi' => 'famiglia',
            'q' => 'leasing',
            'periodo' => 'tutti',
        ]);
        $this->assertStringContainsString('Tutti i periodi', $allHtml);
        $this->assertStringContainsString('Leasing novembre', $allHtml);
        $this->assertStringContainsString('Leasing dicembre', $allHtml);
        $this->assertStringNotContainsString('Riunione dicembre', $allHtml);
        $this->assertStringContainsString('name="q" value="leasing"', $allHtml);
        $this->assertStringContainsString('name="periodo" value="tutti"', $allHtml);
        $this->assertStringContainsString('year=2026&amp;month=11&amp;chi=famiglia&amp;q=leasing', $allHtml);
        $this->assertStringContainsString('year=2027&amp;month=1&amp;chi=famiglia&amp;q=leasing', $allHtml);
        $this->assertDoesNotMatchRegularExpression('/month=11[^"]*vista=elenco/', $allHtml);
    }

    public function testWeeklyViewRendersPlannerLayoutAndKeepsFilters(): void
    {
        $chi = 'famiglia';
        $year = 2026;
        $month = 12;
        $selectedDay = 7;
        $vista = 'settimanale';
        $weekStart = '2026-12-07';
        $weekEnd = '2026-12-13';
        $weekDates = ['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11', '2026-12-12', '2026-12-13'];
        $scopeLabel = 'Tutta l\'azienda';
        $currentUserId = 1;
        $shared = [['id' => 1, 'name' => 'Ada'], ['id' => 2, 'name' => 'Bea']];
        $authUser = ['id' => 1];
        $tipo = 'tutti';
        $q = '';
        $dateFrom = '';
        $dateTo = '';
        $perPage = 25;
        $page = 1;
        $printUrl = '/app/avvenimenti?stampa=1';
        $events = [
            [
                'id' => 21,
                'user_id' => 1,
                'title' => 'Standup',
                'start_at' => '2026-12-07 09:00:00',
                'end_at' => '2026-12-07 09:30:00',
                'all_day' => 0,
                'color' => '#1F5C45',
                'location' => 'Sala A',
                'owner_name' => 'Ada',
                'shared_with_family' => 1,
                'remind_before_minutes' => 0,
                'description' => '',
            ],
            [
                'id' => 22,
                'user_id' => 1,
                'title' => 'Overlap',
                'start_at' => '2026-12-07 09:15:00',
                'end_at' => '2026-12-07 10:00:00',
                'all_day' => 0,
                'color' => '#3E5C84',
                'location' => '',
                'owner_name' => 'Ada',
                'shared_with_family' => 0,
                'remind_before_minutes' => 0,
                'description' => '',
            ],
            [
                'id' => 23,
                'user_id' => 1,
                'title' => 'Offsite',
                'start_at' => '2026-12-08 00:00:00',
                'end_at' => null,
                'all_day' => 1,
                'color' => '#C45C26',
                'location' => '',
                'owner_name' => 'Ada',
                'shared_with_family' => 0,
                'remind_before_minutes' => 0,
                'description' => '',
            ],
        ];
        $deadlines = [[
            'id' => 31,
            'user_id' => 1,
            'title' => 'IVA',
            'due_on' => '2026-12-09',
            'amount' => 100,
            'color' => '#C45C26',
            'alert_muted' => 0,
            'owner_name' => 'Ada',
            'shared_with_family' => 0,
            'remind_before_minutes' => 0,
            'description' => '',
            'recipient' => '',
        ]];
        ob_start();
        require dirname(__DIR__) . '/views/app/events.php';
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('cal-week', $html);
        $this->assertStringContainsString('data-cal-week-board', $html);
        $this->assertStringContainsString('cal-week-block', $html);
        $this->assertStringContainsString('data-work-start="8"', $html);
        $this->assertStringContainsString('cal-week-hours', $html);
        $this->assertStringContainsString('Tutto il giorno', $html);
        $this->assertStringContainsString('Standup', $html);
        $this->assertStringContainsString('Overlap', $html);
        $this->assertStringContainsString('Offsite', $html);
        $this->assertStringContainsString('IVA', $html);
        $this->assertStringContainsString('vista=settimanale', $html);
        $this->assertStringContainsString('settimana=2026-12-07', $html);
        $this->assertStringContainsString('name="settimana" value="2026-12-07"', $html);
        $this->assertStringContainsString('btn-primary', $html);
        $this->assertStringContainsString('Settimanale', $html);
        $this->assertStringContainsString('id="cal-goto-date"', $html);
        $this->assertStringContainsString('name="data"', $html);
        $this->assertStringContainsString('name="vista" value="settimanale"', $html);
        $this->assertStringNotContainsString('class="calendar"', $html);
    }

    public function testGotoDateFormKeepsFiltersAcrossViews(): void
    {
        $chi = 'io';
        $year = 2026;
        $month = 3;
        $selectedDay = 15;
        $vista = 'elenco';
        $tipo = 'eventi';
        $q = 'standup';
        $dateFrom = '2026-03-01';
        $dateTo = '2026-03-31';
        $costCenterFilter = 'HQ';
        $perPage = 50;
        $page = 1;
        $scopeLabel = 'Solo i tuoi appuntamenti';
        $currentUserId = 1;
        $shared = [['id' => 1, 'name' => 'Ada']];
        $events = [];
        $deadlines = [];
        $printUrl = '/app/avvenimenti?stampa=1';
        ob_start();
        require dirname(__DIR__) . '/views/app/events.php';
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('class="cal-goto-date"', $html);
        $this->assertStringContainsString('name="data" value="2026-03-15"', $html);
        $this->assertStringContainsString('name="chi" value="io"', $html);
        $this->assertStringContainsString('name="tipo" value="eventi"', $html);
        $this->assertStringContainsString('name="vista" value="elenco"', $html);
        $this->assertStringContainsString('name="q" value="standup"', $html);
        $this->assertStringContainsString('name="dal" value="2026-03-01"', $html);
        $this->assertStringContainsString('name="al" value="2026-03-31"', $html);
        $this->assertStringContainsString('name="centro_costo" value="HQ"', $html);
        $this->assertStringContainsString('name="per_page" value="50"', $html);
        $this->assertStringContainsString('Vai</button>', $html);
        $this->assertStringContainsString('aria-label="Vai alla data"', $html);
    }

    public function testCalendarPackColumnsPlacesOverlapsSideBySide(): void
    {
        $packed = calendar_pack_columns([
            ['title' => 'A', 'start_min' => 9 * 60, 'end_min' => 10 * 60],
            ['title' => 'B', 'start_min' => 9 * 60 + 30, 'end_min' => 10 * 60 + 30],
            ['title' => 'C', 'start_min' => 11 * 60, 'end_min' => 12 * 60],
        ]);

        $byTitle = [];
        foreach ($packed as $row) {
            $byTitle[(string) $row['title']] = $row;
        }
        $this->assertSame(0, (int) $byTitle['A']['col']);
        $this->assertSame(1, (int) $byTitle['B']['col']);
        $this->assertSame(2, (int) $byTitle['A']['cols']);
        $this->assertSame(2, (int) $byTitle['B']['cols']);
        $this->assertSame(0, (int) $byTitle['C']['col']);
        $this->assertSame(1, (int) $byTitle['C']['cols']);
        $this->assertSame('2026-12-07', week_monday('2026-12-09'));
        $this->assertSame(9 * 60 + 15, calendar_minutes_of_day('2026-12-07 09:15:00'));
    }

    public function testQueryFiltersMatchTitleLocationAndRecipient(): void
    {
        $controller = new EventController();
        $events = new ReflectionMethod(EventController::class, 'filterEventsByQuery');
        $deadlines = new ReflectionMethod(EventController::class, 'filterDeadlinesByQuery');
        $costCenter = new ReflectionMethod(EventController::class, 'filterByCostCenter');

        $filteredEvents = $events->invoke($controller, [
            ['title' => 'Riunione ufficio', 'location' => 'Milano', 'description' => '', 'cost_center' => 'Sede', 'url' => 'https://example.test/ufficio', 'owner_name' => 'Ada'],
            ['title' => 'Palestra', 'location' => 'Casa', 'description' => 'sera', 'cost_center' => '', 'url' => '', 'owner_name' => 'Bea'],
        ], 'milano');
        $this->assertSame(['Riunione ufficio'], array_column($filteredEvents, 'title'));

        $byCost = $events->invoke($controller, [
            ['title' => 'Riunione ufficio', 'location' => 'Milano', 'description' => '', 'cost_center' => 'Sede', 'owner_name' => 'Ada'],
            ['title' => 'Palestra', 'location' => 'Casa', 'description' => 'sera', 'cost_center' => 'Flotta', 'owner_name' => 'Bea'],
        ], 'flotta');
        $this->assertSame(['Palestra'], array_column($byCost, 'title'));

        $filteredDeadlines = $deadlines->invoke($controller, [
            ['title' => 'Fattura luce', 'recipient' => 'Enel', 'description' => '', 'cost_center' => 'Sede', 'url' => 'https://example.test/luce', 'owner_name' => 'Ada'],
            ['title' => 'Affitto', 'recipient' => 'Proprietario', 'description' => '', 'cost_center' => '', 'url' => '', 'owner_name' => 'Ada'],
        ], 'enel');
        $this->assertSame(['Fattura luce'], array_column($filteredDeadlines, 'title'));

        $byUrl = $events->invoke($controller, [
            ['title' => 'Riunione ufficio', 'location' => 'Milano', 'description' => '', 'cost_center' => 'Sede', 'url' => 'https://example.test/ufficio', 'owner_name' => 'Ada'],
            ['title' => 'Palestra', 'location' => 'Casa', 'description' => 'sera', 'cost_center' => '', 'url' => '', 'owner_name' => 'Bea'],
        ], 'example.test/ufficio');
        $this->assertSame(['Riunione ufficio'], array_column($byUrl, 'title'));

        $cdc = $costCenter->invoke($controller, [
            ['title' => 'A', 'cost_center' => 'Sede'],
            ['title' => 'B', 'cost_center' => 'sede'],
            ['title' => 'C', 'cost_center' => 'Flotta'],
        ], 'Sede');
        $this->assertSame(['A', 'B'], array_column($cdc, 'title'));
    }

    public function testMonthGridShowsRemindRangeDays(): void
    {
        $chi = 'famiglia';
        $year = 2026;
        $month = 12;
        $selectedDay = 0;
        $scopeLabel = 'Tutta l\'azienda';
        $currentUserId = 1;
        $shared = [['id' => 1, 'name' => 'Ada']];
        $events = [];
        $daysInMonth = 31;
        $startWeekday = 2;
        $authUser = ['id' => 1];
        $vista = 'griglia';
        $tipo = 'scadenze';
        $deadlines = deadline_expand_calendar_occurrences([[
            'id' => 42,
            'user_id' => 1,
            'title' => 'Promemoria range',
            'due_on' => '2026-12-10',
            'remind_before_minutes' => remind_before_range_minutes(),
            'remind_from' => '2026-12-03',
            'remind_to' => '2026-12-05',
            'amount' => null,
            'color' => '#C45C26',
            'alert_muted' => 0,
            'owner_name' => 'Ada',
            'shared_with_family' => 0,
        ]], '2026-12-01', '2026-12-31');
        ob_start();
        require dirname(__DIR__) . '/views/app/events.php';
        $html = (string) ob_get_clean();

        // Chip in cella + titolo nel dettaglio giorno per ciascuna occorrenza (4 giorni).
        $this->assertGreaterThanOrEqual(4, substr_count($html, 'Promemoria range'));
        foreach (['2026-12-03', '2026-12-04', '2026-12-05', '2026-12-10'] as $iso) {
            $this->assertStringContainsString('data-date="' . $iso . '"', $html);
            $this->assertMatchesRegularExpression(
                '/data-date="' . preg_quote($iso, '/') . '"[^>]*>[\s\S]*?Promemoria range/',
                $html
            );
        }
    }

    public function testEventTitleAcceptsFiveHundredCharactersOnCreateAndEdit(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            Session::start();
        }
        $_SESSION = [];
        $uid = $this->user('Ada Titolo', 'ada-titolo@example.test');
        Household::ensure($uid);
        $user = User::find($uid);
        $this->assertNotNull($user);
        Auth::loginUser($user);

        $title = str_repeat('A', Event::TITLE_MAX);
        $flow = $this->invokeEvent('store', new Request('POST', '/app/avvenimenti', [], [
            'title' => $title,
            'start_at' => '2026-12-15T09:00',
            'chi' => 'io',
            'vista' => 'elenco',
        ], []));
        $this->assertSame('redirect', $flow->kind);
        $row = Database::fetch('SELECT * FROM events WHERE user_id = ? AND title = ?', [$uid, $title]);
        $this->assertNotNull($row);
        $this->assertSame($title, (string) $row['title']);

        $tooLong = $this->invokeEvent('store', new Request('POST', '/app/avvenimenti', [], [
            'title' => str_repeat('B', Event::TITLE_MAX + 1),
            'start_at' => '2026-12-16T09:00',
        ], []));
        $this->assertSame('redirect', $tooLong->kind);
        $this->assertSame('Massimo ' . Event::TITLE_MAX . ' caratteri.', $_SESSION['_flash']['errors']['title'] ?? '');

        $edited = str_repeat('C', Event::TITLE_MAX);
        $update = new Request('POST', '/app/avvenimenti/' . (int) $row['id'], [], [
            'title' => $edited,
            'start_at' => '2026-12-15T09:00',
            'chi' => 'io',
            'vista' => 'elenco',
        ], []);
        $update->setParams(['id' => (string) (int) $row['id']]);
        $updated = $this->invokeEvent('update', $update);
        $this->assertSame('redirect', $updated->kind);
        $fresh = Event::find((int) $row['id']);
        $this->assertNotNull($fresh);
        $this->assertSame($edited, (string) $fresh['title']);

        $range = $this->invokeEvent('store', new Request('POST', '/app/avvenimenti', [], [
            'title' => 'Cantiere intervallo',
            'start_at' => '2026-12-20T09:00',
            'remind_before_minutes' => (string) remind_before_range_minutes(),
            'remind_from_date' => '2026-12-10',
            'remind_to_date' => '2026-12-12',
            'remind_all_day_present' => '1',
            'remind_all_day' => '1',
            'chi' => 'io',
        ], []));
        $this->assertSame('redirect', $range->kind);
        $saved = Database::fetch('SELECT * FROM events WHERE user_id = ? AND title = ?', [$uid, 'Cantiere intervallo']);
        $this->assertNotNull($saved);
        $this->assertSame(-1, (int) $saved['remind_before_minutes']);
        $this->assertSame('2026-12-10', (string) $saved['remind_from']);
        $this->assertSame('2026-12-12', (string) $saved['remind_to']);
        $this->assertSame(1, (int) $saved['remind_all_day']);

        $form = (string) file_get_contents(dirname(__DIR__) . '/views/app/event-form.php');
        $eventsView = (string) file_get_contents(dirname(__DIR__) . '/views/app/events.php');
        $weekView = (string) file_get_contents(dirname(__DIR__) . '/views/partials/calendar-week.php');
        $max = 'maxlength="<?= (int) \\App\\Models\\Event::TITLE_MAX ?>"';
        $this->assertStringContainsString($max, $form);
        $this->assertGreaterThanOrEqual(2, substr_count($eventsView, $max));
        $this->assertStringContainsString($max, $weekView);

        $html = $this->calendarHtml([
            'year' => '2026',
            'month' => '12',
            'chi' => 'io',
            'vista' => 'elenco',
        ]);
        $this->assertStringContainsString('maxlength="' . Event::TITLE_MAX . '"', $html);
        $this->assertStringContainsString($edited, $html);
    }

    public function testCalendarBulkDeleteAndDeactivateKeepFilters(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            Session::start();
        }
        $_SESSION = [];
        [$ada, $bea] = $this->family();
        $ownEvent = Event::create([
            'user_id' => $bea,
            'interested_user_id' => $bea,
            'title' => 'Leasing riunione',
            'start_at' => '2026-12-10 09:00:00',
            'shared_with_family' => 0,
        ]);
        $keepEvent = Event::create([
            'user_id' => $bea,
            'interested_user_id' => $bea,
            'title' => 'Leasing backup',
            'start_at' => '2026-12-11 09:00:00',
            'shared_with_family' => 0,
        ]);
        $ownDeadline = Deadline::create([
            'user_id' => $bea,
            'title' => 'Leasing rata',
            'due_on' => '2026-12-12',
            'is_active' => 1,
            'shared_with_family' => 0,
        ]);
        $keepDeadline = Deadline::create([
            'user_id' => $bea,
            'title' => 'Leasing residuo',
            'due_on' => '2026-12-13',
            'is_active' => 1,
            'shared_with_family' => 0,
        ]);
        $privateAda = Event::create([
            'user_id' => $ada,
            'interested_user_id' => $ada,
            'title' => 'Leasing privato Ada',
            'start_at' => '2026-12-14 09:00:00',
            'shared_with_family' => 0,
        ]);
        $user = User::find($bea);
        $this->assertNotNull($user);
        Auth::loginUser($user);

        $listHtml = $this->calendarHtml([
            'year' => '2026',
            'month' => '12',
            'chi' => 'io',
            'vista' => 'elenco',
            'q' => 'leasing',
            'tipo' => 'tutti',
        ]);
        $this->assertStringContainsString('id="cal-bulk"', $listHtml);
        $this->assertStringContainsString('Leasing riunione', $listHtml);
        $this->assertStringContainsString('Leasing rata', $listHtml);
        $this->assertStringNotContainsString('Leasing privato Ada', $listHtml);
        $this->assertStringContainsString('q=leasing', $listHtml);

        $back = '/app/avvenimenti?year=2026&month=12&chi=io&vista=elenco&q=leasing';
        $deactivated = $this->invokeEvent('bulk', new Request('POST', '/app/avvenimenti/massive', [], [
            'azione' => 'disattiva',
            'event_ids' => [(string) $ownEvent],
            'deadline_ids' => [(string) $ownDeadline],
            'to' => $back,
        ], []));
        $this->assertSame('redirect', $deactivated->kind);
        $this->assertSame($back, $deactivated->target);
        $this->assertSame(0, (int) Deadline::find($ownDeadline)['is_active']);
        $this->assertSame(1, (int) Deadline::find($keepDeadline)['is_active']);
        $this->assertSame(0, (int) Event::find($ownEvent)['is_active']);
        $this->assertSame(1, (int) Event::find($keepEvent)['is_active']);
        $this->assertSame(
            '1 avvenimento disattivato. 1 scadenza disattivata.',
            $_SESSION['_flash']['success'] ?? ''
        );

        Event::updateById($ownEvent, ['is_active' => 1, 'alert_muted' => 0]);

        $deleted = $this->invokeEvent('bulk', new Request('POST', '/app/avvenimenti/massive', [], [
            'azione' => 'elimina',
            'event_ids' => [(string) $ownEvent, (string) $privateAda],
            'deadline_ids' => [(string) $keepDeadline],
            'to' => $back,
        ], []));
        $this->assertSame($back, $deleted->target);
        $this->assertNull(Event::find($ownEvent));
        $this->assertNotNull(Event::find($keepEvent));
        $this->assertNotNull(Event::find($privateAda));
        $this->assertNull(Deadline::find($keepDeadline));
        $this->assertSame(
            '1 avvenimento spostato nel cestino. 1 scadenza spostata nel cestino. 1 saltata (senza permesso).',
            $_SESSION['_flash']['success'] ?? ''
        );

        $after = $this->calendarHtml([
            'year' => '2026',
            'month' => '12',
            'chi' => 'io',
            'vista' => 'elenco',
            'q' => 'leasing',
        ]);
        $this->assertStringContainsString('name="q" value="leasing"', $after);
        $this->assertStringContainsString('Leasing backup', $after);
        $this->assertStringNotContainsString('Leasing riunione', $after);
        $this->assertStringNotContainsString('Leasing rata', $after);

        $empty = $this->invokeEvent('bulk', new Request('POST', '/app/avvenimenti/massive', [], [
            'azione' => 'elimina',
            'to' => $back,
        ], []));
        $this->assertSame($back, $empty->target);
        $this->assertSame('Seleziona almeno una voce.', $_SESSION['_flash']['error'] ?? '');

        $evil = $this->invokeEvent('bulk', new Request('POST', '/app/avvenimenti/massive', [], [
            'azione' => 'elimina',
            'event_ids' => [(string) $keepEvent],
            'to' => 'https://evil.example/app',
        ], []));
        $this->assertSame('/app/avvenimenti', $evil->target);
        $this->assertNull(Event::find($keepEvent));
    }

    public function testAllPeriodsListShowsBulkActions(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            Session::start();
        }
        $_SESSION = [];
        $uid = $this->user('Ada Tutti', 'ada-tutti-bulk@example.test');
        Household::ensure($uid);
        Event::create([
            'user_id' => $uid,
            'interested_user_id' => $uid,
            'title' => 'Fuori mese',
            'start_at' => '2026-11-04 09:00:00',
            'shared_with_family' => 0,
        ]);
        $user = User::find($uid);
        $this->assertNotNull($user);
        Auth::loginUser($user);
        $html = $this->calendarHtml([
            'year' => '2026',
            'month' => '12',
            'chi' => 'io',
            'periodo' => 'tutti',
            'q' => 'fuori',
        ]);
        $this->assertStringContainsString('Elenco di tutti i periodi', $html);
        $this->assertStringContainsString('id="cal-bulk"', $html);
        $this->assertStringContainsString('name="event_ids[]"', $html);
        $this->assertStringContainsString('periodo=tutti', $html);
        $this->assertStringContainsString('q=fuori', $html);
        $this->assertStringContainsString('/duplica?vista=elenco', $html);
        $this->assertStringContainsString('title="Duplica"', $html);
        $this->assertStringNotContainsString('Duplica</a>', $html);
        $this->assertStringContainsString('title="Disattiva"', $html);
        $this->assertStringContainsString('aria-label="Disattiva"', $html);
        $this->assertStringContainsString('title="Elimina"', $html);
        $this->assertStringContainsString('aria-label="Elimina"', $html);
        $this->assertStringContainsString('data-confirm="Eliminare questo avvenimento?"', $html);
        $css = (string) file_get_contents(dirname(__DIR__) . '/public/assets/css/app.css');
        $this->assertStringContainsString('.card:has(.cal-list)', $css);
        $this->assertStringContainsString('#cal-bulk .cal-list', $css);
        $this->assertStringContainsString('.cal-list { list-style: none; margin: 0; padding: 0; display: grid; gap: 10px; width: 100%; max-width: 100%; }', $css);
    }

    public function testCalendarEventRowDeactivateHidesAndAllowsReactivate(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            Session::start();
        }
        $_SESSION = [];
        $uid = $this->user('Ada Disattiva', 'ada-event-off@example.test');
        Household::ensure($uid);
        $eventId = Event::create([
            'user_id' => $uid,
            'interested_user_id' => $uid,
            'title' => 'Riunione da nascondere',
            'start_at' => '2026-12-09 10:00:00',
            'shared_with_family' => 0,
        ]);
        $keepId = Event::create([
            'user_id' => $uid,
            'interested_user_id' => $uid,
            'title' => 'Riunione da tenere',
            'start_at' => '2026-12-10 10:00:00',
            'shared_with_family' => 0,
        ]);
        $user = User::find($uid);
        $this->assertNotNull($user);
        Auth::loginUser($user);

        $list = $this->calendarHtml([
            'year' => '2026',
            'month' => '12',
            'chi' => 'io',
            'vista' => 'elenco',
            'q' => 'riunione',
        ]);
        $this->assertStringContainsString('Riunione da nascondere', $list);
        $this->assertStringContainsString('title="Visualizza"', $list);
        $this->assertStringContainsString('data-record-url="/app/avvenimenti/' . $eventId . '/dettaglio"', $list);
        $this->assertStringContainsString('title="Disattiva"', $list);
        $this->assertStringContainsString('aria-label="Disattiva"', $list);
        $this->assertStringContainsString('title="Elimina"', $list);
        $this->assertStringContainsString('aria-label="Elimina"', $list);
        $this->assertStringContainsString('data-confirm="Eliminare questo avvenimento?"', $list);
        $this->assertStringContainsString('/app/avvenimenti/' . $eventId . '/attiva', $list);
        $this->assertStringContainsString('/app/avvenimenti/' . $eventId . '/elimina', $list);
        $this->assertStringContainsString('q=riunione', $list);

        $back = '/app/avvenimenti?year=2026&month=12&chi=io&vista=elenco&q=riunione';
        $offReq = new Request('POST', '/app/avvenimenti/' . $eventId . '/attiva', [], [
            'to' => $back,
        ], []);
        $offReq->setParams(['id' => (string) $eventId]);
        $off = $this->invokeEvent('toggle', $offReq);
        $this->assertSame('redirect', $off->kind);
        $this->assertSame($back, $off->target);
        $this->assertSame(0, (int) Event::find($eventId)['is_active']);
        $this->assertSame('Avvenimento disattivato.', $_SESSION['_flash']['success'] ?? '');

        $hidden = $this->calendarHtml([
            'year' => '2026',
            'month' => '12',
            'chi' => 'io',
            'vista' => 'elenco',
            'q' => 'riunione',
        ]);
        $this->assertStringNotContainsString('Riunione da nascondere', $hidden);
        $this->assertStringContainsString('Riunione da tenere', $hidden);
        $this->assertSame([], Event::inRange([$uid], '2026-12-09 00:00:00', '2026-12-09 23:59:59', $uid));
        $this->assertSame(['Riunione da tenere'], array_column(
            Event::inRange([$uid], '2026-12-10 00:00:00', '2026-12-10 23:59:59', $uid),
            'title'
        ));

        $inactiveList = $this->calendarHtml([
            'year' => '2026',
            'month' => '12',
            'chi' => 'io',
            'vista' => 'elenco',
            'q' => 'riunione',
            'stato' => 'disattivati',
        ]);
        $this->assertStringContainsString('Riunione da nascondere', $inactiveList);
        $this->assertStringNotContainsString('Riunione da tenere', $inactiveList);
        $this->assertStringContainsString('title="Riattiva"', $inactiveList);
        $this->assertStringContainsString('aria-label="Riattiva"', $inactiveList);
        $this->assertStringContainsString('Disattivato', $inactiveList);
        $this->assertStringContainsString('stato=disattivati', $inactiveList);

        $onReq = new Request('POST', '/app/avvenimenti/' . $eventId . '/attiva', [], [
            'to' => $back . '&stato=disattivati',
        ], []);
        $onReq->setParams(['id' => (string) $eventId]);
        $on = $this->invokeEvent('toggle', $onReq);
        $this->assertSame($back . '&stato=disattivati', $on->target);
        $this->assertSame(1, (int) Event::find($eventId)['is_active']);
        $this->assertSame('Avvenimento riattivato.', $_SESSION['_flash']['success'] ?? '');

        $deleteId = Event::create([
            'user_id' => $uid,
            'interested_user_id' => $uid,
            'title' => 'Riunione da eliminare',
            'start_at' => '2026-12-11 10:00:00',
            'shared_with_family' => 0,
        ]);
        $deleteReq = new Request('POST', '/app/avvenimenti/' . $deleteId . '/elimina', [], [
            'to' => $back,
        ], []);
        $deleteReq->setParams(['id' => (string) $deleteId]);
        $deleted = $this->invokeEvent('destroy', $deleteReq);
        $this->assertSame($back, $deleted->target);
        $this->assertNull(Event::find($deleteId));
        $this->assertNotNull(Event::find($keepId));
        $this->assertSame('Avvenimento spostato nel cestino.', $_SESSION['_flash']['success'] ?? '');

        $evilReq = new Request('POST', '/app/avvenimenti/' . $keepId . '/elimina', [], [
            'to' => 'https://evil.example/app',
        ], []);
        $evilReq->setParams(['id' => (string) $keepId]);
        $evil = $this->invokeEvent('destroy', $evilReq);
        $this->assertSame('/app/avvenimenti', $evil->target);
        $this->assertNull(Event::find($keepId));
    }

    /** @return array{0:int,1:int} */
    private function family(): array
    {
        $ada = $this->user('Ada', 'ada-event@example.test');
        $bea = $this->user('Bea', 'bea-event@example.test');
        Household::ensure($ada);
        $invite = Household::invite($ada, 'bea-event@example.test');
        Household::acceptToken($bea, $invite['token']);

        return [$ada, $bea];
    }

    private function invokeEvent(string $method, Request $request): HttpFlowException
    {
        try {
            (new EventController())->{$method}($request);
            $this->fail($method . ' doveva terminare con html/redirect/abort');
        } catch (HttpFlowException $e) {
            return $e;
        }

        throw new \RuntimeException('unreachable');
    }

    /** @param array<string, string> $query */
    private function calendarHtml(array $query): string
    {
        try {
            (new EventController())->index(new Request('GET', '/app/avvenimenti', $query, [], []));
            $this->fail('Il calendario doveva terminare con Response::html');
        } catch (HttpFlowException $e) {
            $this->assertSame('html', $e->kind);
            $this->assertSame(200, $e->status);

            return $e->body;
        }

        return '';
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

    /** @param list<array{id:int,name:string}> $people */
    private function personField(int $currentUserId, array $people, int $selectedPerson, bool $sharedOn): string
    {
        $personFieldId = 'new-interested';
        $shareFieldId = 'new-share';
        ob_start();
        require dirname(__DIR__) . '/views/partials/event-person.php';

        return (string) ob_get_clean();
    }
}
