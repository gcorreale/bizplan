<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Models\Account;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Deadline;
use App\Models\Event;
use App\Models\Household;
use App\Models\Transaction;
use App\Models\User;
use App\Models\WorkReport;
use App\Controllers\App\DataPortabilityController;
use App\Services\UserDataPortability;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionMethod;

final class UserDataPortabilityTest extends DatabaseTestCase
{
    public function testDataPageTabsKeepExportAndImportSeparate(): void
    {
        $sections = UserDataPortability::sections();
        $preview = null;
        $tab = 'esporta';
        ob_start();
        require dirname(__DIR__) . '/views/app/data-portability.php';
        $exportHtml = (string) ob_get_clean();
        $this->assertStringContainsString('data-io-tabs', $exportHtml);
        $this->assertStringContainsString('Scarica il file', $exportHtml);
        $this->assertStringContainsString('data-io-actions', $exportHtml);
        $this->assertStringNotContainsString('File JSON', $exportHtml);

        $tab = 'importa';
        ob_start();
        require dirname(__DIR__) . '/views/app/data-portability.php';
        $importHtml = (string) ob_get_clean();
        $this->assertStringContainsString('File JSON', $importHtml);
        $this->assertStringContainsString('data-io-file', $importHtml);
        $this->assertStringNotContainsString('Scarica il file', $importHtml);

        $tab = 'cancella';
        ob_start();
        require dirname(__DIR__) . '/views/app/data-portability.php';
        $wipeHtml = (string) ob_get_clean();
        $this->assertStringContainsString('Cancella dati', $wipeHtml);
        $this->assertStringContainsString('/app/dati/cancella', $wipeHtml);
        $this->assertStringContainsString('/app/azienda?tab=dati&amp;sezione=cancella', $wipeHtml);
        $this->assertStringContainsString('data-wipe-double-confirm', $wipeHtml);
        $this->assertStringContainsString('confirm_text', $wipeHtml);
        $this->assertStringNotContainsString('Scarica il file', $wipeHtml);

        $tabMethod = new ReflectionMethod(DataPortabilityController::class, 'tab');
        $controller = new DataPortabilityController();
        $this->assertSame('esporta', $tabMethod->invoke($controller, '', false));
        $this->assertSame('importa', $tabMethod->invoke($controller, '', true));
        $this->assertSame('importa', $tabMethod->invoke($controller, 'importa', false));
        $this->assertSame('cancella', $tabMethod->invoke($controller, 'cancella', false));
    }

