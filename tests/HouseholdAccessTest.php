<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Household;
use App\Models\HouseholdAccess;
use App\Models\HouseholdPerson;
use App\Models\HouseholdRole;
use App\Models\User;

final class HouseholdAccessTest extends DatabaseTestCase
{
    public function testOwnerAlwaysAllowed(): void
    {
        $owner = $this->user('Ada', 'ada-access@example.test');
        Household::ensure($owner);
        $this->assertTrue(HouseholdAccess::can($owner, 'warehouse', 'view'));
        $this->assertTrue(HouseholdAccess::can($owner, 'warehouse', 'edit'));
    }

    public function testRolePermissionsRestrictSharedVisibility(): void
    {
        $owner = $this->user('Ada', 'ada-role@example.test');
        $guest = $this->user('Bea', 'bea-role@example.test');
        Household::ensure($owner);
        Household::ensure($guest);
        $invite = Household::invite($owner, 'bea-role@example.test');
        Household::acceptToken($guest, $invite['token']);
        HouseholdPerson::syncFromMembers($owner);

        $hid = Household::ensure($owner);
        HouseholdRole::ensureDefaults($hid);
        $roles = HouseholdRole::listed($hid);
        $collab = null;
        foreach ($roles as $role) {
            if (($role['code'] ?? '') === 'collaboratore') {
                $collab = $role;
                break;
            }
        }
        $this->assertNotNull($collab);
        $perms = HouseholdAccess::defaultPermissions(true);
        $perms['warehouse'] = ['view' => false, 'edit' => false];
        $perms['contacts'] = ['view' => true, 'edit' => false];
        HouseholdRole::updateRole((int) $collab['id'], $hid, [
            'name' => (string) $collab['name'],
            'code' => (string) $collab['code'],
            'description' => '',
            'is_active' => 1,
            'sort_order' => (int) $collab['sort_order'],
            'permissions' => $perms,
        ]);

        $this->assertFalse(HouseholdAccess::can($guest, 'warehouse', 'view'));
        $this->assertFalse(HouseholdAccess::can($guest, 'warehouse', 'edit'));
        $this->assertTrue(HouseholdAccess::can($guest, 'contacts', 'view'));
        $this->assertFalse(HouseholdAccess::can($guest, 'contacts', 'edit'));
        $this->assertSame(0, HouseholdAccess::sharedFlag($guest, 'contacts', true));
        $this->assertSame([$guest], HouseholdAccess::visibleMemberIds($guest, 'warehouse'));
        $this->assertEqualsCanonicalizing([$owner, $guest], HouseholdAccess::visibleMemberIds($guest, 'contacts'));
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
