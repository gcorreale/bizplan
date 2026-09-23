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
