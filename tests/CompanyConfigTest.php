<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Models\Contact;
use App\Models\Household;
use App\Models\HouseholdPerson;
use App\Models\User;
use App\Models\WorkShift;

final class CompanyConfigTest extends DatabaseTestCase
{
    public function testMigrationAddsMailBirthdayAndContactBirthDate(): void
    {
        $houseCols = array_column(Database::fetchAll('PRAGMA table_info(households)'), 'name');
        $this->assertContains('smtp_host', $houseCols);
        $this->assertContains('show_birthdays', $houseCols);
        $contactCols = array_column(Database::fetchAll('PRAGMA table_info(contacts)'), 'name');
        $this->assertContains('birth_date', $contactCols);
    }

    public function testHouseholdMailConfigAndBirthdaysFlag(): void
    {
        $uid = User::create([
            'name' => 'Ada',
            'email' => 'ada-cfg@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        Household::ensure($uid);
        Household::updateBranding($uid, [
            'company_email' => 'info@azienda.test',
            'smtp_from_name' => 'Azienda Test',
            'smtp_host' => 'smtp.azienda.test',
            'smtp_port' => '465',
            'smtp_user' => 'info@azienda.test',
            'smtp_pass' => 'secret',
            'smtp_encryption' => 'ssl',
            'show_birthdays' => 1,
        ]);
        $branding = Household::branding($uid);
        $this->assertSame('smtp.azienda.test', $branding['smtp_host']);
        $this->assertSame(1, $branding['show_birthdays']);
        $this->assertTrue(Household::showBirthdays($uid));
        $smtp = Household::mailSmtp($uid);
        $this->assertNotNull($smtp);
        $this->assertSame('ssl', $smtp['encryption']);
        [$from, $name] = Household::mailFrom($uid);
        $this->assertSame('info@azienda.test', $from);
        $this->assertSame('Azienda Test', $name);
    }

    public function testContactBirthdayHelpers(): void
    {
        $today = date('Y-m-d');
        $md = substr($today, 5);
        $row = ['birth_date' => '1990-' . $md];
        $this->assertTrue(Contact::isBirthdayToday($row, $today));
        $this->assertSame(date('d/m', strtotime($row['birth_date']) ?: time()), Contact::birthDayLabel($row));
        $this->assertFalse(Contact::isBirthdayToday(['birth_date' => '1990-01-02'], '2026-12-02'));
    }

    public function testWeeklyShiftsGridSaveHelpers(): void
    {
        $uid = User::create([
            'name' => 'Bea',
            'email' => 'bea-shifts@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        $hid = Household::ensure($uid);
        HouseholdPerson::syncFromMembers($uid);
        $people = HouseholdPerson::listed($hid, '', 'attivi', 0);
        $this->assertNotEmpty($people);
        $personId = (int) $people[0]['id'];
        $week = WorkShift::weekMeta('2026-12-02');
        $this->assertSame('2026-11-30', $week['start']);
        $this->assertCount(7, $week['dates']);
        WorkShift::create([
            'household_id' => $hid,
            'person_id' => $personId,
            'user_id' => $uid,
            'created_by' => $uid,
            'shift_date' => $week['dates'][0],
            'start_time' => '08:00',
            'end_time' => '12:00',
            'label' => '',
            'color' => '#1F5C45',
            'notes' => '',
        ]);
        $this->assertSame(4.0, WorkShift::hoursBetween('08:00', '12:00'));
        $rows = WorkShift::forWeek($hid, $week['start']);
        $this->assertCount(1, $rows);
        WorkShift::deleteForPersonDate($hid, $personId, $week['dates'][0]);
        $this->assertSame([], WorkShift::forWeek($hid, $week['start']));
    }

    public function testColleagueMonthViewHelpersAndPrintMarkup(): void
    {
        $uid = User::create([
            'name' => 'Carlo',
            'email' => 'carlo-shifts-collega@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        $hid = Household::ensure($uid);
        HouseholdPerson::syncFromMembers($uid);
        $people = HouseholdPerson::listed($hid, '', 'attivi', 0);
        $this->assertNotEmpty($people);
        $personId = (int) $people[0]['id'];

        $this->assertSame('NOVEMBRE 2026', WorkShift::italianMonthTitle('2026-11'));
        $this->assertSame('8,00', WorkShift::formatPresenceHours(8.0));
        $this->assertSame('ASSENTE', WorkShift::formatPresenceHours(0));
        $this->assertSame('2026-04-05', WorkShift::easterSunday(2026)->format('Y-m-d'));
        $this->assertSame('Pasquetta', WorkShift::italianHolidayName('2026-04-06'));
        $this->assertSame('Ognissanti', WorkShift::italianHolidayName('2026-11-01'));
        $this->assertNull(WorkShift::italianHolidayName('2026-11-03'));

        WorkShift::create([
            'household_id' => $hid,
            'person_id' => $personId,
            'user_id' => $uid,
            'created_by' => $uid,
            'shift_date' => '2026-11-03',
            'start_time' => '08:00',
            'end_time' => '16:00',
            'label' => 'Cantiere nord',
            'color' => '#1F5C45',
            'notes' => '',
        ]);
        // Weekend con turno: deve entrare nella lista
        WorkShift::create([
            'household_id' => $hid,
            'person_id' => $personId,
            'user_id' => $uid,
            'created_by' => $uid,
            'shift_date' => '2026-11-07',
            'start_time' => '09:00',
            'end_time' => '13:00',
            'label' => 'Extra sabato',
            'color' => '#1F5C45',
            'notes' => '',
        ]);

        $days = WorkShift::colleagueMonthDays($hid, $personId, '2026-11');
        $this->assertNotEmpty($days);
        $byDate = [];
        foreach ($days as $day) {
            $byDate[(string) $day['date']] = $day;
        }
        $this->assertArrayHasKey('2026-11-03', $byDate);
        $this->assertSame('8,00', $byDate['2026-11-03']['hours_label']);
        $this->assertSame('Cantiere nord', $byDate['2026-11-03']['description']);
        $this->assertArrayHasKey('2026-11-07', $byDate);
        $this->assertSame('Sab', $byDate['2026-11-07']['weekday']);
        // Un lunedì senza turno resta ASSENTE
        $this->assertArrayHasKey('2026-11-02', $byDate);
        $this->assertSame('ASSENTE', $byDate['2026-11-02']['hours_label']);
        // Domenica / festivo (1 nov 2026 = domenica + Ognissanti) sempre incluso
        $this->assertArrayHasKey('2026-11-01', $byDate);
        $this->assertTrue($byDate['2026-11-01']['is_sunday']);
        $this->assertTrue($byDate['2026-11-01']['is_holiday']);
        $this->assertSame('Ognissanti', $byDate['2026-11-01']['holiday_name']);
        $this->assertSame('ASSENTE', $byDate['2026-11-01']['hours_label']);
        // Sabato senza turno escluso
        $this->assertArrayNotHasKey('2026-11-14', $byDate);
        // Altra domenica del mese inclusa
        $this->assertArrayHasKey('2026-11-08', $byDate);
        $this->assertTrue($byDate['2026-11-08']['is_sunday']);

        ob_start();
        $title = 'Stampa turni';
        $colleagueDays = $days;
        $colleague = $people[0];
        $shiftMonth = '2026-11';
        $colleagueTitle = WorkShift::italianMonthTitle('2026-11') . ' ' . HouseholdPerson::displayName($people[0]);
        require dirname(__DIR__) . '/views/app/shifts-colleague-print.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Ore presenza', $html);
        $this->assertStringContainsString('ASSENTE', $html);
        $this->assertStringContainsString('Cantiere nord', $html);
        $this->assertStringContainsString('01/11 Dom', $html);
        $this->assertStringNotContainsString('Ognissanti', $html);
        $this->assertStringNotContainsString('Domenica', $html);
        $this->assertStringContainsString('data-print-action="print"', $html);
        $this->assertStringContainsString('NOVEMBRE 2026', $html);
        $this->assertStringContainsString('/assets/css/print-sheet.css?v=', $html);

        $membersView = (string) file_get_contents(dirname(__DIR__) . '/views/app/members.php');
        $this->assertStringContainsString('data-print-sheet', $membersView);
        $this->assertStringContainsString('data-print-form="#shifts-colleague-filters"', $membersView);
        $this->assertStringContainsString('id="shift-colleague-dialog"', $membersView);
        $this->assertStringContainsString('data-shift-edit', $membersView);
        $this->assertStringContainsString('shifts-grid-toolbar', $membersView);

        $week = WorkShift::weekMeta('2026-11-30');
        $grid = [$personId => array_fill_keys($week['dates'], null)];
        $grid[$personId]['2026-11-30'] = [
            'start_time' => '08:00',
            'end_time' => '12:00',
        ];
        ob_start();
        $title = 'Stampa turni · Griglia';
        $shiftWeek = $week;
        $shiftGrid = $grid;
        $people = $people;
        require dirname(__DIR__) . '/views/app/shifts-grid-print.php';
        $gridHtml = (string) ob_get_clean();
        $this->assertStringContainsString('Turni · Griglia settimanale', $gridHtml);
        $this->assertStringContainsString('data-print-action="print"', $gridHtml);
        $this->assertStringContainsString('08:00–12:00', $gridHtml);
        $this->assertStringContainsString('/assets/css/print-sheet.css?v=', $gridHtml);

        $appJs = (string) file_get_contents(dirname(__DIR__) . '/public/assets/js/app.js');
        $this->assertStringContainsString('initShiftColleagueDialog', $appJs);
        $layout = (string) file_get_contents(dirname(__DIR__) . '/views/layouts/app.php');
        $this->assertStringContainsString('/assets/css/app.css?v=163', $layout);
        $this->assertStringContainsString('/assets/js/app.js?v=100', $layout);
        $csp = (string) file_get_contents(dirname(__DIR__) . '/app/Middleware/SecurityHeaders.php');
        $this->assertStringContainsString("script-src 'self'", $csp);
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $csp);
    }
}
