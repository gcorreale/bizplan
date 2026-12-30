<?php

declare(strict_types=1);

namespace Tests;

use App\Controllers\App\MenuPrefController;
use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpFlowException;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Models\Household;
use App\Models\HouseholdAccess;
use App\Models\HouseholdPerson;
use App\Models\HouseholdRole;
use App\Models\User;
use App\Services\AppMenu;

final class MenuPrefTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (session_status() !== PHP_SESSION_ACTIVE) {
            Session::start();
        }
        $_SESSION = [];
        $_SERVER['REQUEST_URI'] = '/app';
    }

    public function testMigrationCreatesPrefsTable(): void
    {
        $this->assertTrue(Database::tableExists('user_menu_prefs'));
        Database::migrate();
        $this->assertTrue(Database::tableExists('user_menu_prefs'));
    }

    public function testSavePersistsOrderAndHiddenForUserAndCompany(): void
    {
        $ada = $this->user('Ada', 'ada-menu@example.test');
        $user = User::find($ada);
        $this->assertNotNull($user);
        AppMenu::save($user, ['contacts', 'dashboard', 'board'], ['files', 'trash'], []);

        $visible = array_map(static fn (array $item): string => (string) $item['key'], AppMenu::visibleItems($user));
        $this->assertSame('contacts', $visible[0]);
        $this->assertSame('dashboard', $visible[1]);
        $this->assertSame('board', $visible[2]);
        $this->assertNotContains('files', $visible);
        $this->assertNotContains('trash', $visible);
        $this->assertContains('profile', $visible);
        $this->assertContains('security', $visible);

        $row = Database::fetch('SELECT prefs_json FROM user_menu_prefs WHERE user_id = ?', [$ada]);
        $this->assertNotNull($row);
        $prefs = json_decode((string) $row['prefs_json'], true);
        $this->assertIsArray($prefs);
        $this->assertSame('contacts', $prefs['order'][0]);
        $this->assertContains('files', $prefs['hidden']);
    }

    public function testResetRestoresDefaultOrder(): void
    {
        $ada = $this->user('Ada', 'ada-menu-reset@example.test');
        $user = User::find($ada);
        $this->assertNotNull($user);
        AppMenu::save($user, ['trash', 'dashboard'], ['board'], []);
        AppMenu::reset($user);

        $visible = array_map(static fn (array $item): string => (string) $item['key'], AppMenu::visibleItems($user));
        $this->assertSame('dashboard', $visible[0]);
        $this->assertSame('board', $visible[1]);
        $this->assertContains('board', $visible);
        $this->assertNull(Database::fetch('SELECT id FROM user_menu_prefs WHERE user_id = ?', [$ada]));
    }

    public function testInvalidAndForbiddenKeysAreIgnored(): void
    {
        [$owner, $guest] = $this->companyWithWarehouseDenied();
        $user = User::find($guest);
        $this->assertNotNull($user);
        $this->assertFalse(HouseholdAccess::can($guest, 'warehouse', 'view'));

        AppMenu::save($user, [
            'not_a_key',
            '/app/fatture',
            'warehouse',
            'dashboard',
            'contacts',
            'DROP TABLE',
        ], ['dashboard', 'warehouse', 'nope', 'files'], []);

        $editor = AppMenu::editorState($user);
        $keys = array_map(static fn (array $item): string => (string) $item['key'], $editor['items']);
        $this->assertNotContains('warehouse', $keys);
        $this->assertNotContains('not_a_key', $keys);
        $this->assertSame('dashboard', $keys[0]);
        $this->assertContains('contacts', $keys);

        $row = Database::fetch('SELECT prefs_json FROM user_menu_prefs WHERE user_id = ?', [$guest]);
        $prefs = json_decode((string) ($row['prefs_json'] ?? ''), true);
        $this->assertIsArray($prefs);
        $this->assertNotContains('warehouse', $prefs['order']);
        $this->assertNotContains('not_a_key', $prefs['order']);
        $this->assertNotContains('/app/fatture', $prefs['order']);
        $this->assertNotContains('dashboard', $prefs['hidden']);
        $this->assertContains('files', $prefs['hidden']);
        $this->assertTrue(HouseholdAccess::can($owner, 'warehouse', 'view'));
    }

    public function testUnknownSavedKeysAreIgnoredAndNewItemsAppend(): void
    {
        $ada = $this->user('Ada', 'ada-menu-new@example.test');
        $hid = Household::ensure($ada);
        Database::insert(
            'INSERT INTO user_menu_prefs (user_id, household_id, prefs_json, updated_at) VALUES (?, ?, ?, ?)',
            [$ada, $hid, json_encode([
                'order' => ['legacy_gone', 'contacts', 'dashboard'],
                'hidden' => ['legacy_gone', 'board'],
                'groups' => [],
            ], JSON_UNESCAPED_UNICODE), date('Y-m-d H:i:s')]
        );
        $user = User::find($ada);
        $this->assertNotNull($user);
        $visible = array_map(static fn (array $item): string => (string) $item['key'], AppMenu::visibleItems($user));
        $this->assertSame(['contacts', 'dashboard'], array_slice($visible, 0, 2));
        $this->assertNotContains('legacy_gone', $visible);
        $this->assertNotContains('board', $visible);
        $this->assertContains('files', $visible);
        $this->assertSame('trash', $visible[array_key_last($visible)]);
        $this->assertContains('dashboard', $visible);
        $this->assertContains('profile', $visible);
        $this->assertContains('security', $visible);
    }

    public function testPreferencesAreIsolatedBetweenUsersAndCompanies(): void
    {
        $ada = $this->user('Ada', 'ada-menu-iso@example.test');
        $bea = $this->user('Bea', 'bea-menu-iso@example.test');
        $carlo = $this->user('Carlo', 'carlo-menu-iso@example.test');
        Household::ensure($ada);
        Household::ensure($carlo);
        $invite = Household::invite($ada, 'bea-menu-iso@example.test');
        Household::acceptToken($bea, $invite['token']);

        $adaUser = User::find($ada);
        $beaUser = User::find($bea);
        $carloUser = User::find($carlo);
        $this->assertNotNull($adaUser);
        $this->assertNotNull($beaUser);
        $this->assertNotNull($carloUser);

        AppMenu::save($adaUser, ['trash', 'dashboard'], ['files'], []);
        AppMenu::save($beaUser, ['contacts', 'dashboard'], ['board'], []);

        $adaVisible = array_map(static fn (array $item): string => (string) $item['key'], AppMenu::visibleItems($adaUser));
        $beaVisible = array_map(static fn (array $item): string => (string) $item['key'], AppMenu::visibleItems($beaUser));
        $carloVisible = array_map(static fn (array $item): string => (string) $item['key'], AppMenu::visibleItems($carloUser));

        $this->assertSame('trash', $adaVisible[0]);
        $this->assertNotContains('files', $adaVisible);
        $this->assertSame('contacts', $beaVisible[0]);
        $this->assertNotContains('board', $beaVisible);
        $this->assertContains('files', $beaVisible);
        $this->assertSame('dashboard', $carloVisible[0]);
        $this->assertContains('board', $carloVisible);
        $this->assertSame(1, (int) (Database::fetch('SELECT COUNT(*) AS c FROM user_menu_prefs WHERE user_id = ?', [$ada])['c'] ?? 0));
        $this->assertSame(1, (int) (Database::fetch('SELECT COUNT(*) AS c FROM user_menu_prefs WHERE user_id = ?', [$bea])['c'] ?? 0));
        $this->assertSame(0, (int) (Database::fetch('SELECT COUNT(*) AS c FROM user_menu_prefs WHERE user_id = ?', [$carlo])['c'] ?? 0));
    }

    public function testHidingDoesNotChangePermissions(): void
    {
        $ada = $this->user('Ada', 'ada-menu-hide@example.test');
        $user = User::find($ada);
        $this->assertNotNull($user);
        AppMenu::save($user, ['dashboard'], ['invoices', 'files'], []);
        $this->assertTrue(HouseholdAccess::can($ada, 'invoices', 'view'));
        $this->assertTrue(HouseholdAccess::can($ada, 'files', 'view'));
        $visible = array_map(static fn (array $item): string => (string) $item['key'], AppMenu::visibleItems($user));
        $this->assertNotContains('invoices', $visible);
    }

    public function testControllerSaveAndResetAndLayoutHasNoDefaultFlash(): void
    {
        $ada = $this->user('Ada', 'ada-menu-ctrl@example.test');
        $this->login($ada);
        $_SERVER['REQUEST_URI'] = '/app/profilo';

        $flow = $this->invoke('save', new Request('POST', '/app/menu', [], [
            'order' => ['contacts', 'dashboard', 'board'],
            'visible' => [
                'dashboard' => '1',
                'contacts' => '1',
                'board' => '1',
                'profile' => '1',
                'security' => '1',
            ],
            'menu_return' => '/app/profilo',
        ], []));
        $this->assertSame('redirect', $flow->kind);
        $this->assertSame('/app/profilo', $flow->target);

        $user = User::find($ada);
        $visible = array_map(static fn (array $item): string => (string) $item['key'], AppMenu::visibleItems($user));
        $this->assertSame('contacts', $visible[0]);
        $this->assertNotContains('files', $visible);

        $html = View::make('app.about', ['title' => 'About', 'about' => 'x'], 'app');
        $this->assertStringContainsString('Personalizza menu', $html);
        $navStart = strpos($html, '<nav class="side-nav">');
        $navEnd = strpos($html, '</nav>', $navStart === false ? 0 : $navStart);
        $this->assertNotFalse($navStart);
        $this->assertNotFalse($navEnd);
        $nav = substr($html, (int) $navStart, (int) $navEnd - (int) $navStart);
        $this->assertStringContainsString('data-menu-key="contacts"', $nav);
        $this->assertStringNotContainsString('data-menu-key="files"', $nav);
        $contactsPos = strpos($nav, 'data-menu-key="contacts"');
        $dashPos = strpos($nav, 'data-menu-key="dashboard"');
        $this->assertNotFalse($contactsPos);
        $this->assertNotFalse($dashPos);
        $this->assertLessThan($dashPos, $contactsPos);
        $this->assertStringContainsString('id="menu-customize-dialog"', $html);
        $this->assertStringContainsString('data-menu-key="files"', $html);
        $this->assertStringNotContainsString('onclick=', $html);

        $reset = $this->invoke('reset', new Request('POST', '/app/menu/ripristina', [], [
            'menu_return' => '/app/profilo',
        ], []));
        $this->assertSame('redirect', $reset->kind);
        $after = array_map(static fn (array $item): string => (string) $item['key'], AppMenu::visibleItems(User::find($ada)));
        $this->assertSame('dashboard', $after[0]);
        $this->assertContains('files', $after);
    }

    public function testPlanModuleOffRemovesItemFromAllowedKeys(): void
    {
        $ada = $this->user('Ada', 'ada-menu-mod@example.test');
        User::updateById($ada, ['modules_json' => json_encode(['invoices' => false])]);
        $user = User::find($ada);
        $keys = array_map(static fn (array $item): string => (string) $item['key'], AppMenu::allowedItems($user));
        $this->assertNotContains('invoices', $keys);
        $this->assertNotContains('supplier_invoices', $keys);
        AppMenu::save($user, ['invoices', 'supplier_invoices', 'dashboard'], ['invoices', 'supplier_invoices'], []);
        $row = Database::fetch('SELECT prefs_json FROM user_menu_prefs WHERE user_id = ?', [$ada]);
        $prefs = json_decode((string) ($row['prefs_json'] ?? ''), true);
        $this->assertNotContains('invoices', $prefs['order'] ?? []);
        $this->assertNotContains('invoices', $prefs['hidden'] ?? []);
        $this->assertNotContains('supplier_invoices', $prefs['order'] ?? []);
        $this->assertNotContains('supplier_invoices', $prefs['hidden'] ?? []);
    }

    /** @return array{0:int,1:int} */
    private function companyWithWarehouseDenied(): array
    {
        $owner = $this->user('Ada', 'ada-menu-role@example.test');
        $guest = $this->user('Bea', 'bea-menu-role@example.test');
        Household::ensure($owner);
        Household::ensure($guest);
        $invite = Household::invite($owner, 'bea-menu-role@example.test');
        Household::acceptToken($guest, $invite['token']);
        HouseholdPerson::syncFromMembers($owner);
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
        $perms['warehouse'] = ['view' => false, 'edit' => false];
        HouseholdRole::updateRole((int) $collab['id'], $hid, [
            'name' => (string) $collab['name'],
            'code' => (string) $collab['code'],
            'description' => '',
            'is_active' => 1,
            'sort_order' => (int) $collab['sort_order'],
            'permissions' => $perms,
        ]);

        return [$owner, $guest];
    }

    private function invoke(string $method, Request $request): HttpFlowException
    {
        try {
            (new MenuPrefController())->{$method}($request);
            $this->fail($method . ' doveva terminare con html/redirect/abort');
        } catch (HttpFlowException $e) {
            return $e;
        }
    }

    private function login(int $userId): void
    {
        $user = User::find($userId);
        $this->assertNotNull($user);
        Auth::loginUser($user);
    }

    private function user(string $name, string $email): int
    {
        $id = User::create([
            'name' => $name,
            'email' => $email,
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        Household::ensure($id);

        return $id;
    }
}
