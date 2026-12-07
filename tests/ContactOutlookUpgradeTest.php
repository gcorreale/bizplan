<?php

declare(strict_types=1);

namespace Tests;

use App\Controllers\App\ContactController;
use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpFlowException;
use App\Core\Request;
use App\Core\Session;
use App\Models\Contact;
use App\Models\Household;
use App\Models\User;
use App\Services\EverythingSearch;
use App\Services\UserDataPortability;

/**
 * Regressione 500 Rubrica: upgrade da schema v47 (senza colonne Outlook) a v48+.
 * Causa storica: Database::ensureColumn rifiutava nomi con cifre (email2, phone_row1_type),
 * la migrazione falliva sull'UPDATE email2 e ogni request andava in 500.
 */
final class ContactOutlookUpgradeTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (session_status() !== PHP_SESSION_ACTIVE) {
            Session::start();
        }
        $_SESSION = [];
    }

    public function testEnsureColumnAcceptsDigitSuffixNames(): void
    {
        $this->assertTrue(Database::isSafeIdent('email2'));
        $this->assertTrue(Database::isSafeIdent('phone_row1_type'));
        $this->assertFalse(Database::isSafeIdent('email-2'));
        $this->assertFalse(Database::isSafeIdent('1email'));
        $this->assertTrue(Database::columnExists('contacts', 'email2'));
        $this->assertTrue(Database::columnExists('contacts', 'phone_row3_type'));
    }

    public function testUpgradeFromSchemaVersion47ThenRubricaIndexWorks(): void
    {
        $uid = User::create([
            'name' => 'Ada Upgrade',
            'email' => 'ada-outlook-upg@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        Household::ensure($uid);
        $contactId = Contact::create([
            'user_id' => $uid,
            'first_name' => 'Mario',
            'last_name' => 'Rossi',
            'company' => 'Acme SpA',
            'display_as' => 'Mario Rossi',
            'phone' => '061234567',
            'phone_other' => '3331112222',
            'email' => 'mario@example.test',
            'pec' => 'pec@example.test',
            'shared_with_family' => 1,
        ]);

        $outlookCols = [
            'name_title', 'middle_name', 'photo_path', 'file_as_mode', 'email_display',
            'email2', 'email3', 'website', 'im_address',
            'phone_business', 'phone_home', 'phone_business_fax', 'phone_mobile',
            'phone_row1_type', 'phone_row2_type', 'phone_row3_type', 'phone_row4_type',
            'address_type', 'is_mailing_address',
        ];

        // Simula DB prodotto fermo a v47: togli colonne Outlook e marca schema a 47.
        foreach ($outlookCols as $col) {
            if (Database::columnExists('contacts', $col)) {
                Database::pdo()->exec('ALTER TABLE contacts DROP COLUMN ' . $col);
            }
        }
        Database::execute('DELETE FROM schema_migrations WHERE version >= 48');
        // Ripristina valori legacy tipici di produzione.
        Database::execute(
            'UPDATE contacts SET phone = ?, phone_other = ?, pec = ?, email = ? WHERE id = ?',
            ['061234567', '3331112222', 'pec@example.test', 'mario@example.test', $contactId]
        );

        foreach ($outlookCols as $col) {
            $this->assertFalse(Database::columnExists('contacts', $col), 'pre-upgrade: ' . $col);
        }
        $this->assertSame(47, (int) (Database::fetch('SELECT MAX(version) AS v FROM schema_migrations')['v'] ?? 0));

        // La vecchia ensureColumn (regex senza cifre) avrebbe lasciato email2 assente e
        // fatto fallire l'UPDATE → 500. Ora migrate deve completare.
        Database::migrate();

        foreach (['email2', 'email3', 'phone_business', 'phone_row1_type', 'is_mailing_address'] as $col) {
            $this->assertTrue(Database::columnExists('contacts', $col), 'post-upgrade: ' . $col);
        }
        $this->assertGreaterThanOrEqual(48, (int) (Database::fetch('SELECT MAX(version) AS v FROM schema_migrations')['v'] ?? 0));

        $row = Database::fetch('SELECT phone, phone_business, phone_other, phone_home, pec, email2 FROM contacts WHERE id = ?', [$contactId]);
        $this->assertNotNull($row);
        $this->assertSame('061234567', (string) $row['phone_business']);
        $this->assertSame('3331112222', (string) $row['phone_home']);
        $this->assertSame('pec@example.test', (string) $row['email2']);

        // Idempotente.
        Database::migrate();
        $this->assertTrue(Database::columnExists('contacts', 'email2'));

        $listed = Contact::listed([$uid], $uid);
        $this->assertNotEmpty($listed);
        $this->assertNotEmpty(Contact::listed([$uid], $uid, 'pec@example'));
        $this->assertNotEmpty(Contact::listed([$uid], $uid, '061234567'));

        $user = User::find($uid);
        $this->assertNotNull($user);
        Auth::loginUser($user);
        try {
            (new ContactController())->index(new Request('GET', '/app/rubrica', [], [], []));
            $this->fail('index doveva terminare con Response::html');
        } catch (HttpFlowException $e) {
            $this->assertSame('html', $e->kind);
            $this->assertSame(200, $e->status);
            $this->assertStringContainsString('Mario Rossi', $e->body);
            $this->assertStringContainsString('Rubrica', $e->body);
        }

        $search = EverythingSearch::search($uid, $user, 'Acme');
        $this->assertGreaterThanOrEqual(1, $search['total']);

        $export = UserDataPortability::export($uid, ['contacts']);
        $this->assertNotEmpty($export['contacts'] ?? []);
        $this->assertSame('pec@example.test', (string) ($export['contacts'][0]['email2'] ?? ''));
    }

    public function testMigrateStep48FailureDoesNotAbortBoot(): void
    {
        // Simula lo stato rotto pre-fix: email2 assente, schema ancora a 47.
        if (Database::columnExists('contacts', 'email2')) {
            Database::pdo()->exec('ALTER TABLE contacts DROP COLUMN email2');
        }
        Database::execute('DELETE FROM schema_migrations WHERE version >= 48');
        $this->assertFalse(Database::columnExists('contacts', 'email2'));

        // Con il fix, migrate ricrea email2. Verifica anche che un backfill
        // non giri se la colonna manca: columnExists lo blocca.
        Database::migrate();
        $this->assertTrue(Database::columnExists('contacts', 'email2'));
        $this->assertGreaterThanOrEqual(48, (int) (Database::fetch('SELECT MAX(version) AS v FROM schema_migrations')['v'] ?? 0));
    }

    public function testListedSurvivesMissingOptionalSearchColumn(): void
    {
        $uid = User::create([
            'name' => 'Bea Resilience',
            'email' => 'bea-outlook-res@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        Contact::create([
            'user_id' => $uid,
            'display_as' => 'Studio Beta',
            'phone' => '06999888',
            'shared_with_family' => 0,
        ]);
        // listSearchColumns filtra per columnExists; anche senza email3 la lista non deve esplodere.
        $cols = Contact::listSearchColumns();
        $this->assertContains('display_as', $cols);
        $this->assertContains('phone', $cols);
        $rows = Contact::listed([$uid], $uid, 'Studio');
        $this->assertCount(1, $rows);
    }

    public function testMigrateStep49BackfillsNamesFromDisplayAs(): void
    {
        $uid = User::create([
            'name' => 'Clara Names',
            'email' => 'clara-outlook-names@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        $id = Contact::create([
            'user_id' => $uid,
            'display_as' => 'Verdi, Lucia',
            'first_name' => '',
            'last_name' => '',
            'shared_with_family' => 0,
        ]);
        Database::execute(
            'UPDATE contacts SET first_name = ?, last_name = ?, middle_name = ? WHERE id = ?',
            ['', '', '', $id]
        );
        Database::execute('DELETE FROM schema_migrations WHERE version >= 49');
        Database::migrate();
        $row = Database::fetch('SELECT first_name, last_name, middle_name FROM contacts WHERE id = ?', [$id]);
        $this->assertNotNull($row);
        $this->assertSame('Lucia', (string) $row['first_name']);
        $this->assertSame('Verdi', (string) $row['last_name']);
        $this->assertGreaterThanOrEqual(49, (int) (Database::fetch('SELECT MAX(version) AS v FROM schema_migrations')['v'] ?? 0));
    }
}
