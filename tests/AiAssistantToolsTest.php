<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Models\Account;
use App\Models\CommercialDoc;
use App\Models\Contact;
use App\Models\Deadline;
use App\Models\Event;
use App\Models\Household;
use App\Models\Transaction;
use App\Models\User;
use App\Models\WorkReport;
use App\Services\AiAssistantTools;

final class AiAssistantToolsTest extends DatabaseTestCase
{
    public function testCreateEventWritesRealCalendarRow(): void
    {
        $uid = $this->user('Giuseppe', 'ai-event@example.test');
        $user = ['id' => $uid, 'name' => 'Giuseppe', 'modules_json' => ''];

        $result = AiAssistantTools::run('create_event', [
            'title' => 'Riunione clienti',
            'start_at' => '2026-12-05 15:30',
            'location' => 'Ufficio',
            'description' => 'Portare preventivo',
        ], $uid, $user);

        $this->assertTrue($result['ok']);
        $this->assertSame('Appuntamento creato nel calendario.', $result['message']);
        $this->assertGreaterThan(0, (int) ($result['data']['id'] ?? 0));

        $row = Database::fetch('SELECT * FROM events WHERE id = ?', [(int) $result['data']['id']]);
        $this->assertNotNull($row);
        $this->assertSame('Riunione clienti', $row['title']);
        $this->assertSame('2026-12-05 15:30:00', $row['start_at']);
        $this->assertSame('Ufficio', $row['location']);
        $this->assertSame($uid, (int) $row['user_id']);
    }

    public function testCreateEventAllDayFromDateOnly(): void
    {
        $uid = $this->user('Ada', 'ai-allday@example.test');
        $user = ['id' => $uid, 'name' => 'Ada', 'modules_json' => ''];

        $result = AiAssistantTools::run('create_event', [
            'title' => 'Fiera',
            'start_at' => '2026-12-10',
        ], $uid, $user);

        $this->assertTrue($result['ok']);
        $row = Event::findOwned((int) $result['data']['id'], $uid);
        $this->assertSame(1, (int) $row['all_day']);
        $this->assertSame('2026-12-10 00:00:00', $row['start_at']);
    }

    public function testCreateEventFailsWithoutTitle(): void
    {
        $uid = $this->user('Bea', 'ai-notitle@example.test');
        $result = AiAssistantTools::run('create_event', [
            'title' => '  ',
            'start_at' => '2026-12-05 10:00',
        ], $uid, ['id' => $uid, 'modules_json' => '']);

        $this->assertFalse($result['ok']);
        $this->assertSame(0, (int) Database::fetch('SELECT COUNT(*) AS c FROM events')['c']);
    }

    public function testListDeadlinesReturnsOpenItems(): void
    {
        $uid = $this->user('Carlo', 'ai-deadline@example.test');
        Deadline::create([
            'user_id' => $uid,
            'title' => 'Affitto',
            'due_on' => '2026-12-15',
            'amount' => 800,
            'is_active' => 1,
            'is_completed' => 0,
            'color' => '#C45C26',
        ]);
        Deadline::create([
            'user_id' => $uid,
            'title' => 'Vecchia',
            'due_on' => '2026-01-01',
            'amount' => 10,
            'is_active' => 1,
            'is_completed' => 1,
            'color' => '#C45C26',
        ]);

        $result = AiAssistantTools::run('list_deadlines', [
            'status' => 'open',
            'limit' => 10,
        ], $uid, ['id' => $uid, 'modules_json' => '']);

        $this->assertTrue($result['ok']);
        $this->assertSame(1, (int) ($result['data']['count'] ?? 0));
        $this->assertSame('Affitto', $result['data']['items'][0]['title']);
        $this->assertSame('2026-12-15', $result['data']['items'][0]['due_on']);
    }

    public function testDefinitionsRespectDisabledModules(): void
    {
        $user = [
            'modules_json' => json_encode([
                'events' => false,
                'deadlines' => true,
                'work_reports' => true,
                'transactions' => true,
            ], JSON_THROW_ON_ERROR),
        ];
        $tools = AiAssistantTools::definitions($user);
        $names = array_map(static fn (array $t): string => (string) ($t['function']['name'] ?? ''), $tools);
        $this->assertNotContains('create_event', $names);
        $this->assertNotContains('list_events', $names);
        $this->assertContains('list_deadlines', $names);
        $this->assertContains('search_app', $names);
    }

