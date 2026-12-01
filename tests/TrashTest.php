<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Models\Contact;
use App\Models\Deadline;
use App\Models\Event;
use App\Models\TrashItem;
use App\Models\User;
use App\Services\Trash;

final class TrashTest extends DatabaseTestCase
{
    public function testMigrationCreatesTrashItemsTable(): void
    {
        $tables = array_column(Database::fetchAll("SELECT name FROM sqlite_master WHERE type = 'table'"), 'name');
        $this->assertContains('trash_items', $tables);
        $cols = array_column(Database::fetchAll('PRAGMA table_info(trash_items)'), 'name');
        $this->assertContains('entity_type', $cols);
        $this->assertContains('payload_json', $cols);
        $this->assertContains('deleted_at', $cols);
    }

    public function testDiscardRestoreAndPurgeEvent(): void
    {
        $uid = User::create([
            'name' => 'Ada',
            'email' => 'ada-trash@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        $eventId = Event::create([
            'user_id' => $uid,
            'title' => 'Riunione',
            'start_at' => '2026-12-10 10:00:00',
            'shared_with_family' => 0,
        ]);
        $event = Event::findOwned($eventId, $uid);
        $trashId = Trash::discardEvent($event, $uid);

        $this->assertNull(Event::owned($eventId, $uid));
        $this->assertSame(1, TrashItem::countForUser($uid));
        $item = TrashItem::owned($trashId, $uid);
        $this->assertNotNull($item);
        $this->assertSame('event', $item['entity_type']);
        $this->assertSame('Riunione', $item['title']);

        Trash::restore($trashId, $uid);
        $this->assertSame(0, TrashItem::countForUser($uid));
        $restored = Event::owned($eventId, $uid);
        $this->assertNotNull($restored);
        $this->assertSame('Riunione', $restored['title']);

        $trashId = Trash::discardEvent($restored, $uid);
        Trash::purge($trashId, $uid);
        $this->assertSame(0, TrashItem::countForUser($uid));
        $this->assertNull(Event::owned($eventId, $uid));
    }

    public function testDiscardContactWithNotesAndEmptyBin(): void
    {
        $uid = User::create([
            'name' => 'Bea',
            'email' => 'bea-trash@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        $contactId = Contact::create([
            'user_id' => $uid,
            'display_as' => 'Fornitore X',
            'phone' => '3330001111',
            'shared_with_family' => 0,
        ]);
        Database::insert(
            'INSERT INTO contact_notes (contact_id, user_id, body) VALUES (?, ?, ?)',
            [$contactId, $uid, 'Nota importante']
        );
        $contact = Contact::findOwned($contactId, $uid);
        Trash::discardContact($contact, $uid);

        $this->assertNull(Contact::owned($contactId, $uid));
        $this->assertSame(
            0,
            (int) (Database::fetch('SELECT COUNT(*) AS c FROM contact_notes WHERE contact_id = ?', [$contactId])['c'] ?? 0)
        );
        $this->assertSame(1, TrashItem::countForUser($uid));

        $item = TrashItem::forUser($uid)[0];
        Trash::restore((int) $item['id'], $uid);
        $restored = Contact::owned($contactId, $uid);
        $this->assertNotNull($restored);
        $notes = Database::fetchAll('SELECT body FROM contact_notes WHERE contact_id = ?', [$contactId]);
        $this->assertSame(['Nota importante'], array_column($notes, 'body'));

        Trash::discardContact($restored, $uid);
        $n = Trash::emptyForUser($uid);
        $this->assertSame(1, $n);
        $this->assertSame(0, TrashItem::countForUser($uid));
    }

    public function testDiscardDeadlineGoesToTrash(): void
    {
        $uid = User::create([
            'name' => 'Cia',
            'email' => 'cia-trash@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        $id = Deadline::create([
            'user_id' => $uid,
            'title' => 'IVA',
            'due_on' => '2026-12-16',
            'is_active' => 1,
            'shared_with_family' => 0,
        ]);
        $row = Deadline::findOwned($id, $uid);
        Trash::discardDeadline($row, $uid);
        $this->assertNull(Deadline::owned($id, $uid));
        $this->assertSame(1, TrashItem::countForUser($uid));
        $this->assertSame('Scadenza', TrashItem::typeLabel('deadline'));
    }
}
