<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Models\Account;
use App\Models\Category;
use App\Models\Household;
use App\Models\HouseholdPerson;
use App\Models\User;
use App\Services\Onboarding;

final class AdminUserDeleteTest extends DatabaseTestCase
{
    public function testDeleteAccountRemovesUserAndOperationalData(): void
    {
        $owner = User::create([
            'name' => 'Owner',
            'email' => 'owner-del@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        $hid = Household::ensure($owner);

        $target = User::create([
            'name' => 'Carmela',
            'email' => 'carmela-del@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        Onboarding::seedUser($target);
        Household::attachMember($target, $hid);
        HouseholdPerson::syncFromMembers($owner);

        Account::create([
            'user_id' => $target,
            'name' => 'Conto',
            'type' => 'checking',
            'opening_balance' => 10,
            'balance_adjustment' => 0,
            'currency' => 'EUR',
            'color' => '#000000',
            'is_archived' => 0,
        ]);
        Category::create([
            'user_id' => $target,
            'name' => 'Extra',
            'type' => 'expense',
            'color' => '#111111',
        ]);

        $this->assertContains($target, Household::memberIds($owner));
        $this->assertNotNull(User::find($target));

        User::deleteAccount($target);

        $this->assertNull(User::find($target));
        $this->assertSame([$owner], Household::memberIds($owner));
        $this->assertSame([], Database::fetchAll('SELECT id FROM accounts WHERE user_id = ?', [$target]));
        $this->assertSame([], Database::fetchAll('SELECT id FROM categories WHERE user_id = ?', [$target]));
        $people = Database::fetchAll(
            'SELECT user_id FROM household_people WHERE household_id = ? AND first_name = ?',
            [$hid, 'Carmela']
        );
        foreach ($people as $person) {
            $this->assertTrue($person['user_id'] === null || (int) $person['user_id'] === 0);
        }
    }

    public function testAdminUsersViewHasDeleteAction(): void
    {
        $users = [[
            'id' => 9,
            'name' => 'Demo',
            'email' => 'demo@example.test',
            'twofa_enabled' => 0,
            'status' => 1,
            'last_login_at' => null,
            'login_locked' => false,
        ]];
        ob_start();
        require dirname(__DIR__) . '/views/admin/users.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('/admin/utenti/9/elimina', $html);
        $this->assertStringContainsString('Elimina', $html);
        $this->assertStringContainsString('/admin/utenti/9/sblocca', $html);
        $this->assertStringContainsString('Sblocca', $html);
        $this->assertStringContainsString('/admin/utenti/massive', $html);
        $this->assertStringContainsString('name="q"', $html);
        $this->assertStringContainsString('Per pagina', $html);
        $this->assertStringContainsString('data-select-all', $html);
    }

    public function testFilteredUsersByStatusAndQuery(): void
    {
        $active = User::create([
            'name' => 'Attivo Rossi',
            'email' => 'attivo-filter@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        $inactive = User::create([
            'name' => 'Disattivo Bianchi',
            'email' => 'disattivo-filter@example.test',
            'password' => 'not-a-login-hash',
            'status' => 0,
        ]);
        $found = User::filtered(['q' => 'Rossi', 'stato' => 'attivi']);
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $found);
        $this->assertContains($active, $ids);
        $this->assertNotContains($inactive, $ids);
    }

    public function testAdminUsersViewShowsLockedHint(): void
    {
        $users = [[
            'id' => 4,
            'name' => 'Bloccato',
            'email' => 'locked@example.test',
            'twofa_enabled' => 0,
            'status' => 1,
            'last_login_at' => '2026-01-01 10:00:00',
            'login_locked' => true,
        ]];
        ob_start();
        require dirname(__DIR__) . '/views/admin/users.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Login bloccato', $html);
        $this->assertStringContainsString('/admin/utenti/4/sblocca', $html);
    }
}
