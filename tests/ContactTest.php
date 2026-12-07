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
        $this->assertContains('name_title', $names);
        $this->assertContains('middle_name', $names);
        $this->assertContains('photo_path', $names);
        $this->assertContains('file_as_mode', $names);
        $this->assertContains('email2', $names);
        $this->assertContains('email3', $names);
        $this->assertContains('email_display', $names);
        $this->assertContains('website', $names);
        $this->assertContains('im_address', $names);
        $this->assertContains('phone_business', $names);
        $this->assertContains('phone_home', $names);
        $this->assertContains('phone_business_fax', $names);
        $this->assertContains('phone_mobile', $names);
        $this->assertContains('address_type', $names);
        $this->assertContains('is_mailing_address', $names);
    }

    public function testOutlookFieldsMapLegacyPhonesAndEmails(): void
    {
        [$ada] = $this->family();
        $id = Contact::create([
            'user_id' => $ada,
            'first_name' => 'Mario',
            'last_name' => 'Rossi',
            'company' => 'Acme',
            'display_as' => 'Rossi, Mario',
            'file_as_mode' => 'last_first',
            'phone' => '061111',
            'phone_other' => '333222',
            'phone_business' => '061111',
            'phone_home' => '333222',
            'phone_mobile' => '333999',
            'email' => 'mario@example.test',
            'email2' => 'pec@example.test',
            'pec' => 'pec@example.test',
            'website' => 'https://acme.example',
            'im_address' => 'mario@im',
            'address_type' => 'business',
            'is_mailing_address' => 1,
            'shared_with_family' => 0,
        ]);
        $row = Contact::visibleTo($id, $ada);
        $this->assertNotNull($row);
        $this->assertSame('Rossi, Mario', Contact::computeDisplayAs('last_first', 'Mario', 'Rossi', 'Acme'));
        $this->assertSame('Mario Rossi', Contact::defaultDisplayAs('Mario', 'Rossi'));
        $rows = Contact::phoneRows($row);
        $this->assertCount(4, $rows);
        $this->assertSame('061111', $rows[0]['value']);
        $this->assertSame('333222', $rows[1]['value']);
        $found = Contact::listed([$ada], $ada, 'acme.example');
        $this->assertNotEmpty($found);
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
        $this->assertStringContainsString('Memorizza come', $show);
        $this->assertStringContainsString('data-contact-show-name-together', $show);
        $this->assertStringContainsString('Numeri di telefono', $show);
        $this->assertStringContainsString('Indirizzo postale', $show);
    }

    public function testContactFormUsesOutlookLayout(): void
    {
        $form = (string) file_get_contents(dirname(__DIR__) . '/views/app/contact-form.php');
        $this->assertStringContainsString('data-contact-first', $form);
        $this->assertStringContainsString('data-contact-last', $form);
        $this->assertStringContainsString('Memorizza come', $form);
        $this->assertStringContainsString('data-contact-file-as-preview', $form);
        $this->assertStringContainsString('data-contact-file-as-value', $form);
        $this->assertStringContainsString('data-contact-name-together', $form);
        $this->assertStringContainsString('data-contact-email-slot', $form);
        $this->assertStringContainsString('phone_rows', $form);
        $this->assertStringContainsString('is_mailing_address', $form);
        $this->assertStringContainsString('data-contact-photo-input', $form);
        $this->assertStringContainsString('data-contact-geocode', $form);
        $this->assertStringNotContainsString('onclick=', $form);
        $this->assertStringNotContainsString('Archivia come', $form);
        $this->assertStringContainsString('name="name_title"', $form);
        $this->assertStringContainsString('data-contact-title', $form);
        $this->assertStringContainsString('contact-title-select', $form);
        $this->assertStringContainsString('for="contact-photo"', $form);
        $this->assertMatchesRegularExpression('/contact-photo-input[^>]*display:\s*none|class="[^"]*contact-photo-input/', $form);
        $js = (string) file_get_contents(dirname(__DIR__) . '/public/assets/js/app.js');
        $this->assertStringContainsString('data-contact-file-as-mode', $js);
        $this->assertStringContainsString('syncFileAsOptions', $js);
        $this->assertStringContainsString('data-contact-file-as-value', $js);
        $this->assertStringContainsString('data-contact-title', $js);
        $this->assertStringNotContainsString('data-contact-name-toggle', $js);
        $css = (string) file_get_contents(dirname(__DIR__) . '/public/assets/css/app.css');
        $this->assertStringContainsString('grid-template-columns: 248px minmax(0, 1fr)', $css);
        $this->assertStringContainsString('.contact-map .leaflet-container', $css);
        $this->assertStringContainsString('.contact-photo-input', $css);
        $this->assertStringContainsString('display: none', $css);
        $this->assertStringContainsString('.contact-title-select', $css);
        $this->assertStringContainsString('width: 120px !important', $css);
        $this->assertStringContainsString('.contact-outlook-row input.upload-input', $css);
    }

    public function testContactPhotoInputIsNotAnOverlay(): void
    {
        $form = (string) file_get_contents(dirname(__DIR__) . '/views/app/contact-form.php');
        $css = (string) file_get_contents(dirname(__DIR__) . '/public/assets/css/app.css');
        // L'input file non deve restare position:absolute/opaco sopra le altre righe.
        $this->assertStringContainsString('display: none !important', $css);
        $this->assertDoesNotMatchRegularExpression(
            '/\.contact-photo-input\s*\{[^}]*position:\s*absolute/s',
            $css
        );
        $this->assertStringContainsString('contact-photo-btn', $form);
        $this->assertStringContainsString('Carica foto', $form);
    }

    public function testFileAsOptionLabelsAndSplitDisplayName(): void
    {
        $labels = Contact::fileAsOptionLabels('Mario', 'Rossi', 'Acme');
        $this->assertStringContainsString('Rossi, Mario', $labels['last_first']);
        $this->assertStringContainsString('Mario Rossi', $labels['first_last']);
        $this->assertStringContainsString('Acme', $labels['company']);
        $this->assertStringContainsString('Rossi, Mario (Acme)', $labels['last_first_company']);
        $this->assertSame('Personalizzato', $labels['custom']);

        $this->assertSame(
            ['first_name' => 'Mario', 'last_name' => 'Rossi', 'middle_name' => ''],
            Contact::splitDisplayName('Rossi, Mario')
        );
        $this->assertSame(
            ['first_name' => 'Mario', 'last_name' => 'Rossi', 'middle_name' => 'Luigi'],
            Contact::splitDisplayName('Mario Luigi Rossi')
        );
        $this->assertSame('Mario Rossi', Contact::givenAndFamily([
            'first_name' => 'Mario',
            'last_name' => 'Rossi',
        ]));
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
