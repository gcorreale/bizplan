<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Models\Contact;
use App\Models\Household;
use App\Models\User;

final class ContactTest extends DatabaseTestCase
{
    public function testMigrationCreatesContactsTable(): void
    {
        $names = array_column(Database::fetchAll('PRAGMA table_info(contacts)'), 'name');

        $this->assertContains('display_as', $names);
        $this->assertContains('shared_with_family', $names);
        $this->assertContains('latitude', $names);
        $this->assertContains('phone_other', $names);
        $this->assertContains('pec', $names);
        $this->assertContains('linked_user_id', $names);
    }

    public function testFamilySeesOnlySharedContacts(): void
    {
        [$ada, $bea] = $this->family();
        Contact::create([
            'user_id' => $ada,
            'first_name' => 'Mario',
            'last_name' => 'Rossi',
            'display_as' => 'Mario Rossi',
            'phone' => '3331112222',
            'shared_with_family' => 0,
        ]);
        Contact::create([
            'user_id' => $ada,
            'first_name' => 'Lucia',
            'last_name' => 'Verdi',
            'display_as' => 'Lucia Verdi',
            'phone' => '3334445555',
            'shared_with_family' => 1,
        ]);
        Contact::create([
            'user_id' => $bea,
            'company' => 'Bea Studio',
            'display_as' => 'Bea Studio',
            'shared_with_family' => 0,
        ]);

        $ids = Household::memberIds($ada);
        // Include le schede collega auto-generate (Ada, Bea) oltre ai contatti manuali.
        // Il referente vede anche i contatti privati dei sottoutenti.
        $this->assertEqualsCanonicalizing(
            ['Ada', 'Bea', 'Bea Studio', 'Lucia Verdi', 'Mario Rossi'],
            array_column(Contact::listed($ids, $ada), 'display_as')
        );
        $this->assertEqualsCanonicalizing(
            ['Ada', 'Bea', 'Bea Studio', 'Lucia Verdi'],
            array_column(Contact::listed($ids, $bea), 'display_as')
        );
        $this->assertEqualsCanonicalizing(
            ['Ada', 'Bea', 'Lucia Verdi'],
            array_column(Contact::listed([$ada], $bea), 'display_as')
        );
    }

    public function testSearchAndVisibilityHelpers(): void
    {
        [$ada, $bea] = $this->family();
        $privateId = Contact::create([
            'user_id' => $ada,
            'display_as' => 'Privato',
            'email' => 'privato@example.test',
            'shared_with_family' => 0,
        ]);
        $sharedId = Contact::create([
            'user_id' => $ada,
            'display_as' => 'Pediatra',
            'phone' => '061234567',
            'shared_with_family' => 1,
        ]);

        $found = Contact::listed([$ada], $ada, 'pedia');
        $this->assertSame(['Pediatra'], array_column($found, 'display_as'));
        $this->assertNotNull(Contact::visibleTo($sharedId, $bea));
        $this->assertNull(Contact::visibleTo($privateId, $bea));
        $this->assertNotNull(Contact::visibleTo($privateId, $ada));
        $this->assertSame('Mario Rossi', Contact::defaultDisplayAs('Mario', 'Rossi'));
        $this->assertSame('Acme Srl', Contact::defaultDisplayAs('', '', 'Acme Srl'));
    }

    public function testPhoneHrefKeepsDigitsForDialer(): void
    {
        $this->assertSame('tel:+393331112222', phone_href('+39 333 111 2222'));
        $this->assertSame('tel:061234567', phone_href('06/123.4567'));
        $this->assertSame('', phone_href('abc'));
    }

    public function testLetterFilterAndSortHelpers(): void
    {
        [$ada] = $this->family();
        Contact::create([
            'user_id' => $ada,
            'display_as' => 'Anna',
            'shared_with_family' => 0,
        ]);
        Contact::create([
            'user_id' => $ada,
            'display_as' => 'Bruno',
            'shared_with_family' => 0,
        ]);
        Contact::create([
            'user_id' => $ada,
            'display_as' => 'Álvaro',
            'shared_with_family' => 0,
        ]);
        Contact::create([
            'user_id' => $ada,
            'display_as' => '123 Service',
            'shared_with_family' => 0,
        ]);

        $all = Contact::listed([$ada], $ada);
        $letters = Contact::lettersPresent($all);
        $this->assertTrue($letters['A']);
        $this->assertTrue($letters['B']);
        $this->assertTrue($letters['#']);
        $this->assertSame('A', Contact::letterOf('Álvaro'));
        $this->assertEqualsCanonicalizing(
            ['Ada', 'Álvaro', 'Anna'],
            array_column(Contact::listed([$ada], $ada, '', 'A'), 'display_as')
        );
        $this->assertEqualsCanonicalizing(
            ['Bea', 'Bruno'],
            array_column(Contact::listed([$ada], $ada, '', 'B'), 'display_as')
        );
        $this->assertSame(['123 Service'], array_column(Contact::listed([$ada], $ada, '', '#'), 'display_as'));
    }