    public function testWipeOperationalKeepsUserAccount(): void
    {
        $userId = User::create([
            'name' => 'Wipe User',
            'email' => 'wipe-user@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        Household::ensure($userId);
        Account::create([
            'user_id' => $userId,
            'name' => 'Conto',
            'type' => 'checking',
            'opening_balance' => 100,
        ]);
        Event::create([
            'user_id' => $userId,
            'title' => 'Appuntamento',
            'start_at' => '2026-11-30 10:00:00',
            'end_at' => '2026-11-30 11:00:00',
            'all_day' => 0,
            'shared_with_family' => 0,
        ]);
        Deadline::create([
            'user_id' => $userId,
            'title' => 'Rata',
            'due_on' => '2026-12-01',
            'amount' => 50,
            'is_active' => 1,
        ]);
        WorkReport::create([
            'user_id' => $userId,
            'report_date' => '2026-11-30',
            'weather' => 'Buono',
            'job_number' => 'W1',
            'site_description' => 'Cantiere',
            'client_name' => 'Cliente',
            'supervisor_name' => 'Wipe',
            'work_description' => 'Lavori',
            'notes' => '',
            'duration_minutes' => 480,
            'personnel_json' => '[]',
            'equipment_json' => '[]',
            'materials_json' => '[]',
            'subcontractors_json' => '[]',
            'shared_with_family' => 0,
        ]);

        $result = UserDataPortability::wipeOperational($userId);
        $this->assertContains('events', $result['cleared']);
        $this->assertContains('deadlines', $result['cleared']);
        $this->assertContains('work_reports', $result['cleared']);
        $this->assertSame(0, (int) (Database::fetch('SELECT COUNT(*) AS c FROM events WHERE user_id = ?', [$userId])['c'] ?? 1));
        $this->assertSame(0, (int) (Database::fetch('SELECT COUNT(*) AS c FROM deadlines WHERE user_id = ?', [$userId])['c'] ?? 1));
        $this->assertSame(0, (int) (Database::fetch('SELECT COUNT(*) AS c FROM accounts WHERE user_id = ?', [$userId])['c'] ?? 1));
        $this->assertSame(0, (int) (Database::fetch('SELECT COUNT(*) AS c FROM work_reports WHERE user_id = ?', [$userId])['c'] ?? 1));
        $user = User::find($userId);
        $this->assertNotNull($user);
        $this->assertSame('wipe-user@example.test', $user['email']);
        $this->assertSame('Wipe User', $user['name']);
    }

    protected function tearDown(): void
    {
        try {
            foreach (Database::fetchAll('SELECT path FROM company_assets') as $row) {
                $path = (string) ($row['path'] ?? '');
                if (str_starts_with($path, '/uploads/')) {
                    $full = dirname(__DIR__) . '/public' . $path;
                    if (is_file($full)) {
                        @unlink($full);
                    }
                }
            }
        } catch (\Throwable) {
        }
        $root = dirname(__DIR__) . '/storage/imports';
        if (is_dir($root)) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($iterator as $file) {
                if ($file->getFilename() === '.gitkeep') {
                    continue;
                }
                if ($file->isDir()) {
                    @rmdir($file->getPathname());
                } else {
                    @unlink($file->getPathname());
                }
            }
        }
        parent::tearDown();
    }

    public function testExportOmitsSecretsAndUnselectedSections(): void
    {
        $ada = $this->user('Ada', 'ada-export@example.test', 'hash-segreto', 'SEGRETO2FA');
        Account::create([
            'user_id' => $ada,
            'name' => 'Corrente',
            'type' => 'checking',
            'opening_balance' => 10,
        ]);
        Category::create(['user_id' => $ada, 'name' => 'Casa', 'type' => 'expense', 'color' => '#D4784A']);
        Transaction::create([
            'user_id' => $ada,
            'account_id' => 1,
            'type' => 'expense',
            'amount' => 12.5,
            'occurred_on' => '2026-11-01',
            'description' => 'Spesa',
        ]);

        $document = UserDataPortability::export($ada, ['profile', 'accounts']);
        $json = UserDataPortability::toJson($document);

        $this->assertSame(UserDataPortability::FORMAT, $document['format']);
        $this->assertArrayHasKey('profile', $document);
        $this->assertArrayHasKey('accounts', $document);
        $this->assertArrayNotHasKey('transactions', $document);
        $this->assertArrayNotHasKey('password', $document['profile']);
        $this->assertArrayNotHasKey('twofa_secret', $document['profile']);
        $this->assertSame('Ada', $document['profile']['name']);
        $this->assertSame('Corrente', $document['accounts'][0]['name']);
        $this->assertStringNotContainsString('hash-segreto', $json);
        $this->assertStringNotContainsString('SEGRETO2FA', $json);
    }

    public function testRoundTripKeepsOwnDataAndDropsForeignIds(): void
    {
        [$ada, $bea] = $this->family();
        $account = Account::create([
            'user_id' => $ada,
            'name' => 'Corrente',
            'type' => 'checking',
            'currency' => 'EUR',
            'opening_balance' => 100,
            'balance_adjustment' => 5,
            'color' => '#1F5C45',
        ]);
        $beaAccount = Account::create([
            'user_id' => $bea,
            'name' => 'Risparmi Bea',
            'type' => 'savings',
        ]);
        $category = Category::create([
            'user_id' => $ada,
            'name' => 'Casa',
            'type' => 'expense',
            'color' => '#D4784A',
        ]);
        Transaction::create([
            'user_id' => $ada,
            'account_id' => $account,
            'category_id' => $category,
            'type' => 'expense',
            'amount' => 40,
            'description' => 'Affitto',
            'payment_method' => 'transfer',
            'occurred_on' => '2026-11-02',
            'hide_from_family' => 1,
        ]);
        Transaction::create([
            'user_id' => $ada,
            'account_id' => $account,
            'type' => 'transfer',
            'amount' => 15,
            'occurred_on' => '2026-11-03',
            'transfer_to_user_id' => $bea,
            'transfer_to_account_id' => $beaAccount,
            'description' => 'Rimborso',
        ]);
        Budget::create([
            'user_id' => $ada,
            'category_id' => $category,
            'amount' => 200,
            'period' => 'monthly',
            'year' => 2026,
            'month' => 11,
        ]);
        Event::create([
            'user_id' => $ada,
            'title' => 'Cantiere',
            'start_at' => '2026-11-20 09:00:00',
            'interested_user_id' => $ada,
            'shared_with_family' => 1,
            'remind_before_minutes' => 60,
        ]);
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Bolletta',
            'due_on' => '2026-11-30',
            'amount' => 80,
            'payer_mode' => 'member',
            'payer_user_id' => $bea,
            'installment_group_id' => 'gruppo1',
            'installment_number' => 1,
            'installment_total' => 2,
        ]);
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Bolletta',
            'due_on' => '2026-12-30',
            'amount' => 80,
            'payer_mode' => 'member',
            'payer_user_id' => $bea,
            'installment_group_id' => 'gruppo1',
            'installment_number' => 2,
            'installment_total' => 2,
        ]);
        $contact = Contact::create([
            'user_id' => $ada,
            'first_name' => 'Mario',
            'last_name' => 'Rossi',
            'display_as' => 'Mario Rossi',
            'phone' => '3331112222',
            'linked_user_id' => $bea,
        ]);
        Contact::addNote($contact, $ada, 'Chiamare lunedì');
        Contact::addNote($contact, $bea, 'Nota di Bea');
        WorkReport::create([
            'user_id' => $ada,
            'report_date' => '2026-11-04',
            'client_name' => 'Cliente',
            'work_description' => 'Posa',
            'personnel_json' => '[{"name":"Ada"}]',
            'duration_minutes' => 90,
        ]);
        $dir = dirname(__DIR__) . '/public/uploads/documents';
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $relative = '/uploads/documents/portability-test.txt';
        file_put_contents(dirname(__DIR__) . '/public' . $relative, "Contratto di prova\n");
        $assetId = Database::insert(
            'INSERT INTO company_assets (user_id, household_id, kind, title, original_name, path, mime, size_bytes, share_mode)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$ada, Household::ensure($ada), 'document', 'Contratto', 'contratto.txt', $relative, 'text/plain', 20, 'selected']
        );
        Database::insert('INSERT INTO company_asset_shares (asset_id, user_id) VALUES (?, ?)', [$assetId, $bea]);

        $document = UserDataPortability::export($ada, array_keys(UserDataPortability::sections()));
        $this->assertStringNotContainsString('hash-segreto', UserDataPortability::toJson($document));

        $carlo = $this->user('Carlo', 'carlo-import@example.test');
        $result = UserDataPortability::import($carlo, $document, array_keys(UserDataPortability::sections()), 'add');

        $this->assertSame(1, $result['imported']['profile']);
        $this->assertSame('Ada', Database::fetch('SELECT name FROM users WHERE id = ?', [$carlo])['name']);
        $this->assertSame('carlo-import@example.test', Database::fetch('SELECT email FROM users WHERE id = ?', [$carlo])['email']);
        $this->assertSame('hash-carlo', Database::fetch('SELECT password FROM users WHERE id = ?', [$carlo])['password']);
        $this->assertSame(1, (int) Database::fetch('SELECT COUNT(*) AS c FROM accounts WHERE user_id = ?', [$carlo])['c']);
        $tx = Database::fetch('SELECT * FROM transactions WHERE user_id = ? AND type = ?', [$carlo, 'expense']);
        $this->assertSame('Affitto', $tx['description']);
        $this->assertSame(40.0, (float) $tx['amount']);
        $this->assertSame((int) $tx['user_id'], $carlo);
        $transfer = Database::fetch('SELECT * FROM transactions WHERE user_id = ? AND type = ?', [$carlo, 'transfer']);
        $this->assertNull($transfer['transfer_to_user_id']);
        $this->assertNotNull(Database::fetch('SELECT id FROM events WHERE user_id = ? AND title = ?', [$carlo, 'Cantiere']));
        $this->assertSame(1, (int) Database::fetch('SELECT COUNT(*) AS c FROM budgets WHERE user_id = ?', [$carlo])['c']);
        $groups = Database::fetchAll('SELECT DISTINCT installment_group_id FROM deadlines WHERE user_id = ?', [$carlo]);
        $this->assertCount(1, $groups);
        $this->assertNotSame('gruppo1', (string) $groups[0]['installment_group_id']);
        $importedContact = Database::fetch('SELECT * FROM contacts WHERE user_id = ? AND display_as = ?', [$carlo, 'Mario Rossi']);
        $this->assertNotNull($importedContact);
        $this->assertNull($importedContact['linked_user_id']);
        $notes = Database::fetchAll('SELECT body, user_id FROM contact_notes WHERE contact_id = ? ORDER BY id', [(int) $importedContact['id']]);
        $this->assertSame(['Chiamare lunedì'], array_column($notes, 'body'));
        $this->assertSame($carlo, (int) $notes[0]['user_id']);
        $report = Database::fetch('SELECT personnel_json FROM work_reports WHERE user_id = ?', [$carlo]);
        $this->assertSame('Ada', json_decode((string) $report['personnel_json'], true)[0]['name']);
        $copy = Database::fetch('SELECT * FROM company_assets WHERE user_id = ?', [$carlo]);
        $this->assertNotNull($copy);
        $this->assertStringStartsWith('/uploads/documents/', (string) $copy['path']);
        $this->assertNotSame($relative, $copy['path']);
        $this->assertSame("Contratto di prova\n", file_get_contents(dirname(__DIR__) . '/public' . $copy['path']));
        $this->assertSame(0, (int) Database::fetch('SELECT COUNT(*) AS c FROM company_asset_shares WHERE asset_id = ?', [(int) $copy['id']])['c']);
        $this->assertStringContainsString('trasferimenti', implode(' ', $result['warnings']));
    }

    public function testImportSelectionAndReplace(): void
    {
        $ada = $this->user('Ada', 'ada-replace@example.test');
        Account::create(['user_id' => $ada, 'name' => 'Vecchio', 'type' => 'cash', 'opening_balance' => 3]);
        $oldAccount = (int) Database::fetch('SELECT id FROM accounts WHERE user_id = ?', [$ada])['id'];
        Transaction::create([
            'user_id' => $ada,
            'account_id' => $oldAccount,
            'type' => 'income',
            'amount' => 9,
            'occurred_on' => '2026-01-01',
        ]);
        $source = $this->user('Fonte', 'fonte-replace@example.test');
        Account::create(['user_id' => $source, 'name' => 'Nuovo', 'type' => 'checking', 'opening_balance' => 50]);
        $sourceAccount = (int) Database::fetch('SELECT id FROM accounts WHERE user_id = ?', [$source])['id'];
        Transaction::create([
            'user_id' => $source,
            'account_id' => $sourceAccount,
            'type' => 'income',
            'amount' => 20,
            'occurred_on' => '2026-02-01',
            'description' => 'Incasso',
        ]);
        $document = UserDataPortability::export($source, ['accounts', 'transactions']);

        $onlyAccounts = UserDataPortability::import($ada, $document, ['accounts'], 'add');
        $this->assertSame(1, $onlyAccounts['imported']['accounts']);
        $this->assertArrayNotHasKey('transactions', $onlyAccounts['imported']);
        $this->assertSame(2, (int) Database::fetch('SELECT COUNT(*) AS c FROM accounts WHERE user_id = ?', [$ada])['c']);
        $this->assertSame(1, (int) Database::fetch('SELECT COUNT(*) AS c FROM transactions WHERE user_id = ?', [$ada])['c']);

        $replaced = UserDataPortability::import($ada, $document, ['accounts', 'transactions'], 'replace');
        $this->assertSame(1, $replaced['imported']['accounts']);
        $this->assertSame(1, $replaced['imported']['transactions']);
        $accounts = Database::fetchAll('SELECT name FROM accounts WHERE user_id = ?', [$ada]);
        $this->assertSame(['Nuovo'], array_column($accounts, 'name'));
        $tx = Database::fetch('SELECT description, amount FROM transactions WHERE user_id = ?', [$ada]);
        $this->assertSame('Incasso', $tx['description']);
        $this->assertSame(20.0, (float) $tx['amount']);
    }

    public function testMovementsCreateMissingAccountsWhenAccountsAreNotSelected(): void
    {
        $ada = $this->user('Ada', 'ada-deps@example.test');
        $account = Account::create(['user_id' => $ada, 'name' => 'Cassa', 'type' => 'cash']);
        Transaction::create([
            'user_id' => $ada,
            'account_id' => $account,
            'type' => 'expense',
            'amount' => 4,
            'occurred_on' => '2026-03-01',
            'description' => 'Caffè',
        ]);
        $document = UserDataPortability::export($ada, ['transactions']);
        $bea = $this->user('Bea', 'bea-deps@example.test');

        $result = UserDataPortability::import($bea, $document, ['transactions'], 'add');

        $this->assertSame(1, $result['imported']['transactions']);
        $this->assertSame(1, $result['created']['accounts']);
        $created = Database::fetch('SELECT name, type FROM accounts WHERE user_id = ?', [$bea]);
        $this->assertSame('Cassa', $created['name']);
        $this->assertSame('cash', $created['type']);
    }

    public function testRejectsForeignFileAndKeepsPassword(): void
    {
        $ada = $this->user('Ada', 'ada-safe@example.test', 'hash-ada');
        $this->expectException(\RuntimeException::class);
        UserDataPortability::parse('{"format":"altro","version":1,"profile":{"name":"X"}}');
        $this->assertSame('hash-ada', Database::fetch('SELECT password FROM users WHERE id = ?', [$ada])['password']);
    }

    public function testStageReadsOnlyThatUsersFile(): void
    {
        $ada = $this->user('Ada', 'ada-stage@example.test');
        $document = UserDataPortability::export($ada, ['profile']);
        $token = UserDataPortability::stage($ada, UserDataPortability::toJson($document));
        $read = UserDataPortability::readStaged($ada, $token);
        $this->assertSame('Ada', $read['profile']['name']);
        $summary = UserDataPortability::summarize($read);
        $this->assertSame(1, $summary['sections']['profile']['count']);
        $this->assertArrayNotHasKey('accounts', $summary['sections']);

        $bea = $this->user('Bea', 'bea-stage@example.test');
        $this->expectException(\RuntimeException::class);
        UserDataPortability::readStaged($bea, $token);
    }

    public function testHouseholdTransferRelinksWhenDestinationStillExists(): void
    {
        [$ada, $bea] = $this->family();
        $from = Account::create(['user_id' => $ada, 'name' => 'Ada', 'type' => 'checking']);
        Account::create(['user_id' => $bea, 'name' => 'Bea', 'type' => 'checking']);
        Transaction::create([
            'user_id' => $ada,
            'account_id' => $from,
            'type' => 'transfer',
            'amount' => 8,
            'occurred_on' => '2026-04-01',
            'transfer_to_user_id' => $bea,
            'transfer_to_account_id' => (int) Database::fetch('SELECT id FROM accounts WHERE user_id = ?', [$bea])['id'],
        ]);
        $document = UserDataPortability::export($ada, ['accounts', 'transactions']);
        UserDataPortability::import($ada, $document, ['accounts', 'transactions'], 'add');
        $copies = Database::fetchAll(
            'SELECT transfer_to_user_id, transfer_to_account_id FROM transactions WHERE user_id = ? AND type = ? ORDER BY id',
            [$ada, 'transfer']
        );
        $this->assertCount(2, $copies);
        $this->assertSame($bea, (int) $copies[1]['transfer_to_user_id']);
        $this->assertGreaterThan(0, (int) $copies[1]['transfer_to_account_id']);
    }

    public function testFamilyPlanBizPlanCompatibleFileImportsTransactions(): void
    {
        $document = [
            'format' => UserDataPortability::FORMAT,
            'version' => UserDataPortability::VERSION,
            'exported_at' => '2026-11-30T10:36:37+01:00',
            'app' => 'FamilyPlan',
            'source' => 'familyplan',
            'transactions' => [[
                'id' => 1,
                'account_id' => 1,
                'category_id' => 31,
                'type' => 'expense',
                'amount' => 35,
                'description' => 'Carburante FP',
                'payment_method' => '',
                'hide_from_family' => 0,
                'to_cash' => 0,
                'occurred_on' => '2026-09-22',
                'created_at' => '2026-09-22 21:28:09',
                'updated_at' => '2026-09-22 21:28:09',
                'account_name' => 'Poste',
                'account_type' => 'credit',
                'account_currency' => 'EUR',
                'category_name' => 'Carburante',
                'category_type' => 'expense',
                'transfer_to_email' => null,
                'transfer_to_account_name' => null,
            ]],
        ];
        $raw = UserDataPortability::toJson($document);
        $parsed = UserDataPortability::parse($raw);
        $this->assertSame('familyplan', $parsed['source']);

        $ada = $this->user('Ada', 'ada-from-fp@example.test');
        $token = UserDataPortability::stage($ada, $raw);
        $staged = UserDataPortability::readStaged($ada, $token);
        $result = UserDataPortability::import($ada, $staged, ['transactions'], 'add');
        $this->assertSame(1, $result['imported']['transactions']);
        $this->assertSame(1, $result['created']['accounts']);
        $this->assertSame(1, $result['created']['categories']);
        $tx = Database::fetch('SELECT description, amount FROM transactions WHERE user_id = ?', [$ada]);
        $this->assertSame('Carburante FP', $tx['description']);
        $this->assertSame(35.0, (float) $tx['amount']);
    }

    public function testFamilyPlanCompatibleExportMapsSharedSections(): void
    {
        $ada = $this->user('Ada', 'ada-fp@example.test');
        $account = Account::create([
            'user_id' => $ada,
            'name' => 'Corrente',
            'type' => 'checking',
            'opening_balance' => 100,
        ]);
        $category = Category::create(['user_id' => $ada, 'name' => 'Casa', 'type' => 'expense', 'color' => '#D4784A']);
        Transaction::create([
            'user_id' => $ada,
            'account_id' => $account,
            'category_id' => $category,
            'type' => 'savings',
            'amount' => 15,
            'occurred_on' => '2026-05-01',
            'description' => 'Salvadanaio',
        ]);
        Transaction::create([
            'user_id' => $ada,
            'account_id' => $account,
            'type' => 'withdrawal',
            'amount' => 5,
            'occurred_on' => '2026-05-02',
            'to_cash' => 1,
        ]);
        Budget::create([
            'user_id' => $ada,
            'category_id' => $category,
            'amount' => 200,
            'period' => 'monthly',
            'year' => 2026,
            'month' => 5,
        ]);
        Event::create([
            'user_id' => $ada,
            'interested_user_id' => $ada,
            'title' => 'Riunione',
            'start_at' => '2026-05-10 10:00:00',
            'all_day' => 0,
            'shared_with_family' => 1,
        ]);
        Deadline::create([
            'user_id' => $ada,
            'title' => 'Bolletta',
            'due_on' => '2026-06-01',
            'amount' => 40,
            'payer_mode' => 'self',
            'payer_user_id' => $ada,
            'installment_number' => 1,
            'installment_total' => 2,
            'installment_group_id' => 'grp-bolletta',
        ]);
        $contactId = Contact::create([
            'user_id' => $ada,
            'first_name' => 'Luca',
            'last_name' => 'Rossi',
            'display_as' => 'Luca Rossi',
        ]);
        Contact::addNote($contactId, $ada, 'Cliente fedele');

        $payload = UserDataPortability::export($ada, [
            'profile', 'accounts', 'categories', 'budgets', 'transactions',
            'events', 'deadlines', 'contacts', 'warehouse', 'documents',
        ], true);

        $this->assertSame(UserDataPortability::FAMILYPLAN_FORMAT, $payload['format']);
        $this->assertSame('bizplan', $payload['source']);
        $this->assertArrayHasKey('sections', $payload);
        $this->assertArrayNotHasKey('warehouse', $payload['sections']);
        $this->assertArrayNotHasKey('documents', $payload['sections']);
        $this->assertArrayNotHasKey('email', $payload['sections']['profile']);
        $this->assertSame('Ada', $payload['sections']['profile']['name']);
        $this->assertSame('Corrente', $payload['sections']['accounts'][0]['name']);
        $types = array_column($payload['sections']['transactions'], 'type');
        $this->assertContains('piggy_in', $types);
        $this->assertContains('piggy_out', $types);
        $this->assertSame('grp-bolletta', $payload['sections']['deadlines'][0]['installment_group']);
        $this->assertArrayNotHasKey('installment_group_id', $payload['sections']['deadlines'][0]);
        $this->assertSame(1, $payload['sections']['deadlines'][0]['payer_is_self']);
        $this->assertSame(1, $payload['sections']['events'][0]['interested_is_self']);
        $this->assertSame('Cliente fedele', $payload['sections']['contacts'][0]['thread_notes'][0]['body']);
        $this->assertArrayNotHasKey('note_entries', $payload['sections']['contacts'][0]);

        $this->expectException(\RuntimeException::class);
        UserDataPortability::export($ada, ['warehouse', 'documents'], true);
    }

    /** @return array{0:int,1:int} */
    private function family(): array
    {
        $ada = $this->user('Ada', 'ada-family@example.test');
        $bea = $this->user('Bea', 'bea-family@example.test');
        Household::ensure($ada);
        $invite = Household::invite($ada, 'bea-family@example.test');
        Household::acceptToken($bea, $invite['token']);

        return [$ada, $bea];
    }

    private function user(string $name, string $email, string $password = 'hash-carlo', string $secret = ''): int
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'twofa_secret' => $secret,
            'twofa_enabled' => $secret !== '' ? 1 : 0,
            'status' => 1,
            'newsletter_opt_in' => 1,
            'share_balance' => 1,
            'show_balance' => 0,
            'piggy_enabled' => 1,
        ]);
    }
}