    public function testSearchAppFindsAcrossModules(): void
    {
        $uid = $this->user('Search', 'ai-search@example.test');
        $user = ['id' => $uid, 'name' => 'Search', 'modules_json' => ''];
        Event::create([
            'user_id' => $uid,
            'interested_user_id' => $uid,
            'title' => 'Sopralluogo Alfa',
            'start_at' => '2026-12-20 10:00:00',
            'shared_with_family' => 0,
        ]);
        Contact::create([
            'user_id' => $uid,
            'first_name' => 'Alfa',
            'last_name' => 'Cliente',
            'display_as' => 'Cliente Alfa',
            'phone' => '3330001111',
            'shared_with_family' => 0,
        ]);
        WorkReport::create([
            'user_id' => $uid,
            'report_date' => '2026-12-01',
            'weather' => 'Buono',
            'job_number' => 'ALFA-9',
            'site_description' => 'Cantiere Alfa',
            'client_name' => 'Cliente Alfa',
            'supervisor_name' => 'Search',
            'work_description' => 'Verifica impianti Alfa',
            'notes' => '',
            'duration_minutes' => 120,
            'personnel_json' => '[]',
            'equipment_json' => '[]',
            'materials_json' => '[]',
            'subcontractors_json' => '[]',
            'shared_with_family' => 0,
        ]);

        $result = AiAssistantTools::run('search_app', [
            'query' => 'Alfa',
            'section' => 'all',
            'limit' => 10,
        ], $uid, $user);

        $this->assertTrue($result['ok']);
        $this->assertGreaterThanOrEqual(3, (int) ($result['data']['count'] ?? 0));
        $sections = $result['data']['sections'] ?? [];
        $this->assertArrayHasKey('events', (array) $sections);
        $this->assertArrayHasKey('contacts', (array) $sections);
        $this->assertArrayHasKey('work_reports', (array) $sections);
        $this->assertSame('Sopralluogo Alfa', $sections['events']['items'][0]['title']);
    }

    public function testListEventsFindsByQuery(): void
    {
        $uid = $this->user('Eve', 'ai-listevents@example.test');
        Event::create([
            'user_id' => $uid,
            'interested_user_id' => $uid,
            'title' => 'Call fornitore',
            'start_at' => date('Y-m-d H:i:s', strtotime('+2 days') ?: time()),
            'shared_with_family' => 0,
        ]);
        $result = AiAssistantTools::run('list_events', [
            'query' => 'fornitore',
            'limit' => 5,
        ], $uid, ['id' => $uid, 'modules_json' => '']);

        $this->assertTrue($result['ok']);
        $this->assertSame(1, (int) ($result['data']['count'] ?? 0));
        $this->assertSame('Call fornitore', $result['data']['items'][0]['title']);
    }

    public function testCreateDeadlineAndContact(): void
    {
        $uid = $this->user('Create', 'ai-create@example.test');
        $user = ['id' => $uid, 'modules_json' => ''];

        $deadline = AiAssistantTools::run('create_deadline', [
            'title' => 'Bolletta luce',
            'due_on' => '2026-12-20',
            'amount' => '125,50',
            'recipient' => 'Enel',
        ], $uid, $user);
        $this->assertTrue($deadline['ok']);
        $row = Deadline::findOwned((int) $deadline['data']['id'], $uid);
        $this->assertSame('Bolletta luce', $row['title']);
        $this->assertSame('2026-12-20', $row['due_on']);
        $this->assertEqualsWithDelta(125.5, (float) $row['amount'], 0.001);

        $contact = AiAssistantTools::run('create_contact', [
            'first_name' => 'Mario',
            'last_name' => 'Rossi',
            'phone' => '3331122333',
            'email' => 'mario@example.test',
        ], $uid, $user);
        $this->assertTrue($contact['ok']);
        $c = Contact::findOwned((int) $contact['data']['id'], $uid);
        $this->assertSame('Mario Rossi', $c['display_as']);
        $this->assertSame('3331122333', $c['phone']);
        $this->assertTrue(AiAssistantTools::mutatesData('create_contact'));
        $this->assertTrue(AiAssistantTools::mutatesData('create_deadline'));
    }

    public function testCreateAndListTransactions(): void
    {
        $uid = $this->user('Cash', 'ai-cash@example.test');
        $user = ['id' => $uid, 'modules_json' => ''];
        Account::create([
            'user_id' => $uid,
            'name' => 'Cassa',
            'type' => 'cash',
            'opening_balance' => 0,
            'is_archived' => 0,
        ]);

        $created = AiAssistantTools::run('create_transaction', [
            'type' => 'expense',
            'amount' => '42,50',
            'description' => 'Materiale cantiere',
            'occurred_on' => '2026-12-01',
        ], $uid, $user);
        $this->assertTrue($created['ok']);
        $row = Transaction::findOwned((int) $created['data']['id'], $uid);
        $this->assertSame('expense', $row['type']);
        $this->assertEqualsWithDelta(42.5, (float) $row['amount'], 0.001);
        $this->assertSame('Materiale cantiere', $row['description']);

        $listed = AiAssistantTools::run('list_transactions', [
            'query' => 'Materiale',
            'limit' => 10,
        ], $uid, $user);
        $this->assertTrue($listed['ok']);
        $this->assertSame(1, (int) ($listed['data']['count'] ?? 0));
        $this->assertTrue(AiAssistantTools::mutatesData('create_transaction'));
    }