    public function testPersistsMapCoordinatesOnContact(): void
    {
        [$ada] = $this->family();
        $id = Contact::create([
            'user_id' => $ada,
            'display_as' => 'Studio Legale',
            'address' => 'Via Roma 1, 00184 Roma, (RM)',
            'latitude' => 41.9028,
            'longitude' => 12.4964,
            'shared_with_family' => 0,
        ]);
        $row = Contact::visibleTo($id, $ada);
        $this->assertNotNull($row);
        $this->assertEqualsWithDelta(41.9028, (float) $row['latitude'], 0.0001);
        $this->assertEqualsWithDelta(12.4964, (float) $row['longitude'], 0.0001);

        Contact::updateById($id, [
            'latitude' => 45.4642,
            'longitude' => 9.19,
        ]);
        $updated = Contact::visibleTo($id, $ada);
        $this->assertNotNull($updated);
        $this->assertEqualsWithDelta(45.4642, (float) $updated['latitude'], 0.0001);
        $this->assertEqualsWithDelta(9.19, (float) $updated['longitude'], 0.0001);

        Contact::updateById($id, [
            'latitude' => null,
            'longitude' => null,
        ]);
        $cleared = Contact::visibleTo($id, $ada);
        $this->assertNotNull($cleared);
        $this->assertTrue($cleared['latitude'] === null || $cleared['latitude'] === '');
        $this->assertTrue($cleared['longitude'] === null || $cleared['longitude'] === '');
    }

    public function testContactShowExposesSavedCoordinates(): void
    {
        $show = (string) file_get_contents(dirname(__DIR__) . '/views/app/contact-show.php');
        $this->assertStringContainsString('data-contact-map-view', $show);
        $this->assertStringContainsString('Coordinate salvate', $show);
        $this->assertStringContainsString('Salva posizione', $show);
    }

    public function testFamilyCanAddAttributedNotesOnSharedContacts(): void
    {
        [$ada, $bea] = $this->family();
        $sharedId = Contact::create([
            'user_id' => $ada,
            'display_as' => 'Pediatra',
            'notes' => 'Nota di Ada sul contatto',
            'shared_with_family' => 1,
        ]);
        $privateId = Contact::create([
            'user_id' => $ada,
            'display_as' => 'Privato',
            'shared_with_family' => 0,
        ]);

        $shared = Contact::visibleTo($sharedId, $bea);
        $this->assertNotNull($shared);
        $this->assertTrue(Contact::mayWriteNotes($shared, $bea));
        $this->assertFalse(Contact::mayWriteNotes(Contact::visibleTo($privateId, $ada) ?? [], $bea));

        $noteId = Contact::addNote($sharedId, $bea, 'Chiamare dopo le 18');
        $notes = Contact::notesFor($sharedId);
        $this->assertCount(1, $notes);
        $this->assertSame('Chiamare dopo le 18', $notes[0]['body']);
        $this->assertSame('Bea', $notes[0]['author_name']);
        $this->assertSame($noteId, (int) $notes[0]['id']);

        $this->assertTrue(Contact::deleteNote($noteId, $ada));
        $this->assertSame([], Contact::notesFor($sharedId));
    }

    /** @return array{0:int,1:int} */
    private function family(): array
    {
        $ada = User::create([
            'name' => 'Ada',
            'email' => 'ada-contact@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        $bea = User::create([
            'name' => 'Bea',
            'email' => 'bea-contact@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        Household::ensure($ada);
        $invite = Household::invite($ada, 'bea-contact@example.test');
        Household::acceptToken($bea, $invite['token']);

        return [$ada, $bea];
    }
}
