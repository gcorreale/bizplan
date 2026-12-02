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
}
