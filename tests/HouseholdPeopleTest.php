<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Contact;
use App\Models\Household;
use App\Models\HouseholdPerson;
use App\Models\HouseholdRole;
use App\Models\User;

final class HouseholdPeopleTest extends DatabaseTestCase
{
    public function testRolesSeedAndCrud(): void
    {
        $owner = $this->user('Ada', 'ada@example.test');
        $hid = Household::ensure($owner);
        HouseholdRole::ensureDefaults($hid);
        $roles = HouseholdRole::listed($hid);
        $this->assertGreaterThanOrEqual(7, count($roles));

        $id = HouseholdRole::createRole($hid, [
            'name' => 'Capocantiere',
            'description' => 'Coordina il cantiere',
            'is_active' => 1,
            'sort_order' => 10,
        ]);
        $row = HouseholdRole::findInHousehold($id, $hid);
        $this->assertNotNull($row);
        $this->assertSame('Capocantiere', $row['name']);
        $this->assertSame('capocantiere', $row['code']);

        HouseholdRole::updateRole($id, $hid, [
            'name' => 'Capo cantiere',
            'code' => 'capo_cantiere',
            'description' => 'Aggiornato',
            'is_active' => 1,
            'sort_order' => 10,
        ]);
        $row = HouseholdRole::findInHousehold($id, $hid);
        $this->assertSame('Capo cantiere', $row['name'] ?? null);
        $this->assertSame('capo_cantiere', $row['code'] ?? null);

        HouseholdRole::deleteRole($id, $hid);
        $this->assertNull(HouseholdRole::findInHousehold($id, $hid));
    }

    public function testPersonCreateWithContactAndToggle(): void
    {
        $owner = $this->user('Ada', 'ada@example.test');
        $hid = Household::ensure($owner);
        HouseholdRole::ensureDefaults($hid);
        $roles = HouseholdRole::activeForSelect($hid);
        $roleId = (int) ($roles[0]['id'] ?? 0);

        $id = HouseholdPerson::createPerson($hid, $owner, [
            'first_name' => 'Luca',
            'last_name' => 'Bianchi',
            'birth_date' => '1990-05-01',
            'address' => 'Via Roma 1',
            'postal_code' => '00100',
            'city' => 'Roma',
            'province' => 'RM',
            'email' => 'luca@example.test',
            'phone' => '3331234567',
            'role_id' => $roleId,
            'add_to_contacts' => true,
            'notes' => '',
        ]);
        $person = HouseholdPerson::findInHousehold($id, $hid);
        $this->assertNotNull($person);
        $this->assertSame('Luca', $person['first_name'] ?? null);
        $this->assertGreaterThan(0, (int) ($person['contact_id'] ?? 0));
        $contact = Contact::find((int) $person['contact_id']);
        $this->assertNotNull($contact);
        $this->assertStringContainsString('Roma', (string) ($contact['address'] ?? ''));

        HouseholdPerson::setActive($id, $hid, false);
        $person = HouseholdPerson::findInHousehold($id, $hid);
        $this->assertSame(0, (int) ($person['is_active'] ?? 1));

        $filtered = HouseholdPerson::listed($hid, 'luca', 'disattivi', $roleId);
        $this->assertCount(1, $filtered);
    }

    public function testSyncFromMembersCreatesPeople(): void
    {
        $owner = $this->user('Ada Owner', 'ada2@example.test');
        Household::ensure($owner);
        HouseholdPerson::syncFromMembers($owner);
        $hid = Household::ensure($owner);
        $people = HouseholdPerson::listed($hid);
        $this->assertNotEmpty($people);
        $this->assertSame($owner, (int) ($people[0]['user_id'] ?? 0));
    }

    public function testDeleteInactiveImportedPerson(): void
    {
        $owner = $this->user('Ada Owner', 'ada-del@example.test');
        $hid = Household::ensure($owner);
        HouseholdRole::ensureDefaults($hid);
        $id = HouseholdPerson::createPerson($hid, $owner, [
            'first_name' => 'Carmela',
            'last_name' => 'Gidari',
            'email' => 'carmela.del@example.test',
            'phone' => '',
            'address' => '',
            'postal_code' => '',
            'city' => 'Botricello',
            'province' => '',
            'birth_date' => '',
            'notes' => 'importato',
            'role_id' => 0,
            'add_to_contacts' => false,
        ]);
        HouseholdPerson::setActive($id, $hid, false);
        $this->assertNotNull(HouseholdPerson::findInHousehold($id, $hid));

        HouseholdPerson::deletePerson($id, $hid, $owner);

        $this->assertNull(HouseholdPerson::findInHousehold($id, $hid));
        $this->assertSame([$owner], Household::memberIds($owner));
    }

    public function testDeletePersonWithAccessDetachesUser(): void
    {
        $owner = $this->user('Ada Owner', 'ada-del2@example.test');
        $hid = Household::ensure($owner);
        HouseholdRole::ensureDefaults($hid);
        $id = HouseholdPerson::createPerson($hid, $owner, [
            'first_name' => 'Luca',
            'last_name' => 'Neri',
            'email' => 'luca.del2@example.test',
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
            'username' => 'luca.del2',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);
        $person = HouseholdPerson::findInHousehold($id, $hid);
        $this->assertNotNull($person);
        $uid = (int) ($person['user_id'] ?? 0);
        $this->assertGreaterThan(0, $uid);
        $this->assertContains($uid, Household::memberIds($owner));

        HouseholdPerson::deletePerson($id, $hid, $owner);

        $this->assertNull(HouseholdPerson::findInHousehold($id, $hid));
        $this->assertSame([$owner], Household::memberIds($owner));
        $this->assertSame([$uid], Household::memberIds($uid));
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
