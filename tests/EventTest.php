<?php

declare(strict_types=1);

namespace Tests;

use App\Controllers\App\EventController;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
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
        $this->assertEqualsCanonicalizing(
            ['Privato', 'Visita'],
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
        $this->assertStringContainsString('Condividi avvenimento con la famiglia', $html);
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

    public function testChiSelectionIsRememberedBetweenMonths(): void
    {
        $this->withSession();
        $controller = new EventController();
        $resolve = new ReflectionMethod(EventController::class, 'resolveChi');

        $first = $resolve->invoke($controller, new Request('GET', '/app/avvenimenti', ['chi' => 'famiglia'], [], []), [1, 2]);
        $this->assertSame('famiglia', $first);

        $nextMonth = $resolve->invoke($controller, new Request('GET', '/app/avvenimenti', ['year' => '2026', 'month' => '12'], [], []), [1, 2]);
        $this->assertSame('famiglia', $nextMonth);

        $switch = $resolve->invoke($controller, new Request('GET', '/app/avvenimenti', ['chi' => '2'], [], []), [1, 2]);
        $this->assertSame('2', $switch);
        $this->assertSame('2', Session::get('calendar_chi'));
    }

    public function testFamilyFilterIsDefaultWhenThereAreOtherMembers(): void
    {
        $this->withSession();
        $controller = new EventController();
        $resolve = new ReflectionMethod(EventController::class, 'resolveChi');

        $alone = $resolve->invoke($controller, new Request('GET', '/app/avvenimenti', [], [], []), [7]);
        $this->assertSame('io', $alone);

        Session::forget('calendar_chi');
        $withFamily = $resolve->invoke($controller, new Request('GET', '/app/avvenimenti', [], [], []), [7, 9]);
        $this->assertSame('famiglia', $withFamily);
    }

    public function testMonthLinksKeepTheChiFilter(): void
    {
        $chi = 'famiglia';
        $year = 2026;
        $month = 11;
        $selectedDay = 0;
        $scopeLabel = 'Tutta la famiglia';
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
        $this->assertStringContainsString('year=2026&amp;month=12&amp;chi=famiglia', $html);
        $this->assertStringContainsString('year=2026&amp;month=10&amp;chi=famiglia', $html);
        $calendarPos = strpos($html, 'class="calendar"');
        $sheetPos = strpos($html, 'id="day-sheet"');
        $this->assertNotFalse($calendarPos);
        $this->assertNotFalse($sheetPos);
        $this->assertLessThan($sheetPos, $calendarPos, 'Il dettaglio giorno deve stare sotto la griglia.');
    }

    private function withSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        $_SESSION = [];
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