    public function testCreateAndListWorkReports(): void
    {
        $uid = $this->user('Wr', 'ai-wr@example.test');
        $user = ['id' => $uid, 'modules_json' => ''];
        $created = AiAssistantTools::run('create_work_report', [
            'work_description' => 'Montaggio quadro elettrico',
            'client_name' => 'Acme',
            'job_number' => 'C-77',
            'site_description' => 'Cantiere nord',
            'duration_hours' => 7.5,
            'report_date' => '2026-12-02',
        ], $uid, $user);
        $this->assertTrue($created['ok']);
        $row = WorkReport::findOwned((int) $created['data']['id'], $uid);
        $this->assertSame('Montaggio quadro elettrico', $row['work_description']);
        $this->assertSame('Acme', $row['client_name']);
        $this->assertSame(450, (int) $row['duration_minutes']);

        $listed = AiAssistantTools::run('list_work_reports', [
            'query' => 'quadro',
            'limit' => 10,
        ], $uid, $user);
        $this->assertTrue($listed['ok']);
        $this->assertSame(1, (int) ($listed['data']['count'] ?? 0));
        $this->assertTrue(AiAssistantTools::mutatesData('create_work_report'));
    }

    public function testCreateContactDeniedWithoutEditPermission(): void
    {
        $owner = $this->user('Owner', 'ai-owner-perm@example.test');
        $guest = $this->user('Guest', 'ai-guest-perm@example.test');
        Household::ensure($owner);
        Household::ensure($guest);
        $invite = Household::invite($owner, 'ai-guest-perm@example.test');
        Household::acceptToken($guest, $invite['token']);
        \App\Models\HouseholdPerson::syncFromMembers($owner);

        $hid = Household::ensure($owner);
        \App\Models\HouseholdRole::ensureDefaults($hid);
        $roles = \App\Models\HouseholdRole::listed($hid);
        $collab = null;
        foreach ($roles as $role) {
            if (($role['code'] ?? '') === 'collaboratore') {
                $collab = $role;
                break;
            }
        }
        $this->assertNotNull($collab);
        $perms = \App\Models\HouseholdAccess::defaultPermissions(true);
        $perms['contacts'] = ['view' => true, 'edit' => false];
        \App\Models\HouseholdRole::updateRole((int) $collab['id'], $hid, [
            'name' => (string) $collab['name'],
            'code' => (string) $collab['code'],
            'description' => '',
            'is_active' => 1,
            'sort_order' => (int) $collab['sort_order'],
            'permissions' => $perms,
        ]);

        $result = AiAssistantTools::run('create_contact', [
            'first_name' => 'No',
            'last_name' => 'Edit',
        ], $guest, ['id' => $guest, 'modules_json' => '']);

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('permesso', strtolower((string) $result['message']));
        $this->assertSame(0, (int) Database::fetch('SELECT COUNT(*) AS c FROM contacts WHERE user_id = ?', [$guest])['c']);
    }

    public function testCreateEventDeniedWhenModuleDisabled(): void
    {
        $uid = $this->user('NoCal', 'ai-nocal@example.test');
        $user = ['id' => $uid, 'modules_json' => json_encode(['events' => false], JSON_THROW_ON_ERROR)];
        $result = AiAssistantTools::run('create_event', [
            'title' => 'Riunione',
            'start_at' => '2026-12-05 10:00',
        ], $uid, $user);
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('calendario', strtolower((string) $result['message']));
    }

    public function testSummarizeActionForPendingConfirm(): void
    {
        $summary = AiAssistantTools::summarizeAction('create_deadline', [
            'title' => 'Affitto',
            'due_on' => '2026-12-20',
        ]);
        $this->assertStringContainsString('Affitto', $summary);
        $this->assertStringContainsString('2026-12-20', $summary);
    }

    public function testSearchDocumentsFindsInvoices(): void
    {
        $uid = $this->user('Docs', 'ai-docs@example.test');
        $user = ['id' => $uid, 'modules_json' => ''];
        $hid = Household::ensure($uid);
        CommercialDoc::create([
            'user_id' => $uid,
            'household_id' => $hid,
            'kind' => 'invoice',
            'invoice_type' => 'fiscale',
            'number' => 'FT-ALFA-1',
            'customer_name' => 'Cliente Alfa',
            'customer_vat' => '',
            'customer_address' => '',
            'doc_date' => '2026-12-01',
            'status' => 'bozza',
            'currency' => 'EUR',
            'notes' => 'Fattura prova Alfa',
            'lines_json' => '[]',
            'total_amount' => 0,
            'shared_with_family' => 0,
        ]);

        $result = AiAssistantTools::run('search_documents', [
            'query' => 'Alfa',
            'kind' => 'invoices',
            'limit' => 10,
        ], $uid, $user);
        $this->assertTrue($result['ok']);
        $this->assertGreaterThanOrEqual(1, (int) ($result['data']['count'] ?? 0));
        $this->assertArrayHasKey('invoices', (array) ($result['data']['sections'] ?? []));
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
