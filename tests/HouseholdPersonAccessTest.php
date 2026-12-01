<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Auth;
use App\Models\Household;
use App\Models\HouseholdPerson;
use App\Models\HouseholdRole;
use App\Models\User;

final class HouseholdPersonAccessTest extends DatabaseTestCase
{
    public function testProvisionAccessCreatesUserAndJoinsHousehold(): void
    {
        $owner = $this->user('Ada', 'ada-acc@example.test');
        $hid = Household::ensure($owner);
        HouseholdRole::ensureDefaults($hid);
        $personId = HouseholdPerson::createPerson($hid, $owner, [
            'first_name' => 'Luca',
            'last_name' => 'Verdi',
            'email' => 'luca.verdi@example.test',
            'phone' => '',
            'address' => '',
            'postal_code' => '',
            'city' => '',
            'province' => '',
            'birth_date' => '',
            'notes' => '',
            'role_id' => 0,
            'add_to_contacts' => false,
            'create_access' => true,
            'username' => 'luca.verdi',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);
        $person = HouseholdPerson::findInHousehold($personId, $hid);
        $this->assertNotNull($person);
        $this->assertGreaterThan(0, (int) ($person['user_id'] ?? 0));
        $user = User::find((int) $person['user_id']);
        $this->assertNotNull($user);
        $this->assertSame('luca.verdi', $user['username'] ?? null);
        $this->assertSame(1, (int) ($user['must_change_password'] ?? 0));
        $this->assertTrue(Auth::verify('Password123!', (string) $user['password']));
        $this->assertContains((int) $user['id'], Household::memberIds($owner));
        $this->assertNotNull(User::findByLogin('luca.verdi'));
    }

    public function testResetPassword(): void
    {
        $owner = $this->user('Ada', 'ada-reset@example.test');
        $hid = Household::ensure($owner);
        HouseholdPerson::syncFromMembers($owner);
        $people = HouseholdPerson::listed($hid);
        $me = $people[0];
        HouseholdPerson::resetPassword((int) $me['id'], $hid, 'NuovaPass123!', 'NuovaPass123!');
        $user = User::find($owner);
        $this->assertTrue(Auth::verify('NuovaPass123!', (string) $user['password']));
        $this->assertSame(1, (int) ($user['must_change_password'] ?? 0));
    }

    public function testOwnerCanRemoveProvisionedAccess(): void
    {
        $owner = $this->user('Ada', 'ada-rm@example.test');
        $hid = Household::ensure($owner);
        HouseholdRole::ensureDefaults($hid);
        $personId = HouseholdPerson::createPerson($hid, $owner, [
            'first_name' => 'Luca',
            'last_name' => 'Rossi',
            'email' => 'luca.rm@example.test',
            'phone' => '',
            'address' => '',
            'postal_code' => '',
            'city' => '',
            'province' => '',
            'birth_date' => '',
            'notes' => '',
            'role_id' => 0,
            'add_to_contacts' => false,
            'create_access' => true,
            'username' => 'luca.rm',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);
        $person = HouseholdPerson::findInHousehold($personId, $hid);
        $this->assertNotNull($person);
        $uid = (int) ($person['user_id'] ?? 0);
        $this->assertGreaterThan(0, $uid);

        Household::detach($owner, $uid);

        $this->assertSame([$owner], Household::memberIds($owner));
        $this->assertSame([$uid], Household::memberIds($uid));
        $after = HouseholdPerson::findInHousehold($personId, $hid);
        $this->assertNotNull($after);
        $this->assertSame(0, (int) ($after['user_id'] ?? 0));
        $listed = HouseholdPerson::listed($hid);
        $row = null;
        foreach ($listed as $item) {
            if ((int) $item['id'] === $personId) {
                $row = $item;
                break;
            }
        }
        $this->assertNotNull($row);
        $this->assertTrue(($row['membership_role'] ?? null) === null || ($row['membership_role'] ?? '') === '');
    }

    private function user(string $name, string $email): int
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => Auth::hash('OwnerPass123!'),
            'status' => 1,
        ]);
    }
}
