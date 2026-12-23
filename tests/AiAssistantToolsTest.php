<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Models\Account;
use App\Models\AccountingLedger;
use App\Models\Category;
use App\Models\CommercialDoc;
use App\Models\CompanyAsset;
use App\Models\Contact;
use App\Models\Deadline;
use App\Models\Event;
use App\Models\Household;
use App\Models\HouseholdAccess;
use App\Models\HouseholdPerson;
use App\Models\HouseholdRole;
use App\Models\ShoppingList;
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
        $this->assertContains('list_ledgers', $names);

        $noLedgers = AiAssistantTools::definitions([
            'id' => 1,
            'modules_json' => json_encode(['ledgers' => false], JSON_THROW_ON_ERROR),
        ]);
        $ledgerNames = array_map(static fn (array $t): string => (string) ($t['function']['name'] ?? ''), $noLedgers);
        $this->assertNotContains('list_ledgers', $ledgerNames);
        $this->assertNotContains('create_ledger', $ledgerNames);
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

    public function testListContactsAndDeadlinesCostCenter(): void
    {
        $uid = $this->user('Rubrica', 'ai-rubrica@example.test');
        $user = ['id' => $uid, 'modules_json' => ''];
        Contact::create([
            'user_id' => $uid,
            'first_name' => 'Luca',
            'last_name' => 'Verdi',
            'display_as' => 'Luca Verdi',
            'phone' => '3334455666',
            'shared_with_family' => 0,
        ]);
        Deadline::create([
            'user_id' => $uid,
            'title' => 'Assicurazione auto',
            'due_on' => '2026-12-28',
            'amount' => 350,
            'cost_center' => 'Flotta',
            'is_active' => 1,
            'is_completed' => 0,
            'color' => '#C45C26',
        ]);
        Deadline::create([
            'user_id' => $uid,
            'title' => 'Affitto sede',
            'due_on' => '2026-12-10',
            'amount' => 1200,
            'cost_center' => 'Sede',
            'is_active' => 1,
            'is_completed' => 0,
            'color' => '#C45C26',
        ]);

        $contacts = AiAssistantTools::run('list_contacts', [
            'query' => 'Luca',
            'limit' => 10,
        ], $uid, $user);
        $this->assertTrue($contacts['ok']);
        $this->assertSame(1, (int) ($contacts['data']['count'] ?? 0));
        $this->assertSame('Luca Verdi', $contacts['data']['items'][0]['name']);

        $deadlines = AiAssistantTools::run('list_deadlines', [
            'status' => 'open',
            'cost_center' => 'Flotta',
            'limit' => 10,
        ], $uid, $user);
        $this->assertTrue($deadlines['ok']);
        $this->assertSame(1, (int) ($deadlines['data']['count'] ?? 0));
        $this->assertSame('Assicurazione auto', $deadlines['data']['items'][0]['title']);
        $this->assertSame('Flotta', $deadlines['data']['items'][0]['cost_center']);
    }

    public function testListDocumentsFilesPeopleRolesShoppingCategories(): void
    {
        $uid = $this->user('FullRead', 'ai-fullread@example.test');
        $user = ['id' => $uid, 'modules_json' => ''];
        $hid = Household::ensure($uid);
        HouseholdPerson::syncFromMembers($uid);
        HouseholdRole::ensureDefaults($hid);

        CompanyAsset::create([
            'user_id' => $uid,
            'household_id' => $hid,
            'kind' => CompanyAsset::KIND_DOCUMENT,
            'title' => 'Contratto fornitore Zeta',
            'original_name' => 'contratto-zeta.pdf',
            'path' => '/uploads/documents/contratto-zeta.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 50,
            'share_mode' => 'private',
            'supplier' => 'Zeta SpA',
            'cost_center' => 'Acquisti',
            'document_date' => '2026-12-01',
            'currency' => 'EUR',
        ]);
        CompanyAsset::create([
            'user_id' => $uid,
            'household_id' => $hid,
            'kind' => CompanyAsset::KIND_FILE,
            'title' => 'Manuale Zeta',
            'original_name' => 'manuale-zeta.pdf',
            'path' => '/uploads/files/manuale-zeta.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 40,
            'share_mode' => 'private',
        ]);
        $list = ShoppingList::ensureOpen($uid);
        ShoppingList::addItem((int) $list['id'], $uid, 'Carta A4 Zeta');
        Category::create([
            'user_id' => $uid,
            'name' => 'Materiale Zeta',
            'type' => 'expense',
            'color' => '#336699',
        ]);

        $docs = AiAssistantTools::run('list_documents', ['query' => 'Zeta', 'limit' => 10], $uid, $user);
        $this->assertTrue($docs['ok']);
        $this->assertSame(1, (int) ($docs['data']['count'] ?? 0));
        $this->assertSame('Contratto fornitore Zeta', $docs['data']['items'][0]['title']);

        $files = AiAssistantTools::run('list_files', ['query' => 'Manuale', 'limit' => 10], $uid, $user);
        $this->assertTrue($files['ok']);
        $this->assertSame(1, (int) ($files['data']['count'] ?? 0));

        $people = AiAssistantTools::run('list_people', ['query' => 'FullRead', 'limit' => 10], $uid, $user);
        $this->assertTrue($people['ok']);
        $this->assertGreaterThanOrEqual(1, (int) ($people['data']['count'] ?? 0));

        $roles = AiAssistantTools::run('list_roles', ['limit' => 20], $uid, $user);
        $this->assertTrue($roles['ok']);
        $this->assertGreaterThanOrEqual(1, (int) ($roles['data']['count'] ?? 0));

        $shopping = AiAssistantTools::run('list_shopping', ['query' => 'Carta', 'limit' => 20], $uid, $user);
        $this->assertTrue($shopping['ok']);
        $this->assertSame(1, (int) ($shopping['data']['count'] ?? 0));
        $this->assertSame('Carta A4 Zeta', $shopping['data']['items'][0]['label']);

        $categories = AiAssistantTools::run('list_categories', ['query' => 'Zeta', 'limit' => 20], $uid, $user);
        $this->assertTrue($categories['ok']);
        $this->assertSame(1, (int) ($categories['data']['count'] ?? 0));

        $search = AiAssistantTools::run('search_app', [
            'query' => 'Zeta',
            'section' => 'all',
            'limit' => 10,
        ], $uid, $user);
        $this->assertTrue($search['ok']);
        $sections = (array) ($search['data']['sections'] ?? []);
        $this->assertArrayHasKey('documents', $sections);
        $this->assertArrayHasKey('files', $sections);
        $this->assertArrayHasKey('shopping', $sections);
        $this->assertArrayHasKey('categories', $sections);
    }

    public function testListDocumentsRespectsOwnershipIsolation(): void
    {
        $owner = $this->user('OwnerDocs', 'ai-owner-docs@example.test');
        $stranger = $this->user('StrangerDocs', 'ai-stranger-docs@example.test');
        $hidOwner = Household::ensure($owner);
        Household::ensure($stranger);
        CompanyAsset::create([
            'user_id' => $owner,
            'household_id' => $hidOwner,
            'kind' => CompanyAsset::KIND_DOCUMENT,
            'title' => 'Documento Segreto Owner',
            'original_name' => 'segreto.pdf',
            'path' => '/uploads/documents/segreto.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 10,
            'share_mode' => 'private',
        ]);

        $result = AiAssistantTools::run('list_documents', [
            'query' => 'Segreto',
            'limit' => 10,
        ], $stranger, ['id' => $stranger, 'modules_json' => '']);
        $this->assertTrue($result['ok']);
        $this->assertSame(0, (int) ($result['data']['count'] ?? 0));
    }

    public function testListContactsHidesPrivateSharedWithoutPermission(): void
    {
        $owner = $this->user('OwnerC', 'ai-owner-c@example.test');
        $guest = $this->user('GuestC', 'ai-guest-c@example.test');
        Household::ensure($owner);
        Household::ensure($guest);
        $invite = Household::invite($owner, 'ai-guest-c@example.test');
        Household::acceptToken($guest, $invite['token']);
        HouseholdPerson::syncFromMembers($owner);

        Contact::create([
            'user_id' => $owner,
            'display_as' => 'Privato Owner',
            'shared_with_family' => 0,
        ]);
        Contact::create([
            'user_id' => $owner,
            'display_as' => 'Condiviso Owner',
            'shared_with_family' => 1,
        ]);

        $hid = Household::ensure($owner);
        HouseholdRole::ensureDefaults($hid);
        $collab = null;
        foreach (HouseholdRole::listed($hid) as $role) {
            if (($role['code'] ?? '') === 'collaboratore') {
                $collab = $role;
                break;
            }
        }
        $this->assertNotNull($collab);
        $perms = HouseholdAccess::defaultPermissions(true);
        $perms['contacts'] = ['view' => false, 'edit' => false];
        HouseholdRole::updateRole((int) $collab['id'], $hid, [
            'name' => (string) $collab['name'],
            'code' => (string) $collab['code'],
            'description' => '',
            'is_active' => 1,
            'sort_order' => (int) $collab['sort_order'],
            'permissions' => $perms,
        ]);

        $result = AiAssistantTools::run('list_contacts', [
            'query' => 'Owner',
            'limit' => 20,
        ], $guest, ['id' => $guest, 'modules_json' => '']);
        $this->assertTrue($result['ok']);
        $names = array_column($result['data']['items'] ?? [], 'name');
        $this->assertNotContains('Privato Owner', $names);
        $this->assertNotContains('Condiviso Owner', $names);
    }

    public function testDefinitionsIncludeNewReadTools(): void
    {
        $uid = $this->user('Defs', 'ai-defs@example.test');
        $tools = AiAssistantTools::definitions(['id' => $uid, 'modules_json' => '']);
        $names = array_map(static fn (array $t): string => (string) ($t['function']['name'] ?? ''), $tools);
        foreach ([
            'list_contacts', 'list_documents', 'list_files', 'list_people',
            'list_roles', 'list_shopping', 'list_categories', 'list_ledgers', 'create_ledger', 'search_app',
        ] as $expected) {
            $this->assertContains($expected, $names);
        }
        $this->assertFalse(AiAssistantTools::mutatesData('list_documents'));
        $this->assertFalse(AiAssistantTools::mutatesData('list_shopping'));
        $this->assertFalse(AiAssistantTools::mutatesData('list_ledgers'));
        $this->assertFalse(AiAssistantTools::mutatesData('search_app'));
        $this->assertTrue(AiAssistantTools::mutatesData('create_ledger'));
        $roleForm = (string) file_get_contents(dirname(__DIR__) . '/views/app/household-role-form.php');
        $this->assertStringContainsString('HouseholdAccess::sections()', $roleForm);
        $this->assertSame('Schede contabili', HouseholdAccess::sections()['ledgers']);
    }

    public function testCreateAndListLedgersUseFormCalculations(): void
    {
        $uid = $this->user('Ledgers', 'ai-ledgers@example.test');
        $user = ['id' => $uid, 'modules_json' => ''];

        $created = AiAssistantTools::run('create_ledger', [
            'subject' => 'Studio Verdi',
            'invoice_on' => '2026-12-10',
            'description' => '',
            'taxable_amount' => '1.000,00',
            'pension_fund_percent' => '4',
            'vat_percent' => '22',
            'withholding_percent' => '20',
            'debit_amount' => '1.068,80',
            'credit_amount' => '0',
            'payment_description' => 'Bonifico',
            'cost_center' => 'Sede',
        ], $uid, $user);
        $this->assertTrue($created['ok'], (string) ($created['message'] ?? ''));
        $row = AccountingLedger::find((int) ($created['data']['id'] ?? 0));
        $this->assertNotNull($row);
        $this->assertSame('Studio Verdi', $row['subject']);
        $this->assertSame('', (string) $row['description']);
        $this->assertEqualsWithDelta(1000.0, (float) $row['taxable_amount'], 0.001);
        $this->assertEqualsWithDelta(40.0, (float) $row['pension_fund_amount'], 0.001);
        $this->assertEqualsWithDelta(228.8, (float) $row['vat_amount'], 0.001);
        $this->assertEqualsWithDelta(1268.8, (float) $row['total_amount'], 0.001);
        $this->assertEqualsWithDelta(200.0, (float) $row['withholding_amount'], 0.001);
        $this->assertEqualsWithDelta(1068.8, (float) $row['net_amount'], 0.001);
        $this->assertSame('Sede', $row['cost_center']);

        $listed = AiAssistantTools::run('list_ledgers', [
            'query' => 'Verdi',
            'limit' => 10,
        ], $uid, $user);
        $this->assertTrue($listed['ok']);
        $this->assertSame(1, (int) ($listed['data']['count'] ?? 0));
        $this->assertSame('Studio Verdi', $listed['data']['items'][0]['subject']);

        $byAmount = AiAssistantTools::run('list_ledgers', [
            'query' => '1.000,00',
            'limit' => 10,
        ], $uid, $user);
        $this->assertTrue($byAmount['ok']);
        $this->assertSame(1, (int) ($byAmount['data']['count'] ?? 0));

        $missing = AiAssistantTools::run('create_ledger', [
            'subject' => 'Senza centro',
            'invoice_on' => '2026-12-11',
            'taxable_amount' => '100',
            'vat_percent' => '22',
            'debit_amount' => '122',
            'credit_amount' => '0',
            'payment_description' => 'Bonifico',
        ], $uid, $user);
        $this->assertFalse($missing['ok']);
        $this->assertSame(1, (int) Database::fetch('SELECT COUNT(*) AS c FROM accounting_ledgers WHERE user_id = ?', [$uid])['c']);
    }

    public function testLedgersDeniedWhenModuleDisabled(): void
    {
        $uid = $this->user('NoLedgers', 'ai-no-ledgers@example.test');
        $user = ['id' => $uid, 'modules_json' => json_encode(['ledgers' => false], JSON_THROW_ON_ERROR)];

        $listed = AiAssistantTools::run('list_ledgers', ['query' => 'Verdi'], $uid, $user);
        $this->assertFalse($listed['ok']);
        $this->assertStringContainsString('schede contabili', strtolower((string) $listed['message']));

        $created = AiAssistantTools::run('create_ledger', [
            'subject' => 'Studio Verdi',
            'invoice_on' => '2026-12-10',
            'taxable_amount' => '100',
            'vat_percent' => '22',
            'debit_amount' => '122',
            'credit_amount' => '0',
            'payment_description' => 'Bonifico',
            'cost_center' => 'Sede',
        ], $uid, $user);
        $this->assertFalse($created['ok']);
        $this->assertSame(0, (int) Database::fetch('SELECT COUNT(*) AS c FROM accounting_ledgers WHERE user_id = ?', [$uid])['c']);
    }

    public function testLedgerToolsRespectViewAndEditPermissions(): void
    {
        $owner = $this->user('OwnerLedgers', 'ai-owner-ledgers@example.test');
        $guest = $this->user('GuestLedgers', 'ai-guest-ledgers@example.test');
        Household::ensure($owner);
        Household::ensure($guest);
        $invite = Household::invite($owner, 'ai-guest-ledgers@example.test');
        Household::acceptToken($guest, $invite['token']);
        HouseholdPerson::syncFromMembers($owner);

        AccountingLedger::create([
            'user_id' => $owner,
            'subject' => 'Condivisa Owner',
            'invoice_on' => '2026-12-01',
            'description' => 'Visibile',
            'taxable_amount' => 100,
            'pension_fund_percent' => 0,
            'pension_fund_amount' => 0,
            'vat_percent' => 22,
            'vat_amount' => 22,
            'total_amount' => 122,
            'withholding_percent' => 0,
            'withholding_amount' => 0,
            'net_amount' => 122,
            'debit_amount' => 122,
            'credit_amount' => 0,
            'payment_description' => 'Bonifico',
            'cost_center' => 'Sede',
            'hide_from_family' => 0,
        ]);
        AccountingLedger::create([
            'user_id' => $guest,
            'subject' => 'Propria Guest',
            'invoice_on' => '2026-12-02',
            'description' => '',
            'taxable_amount' => 50,
            'pension_fund_percent' => 0,
            'pension_fund_amount' => 0,
            'vat_percent' => 22,
            'vat_amount' => 11,
            'total_amount' => 61,
            'withholding_percent' => 0,
            'withholding_amount' => 0,
            'net_amount' => 61,
            'debit_amount' => 61,
            'credit_amount' => 0,
            'payment_description' => 'Contanti',
            'cost_center' => 'Sede',
            'hide_from_family' => 0,
        ]);

        $hid = Household::ensure($owner);
        HouseholdRole::ensureDefaults($hid);
        $collab = null;
        foreach (HouseholdRole::listed($hid) as $role) {
            if (($role['code'] ?? '') === 'collaboratore') {
                $collab = $role;
                break;
            }
        }
        $this->assertNotNull($collab);
        $perms = HouseholdAccess::defaultPermissions(true);
        $perms['ledgers'] = ['view' => false, 'edit' => false];
        HouseholdRole::updateRole((int) $collab['id'], $hid, [
            'name' => (string) $collab['name'],
            'code' => (string) $collab['code'],
            'description' => '',
            'is_active' => 1,
            'sort_order' => (int) $collab['sort_order'],
            'permissions' => $perms,
        ]);

        $guestUser = ['id' => $guest, 'modules_json' => ''];
        $listed = AiAssistantTools::run('list_ledgers', ['limit' => 20], $guest, $guestUser);
        $this->assertTrue($listed['ok']);
        $subjects = array_column($listed['data']['items'] ?? [], 'subject');
        $this->assertContains('Propria Guest', $subjects);
        $this->assertNotContains('Condivisa Owner', $subjects);

        $tools = AiAssistantTools::definitions($guestUser);
        $names = array_map(static fn (array $t): string => (string) ($t['function']['name'] ?? ''), $tools);
        $this->assertContains('list_ledgers', $names);
        $this->assertNotContains('create_ledger', $names);

        $created = AiAssistantTools::run('create_ledger', [
            'subject' => 'Non salvata',
            'invoice_on' => '2026-12-03',
            'taxable_amount' => '10',
            'vat_percent' => '22',
            'debit_amount' => '12,20',
            'credit_amount' => '0',
            'payment_description' => 'Bonifico',
            'cost_center' => 'Sede',
        ], $guest, $guestUser);
        $this->assertFalse($created['ok']);
        $this->assertStringContainsString('permesso', strtolower((string) $created['message']));
        $this->assertSame(0, (int) Database::fetch(
            'SELECT COUNT(*) AS c FROM accounting_ledgers WHERE user_id = ? AND subject = ?',
            [$guest, 'Non salvata']
        )['c']);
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
