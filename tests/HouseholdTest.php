<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Household;
use App\Models\User;
use RuntimeException;

final class HouseholdTest extends DatabaseTestCase
{
    public function testInviteDoesNotShareUntilAccepted(): void
    {
        $owner = $this->user('Ada', 'ada@example.test');
        $guest = $this->user('Bea', 'bea@example.test');
        Household::ensure($owner);
        Household::ensure($guest);

        Household::invite($owner, 'bea@example.test');

        $this->assertNotContains($guest, Household::memberIds($owner));
        $this->assertCount(1, Household::incoming($guest));
        $this->assertSame([$guest], Household::memberIds($guest));
    }

    public function testAcceptMovesOnlyTheInvitedUser(): void
    {
        $owner = $this->user('Ada', 'ada@example.test');
        $guest = $this->user('Bea', 'bea@example.test');
        $other = $this->user('Ciro', 'ciro@example.test');
        Household::ensure($owner);
        $invite = Household::invite($guest, 'ciro@example.test');
        Household::acceptToken($other, $invite['token']);

        $forBea = Household::invite($owner, 'bea@example.test');
        Household::acceptToken($guest, $forBea['token']);

        $this->assertEqualsCanonicalizing([$owner, $guest], Household::memberIds($owner));
        $this->assertSame([$other], Household::memberIds($other));
        $this->assertFalse(Household::isOwner($guest));
        $this->assertTrue(Household::isOwner($other));
    }

    public function testMemberCannotInviteOrRemoveOthers(): void
    {
        $owner = $this->user('Ada', 'ada@example.test');
        $guest = $this->user('Bea', 'bea@example.test');
        $other = $this->user('Ciro', 'ciro@example.test');
        Household::ensure($owner);
        Household::ensure($other);
        $invite = Household::invite($owner, 'bea@example.test');
        Household::acceptToken($guest, $invite['token']);

        $this->expectException(RuntimeException::class);
        Household::invite($guest, 'ciro@example.test');
    }

    public function testMemberCannotDetachAnotherMember(): void
    {
        $owner = $this->user('Ada', 'ada@example.test');
        $guest = $this->user('Bea', 'bea@example.test');
        Household::ensure($owner);
        $invite = Household::invite($owner, 'bea@example.test');
        Household::acceptToken($guest, $invite['token']);

        $this->expectException(RuntimeException::class);
        Household::detach($guest, $owner);
    }

    public function testMemberCanLeave(): void
    {
        $owner = $this->user('Ada', 'ada@example.test');
        $guest = $this->user('Bea', 'bea@example.test');
        Household::ensure($owner);
        $invite = Household::invite($owner, 'bea@example.test');
        Household::acceptToken($guest, $invite['token']);

        Household::detach($guest, $guest);

        $this->assertSame([$owner], Household::memberIds($owner));
        $this->assertSame([$guest], Household::memberIds($guest));
        $this->assertTrue(Household::isOwner($guest));
    }

    public function testDetachClearsPersonAccessLink(): void
    {
        $owner = $this->user('Ada', 'ada-clear@example.test');
        $guest = $this->user('Bea', 'bea-clear@example.test');
        $hid = Household::ensure($owner);
        Household::ensure($guest);
        $invite = Household::invite($owner, 'bea-clear@example.test');
        Household::acceptToken($guest, $invite['token']);

        \App\Models\HouseholdPerson::syncFromMembers($owner);
        $person = \App\Core\Database::fetch(
            'SELECT id, user_id FROM household_people WHERE household_id = ? AND user_id = ? LIMIT 1',
            [$hid, $guest]
        );
        $this->assertNotNull($person);

        Household::detach($owner, $guest);

        $this->assertSame([$owner], Household::memberIds($owner));
        $after = \App\Core\Database::fetch(
            'SELECT user_id FROM household_people WHERE id = ? LIMIT 1',
            [(int) $person['id']]
        );
        $this->assertNotNull($after);
        $this->assertTrue($after['user_id'] === null || (int) $after['user_id'] === 0);
    }

    public function testDetachClearsStalePersonAccessWithoutMembership(): void
    {
        $owner = $this->user('Ada', 'ada-stale@example.test');
        $ghost = $this->user('Ghost', 'ghost-stale@example.test');
        $hid = Household::ensure($owner);
        Household::ensure($ghost);

        $personId = \App\Models\HouseholdPerson::createPerson($hid, $owner, [
            'first_name' => 'Ghost',
            'last_name' => 'User',
            'email' => 'ghost-stale@example.test',
            'phone' => '',
            'address' => '',
            'postal_code' => '',
            'city' => '',
            'province' => '',
            'birth_date' => '',
            'notes' => '',
            'role_id' => 0,
            'add_to_contacts' => false,
        ]);
        \App\Core\Database::execute(
            'UPDATE household_people SET user_id = ? WHERE id = ?',
            [$ghost, $personId]
        );

        $this->assertSame([$owner], Household::memberIds($owner));
        Household::detach($owner, $ghost);
        $after = \App\Core\Database::fetch(
            'SELECT user_id FROM household_people WHERE id = ? LIMIT 1',
            [$personId]
        );
        $this->assertNotNull($after);
        $this->assertTrue($after['user_id'] === null || (int) $after['user_id'] === 0);
        $this->assertSame([$owner], Household::memberIds($owner));
        $this->assertSame([$ghost], Household::memberIds($ghost));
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
