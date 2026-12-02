<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Models\BoardPost;
use App\Models\CompanyAsset;
use App\Models\Contact;
use App\Models\Deadline;
use App\Models\Event;
use App\Models\Household;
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

    public function testTypeLabelsIncludeBoardPostAndFile(): void
    {
        $this->assertSame('Post-it', TrashItem::typeLabel('board_post'));
        $this->assertSame('File', TrashItem::typeLabel('company_asset'));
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

    public function testDiscardBoardPostWithAttachmentAndRestore(): void
    {
        $uid = User::create([
            'name' => 'Dee',
            'email' => 'dee-trash@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        $now = date('Y-m-d H:i:s');
        $postId = BoardPost::create([
            'user_id' => $uid,
            'title' => 'Promemoria',
            'body' => '<p>Testo del post-it</p>',
            'color' => '#F7E9A0',
            'shared_with_family' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        Database::insert(
            'INSERT INTO board_post_attachments (post_id, user_id, original_name, path, mime, size_bytes, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$postId, $uid, 'nota.pdf', '/uploads/board/nota.pdf', 'application/pdf', 50, $now]
        );
        Database::insert(
            'INSERT INTO board_post_reads (post_id, user_id, read_at, author_notified) VALUES (?, ?, ?, 0)',
            [$postId, 999001, $now]
        );
        $post = BoardPost::findOwned($postId, $uid);
        $trashId = Trash::discardBoardPost($post, $uid);

        $this->assertNull(BoardPost::owned($postId, $uid));
        $this->assertSame(
            0,
            (int) (Database::fetch('SELECT COUNT(*) AS c FROM board_post_attachments WHERE post_id = ?', [$postId])['c'] ?? 0)
        );
        $this->assertSame(1, TrashItem::countForUser($uid));
        $this->assertSame('Post-it', TrashItem::typeLabel('board_post'));

        Trash::restore($trashId, $uid);
        $restored = BoardPost::owned($postId, $uid);
        $this->assertNotNull($restored);
        $this->assertSame('Promemoria', $restored['title']);
        $atts = BoardPost::attachments($postId);
        $this->assertCount(1, $atts);
        $this->assertSame('nota.pdf', $atts[0]['original_name']);
        $reads = Database::fetchAll('SELECT user_id FROM board_post_reads WHERE post_id = ?', [$postId]);
        $this->assertSame([999001], array_map(static fn (array $r): int => (int) $r['user_id'], $reads));
    }

    public function testDiscardCompanyAssetFileRestoreAndPurge(): void
    {
        $uid = User::create([
            'name' => 'Eve',
            'email' => 'eve-trash@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        $hid = Household::ensure($uid);
        $id = CompanyAsset::create([
            'user_id' => $uid,
            'household_id' => $hid,
            'kind' => CompanyAsset::KIND_FILE,
            'title' => 'Manuale',
            'original_name' => 'manuale.pdf',
            'path' => '/uploads/files/manuale-trash.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 2048,
            'share_mode' => 'selected',
            'file_type' => 'manuale',
        ]);
        CompanyAsset::replaceShares($id, [42]);
        $dir = dirname(\App\Core\App::path('public/uploads/files/manuale-trash.pdf'));
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $full = \App\Core\App::path('public/uploads/files/manuale-trash.pdf');
        file_put_contents($full, 'pdf-bytes');

        $row = CompanyAsset::findOwned($id, $uid);
        $trashId = Trash::discardCompanyAsset($row, $uid);
        $this->assertNull(CompanyAsset::owned($id, $uid));
        $this->assertSame([], CompanyAsset::sharedUserIds($id));
        $this->assertFileExists($full);
        $this->assertSame('File', TrashItem::typeLabel('company_asset'));

        Trash::restore($trashId, $uid);
        $restored = CompanyAsset::owned($id, $uid);
        $this->assertNotNull($restored);
        $this->assertSame('Manuale', $restored['title']);
        $this->assertSame('manuale', $restored['file_type']);
        $this->assertSame([42], CompanyAsset::sharedUserIds($id));

        $trashId = Trash::discardCompanyAsset($restored, $uid);
        Trash::purge($trashId, $uid);
        $this->assertFileDoesNotExist($full);
        $this->assertSame(0, TrashItem::countForUser($uid));
    }
}
