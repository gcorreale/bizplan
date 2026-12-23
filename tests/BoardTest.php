<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Models\BoardPost;
use App\Models\Household;
use App\Models\User;
use App\Services\AiAssistantTools;

final class BoardTest extends DatabaseTestCase
{
    public function testMigrationCreatesBoardTables(): void
    {
        $tables = array_column(Database::fetchAll("SELECT name FROM sqlite_master WHERE type = 'table'"), 'name');
        $this->assertContains('board_posts', $tables);
        $this->assertContains('board_post_attachments', $tables);
        $this->assertContains('board_post_reads', $tables);
    }

    public function testSharedPostUnreadAndReadNotices(): void
    {
        [$ada, $bea] = $this->family();
        $now = date('Y-m-d H:i:s');
        $postId = BoardPost::create([
            'user_id' => $ada,
            'title' => 'Riunione',
            'body' => 'Portare preventivo',
            'color' => '#F7E9A0',
            'shared_with_family' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->assertSame(1, BoardPost::unreadCountFor($bea));
        $this->assertSame(0, BoardPost::unreadCountFor($ada));

        BoardPost::markRead($postId, $bea, $ada);
        $this->assertSame(0, BoardPost::unreadCountFor($bea));

        $notices = BoardPost::pendingReadNotices($ada);
        $this->assertCount(1, $notices);
        $this->assertSame('Bea', $notices[0]['reader_name']);
        $this->assertSame('Riunione', $notices[0]['title']);

        BoardPost::markNoticesSeen($ada);
        $this->assertSame([], BoardPost::pendingReadNotices($ada));

        $readers = BoardPost::readers($postId);
        $this->assertCount(1, $readers);
        $this->assertSame('Bea', $readers[0]['name']);
    }

    public function testPrivatePostNotVisibleToOthers(): void
    {
        [$ada, $bea] = $this->family();
        $now = date('Y-m-d H:i:s');
        $postId = BoardPost::create([
            'user_id' => $ada,
            'title' => 'Privato',
            'body' => 'Solo mio',
            'color' => '#F8C8DC',
            'shared_with_family' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->assertNull(BoardPost::visibleTo($postId, $bea));
        $this->assertNotNull(BoardPost::visibleTo($postId, $ada));
        $this->assertSame(0, BoardPost::unreadCountFor($bea));
    }

    public function testAssistantListBoardAndShifts(): void
    {
        [$ada] = $this->family();
        $user = ['id' => $ada, 'name' => 'Ada', 'modules_json' => ''];
        $now = date('Y-m-d H:i:s');
        BoardPost::create([
            'user_id' => $ada,
            'title' => 'Avviso magazzino',
            'body' => 'Controllare scorte',
            'color' => '#D4EDC5',
            'shared_with_family' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $board = AiAssistantTools::run('list_board', ['query' => 'magazzino'], $ada, $user);
        $this->assertTrue($board['ok']);
        $this->assertSame(1, $board['data']['count']);

        $hid = Household::ensure($ada);
        $week = \App\Models\WorkShift::mondayOf(date('Y-m-d'));
        \App\Models\WorkShift::create([
            'household_id' => $hid,
            'person_id' => null,
            'user_id' => $ada,
            'created_by' => $ada,
            'shift_date' => $week,
            'start_time' => '09:00',
            'end_time' => '13:00',
            'label' => 'Mattina',
            'color' => '#1F5C45',
            'notes' => '',
        ]);
        $shifts = AiAssistantTools::run('list_shifts', ['week_start' => $week], $ada, $user);
        $this->assertTrue($shifts['ok']);
        $this->assertGreaterThanOrEqual(1, $shifts['data']['count']);
    }

    public function testHiddenPostsFilterAndUnread(): void
    {
        [$ada, $bea] = $this->family();
        $now = date('Y-m-d H:i:s');
        $activeId = BoardPost::create([
            'user_id' => $ada,
            'title' => 'Attivo',
            'body' => 'Visibile',
            'color' => '#F7E9A0',
            'shared_with_family' => 1,
            'is_hidden' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $hiddenId = BoardPost::create([
            'user_id' => $ada,
            'title' => 'Nascosto',
            'body' => 'Solo mio nascosto',
            'color' => '#C7E4F8',
            'shared_with_family' => 1,
            'is_hidden' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $ids = [$ada, $bea];
        $attivi = BoardPost::listed($ids, $ada, '', 'attivi');
        $this->assertCount(1, $attivi);
        $this->assertSame($activeId, (int) $attivi[0]['id']);

        $nascosti = BoardPost::listed($ids, $ada, '', 'nascosti');
        $this->assertCount(1, $nascosti);
        $this->assertSame($hiddenId, (int) $nascosti[0]['id']);

        $this->assertSame([], BoardPost::listed($ids, $bea, '', 'nascosti'));
        $this->assertNull(BoardPost::visibleTo($hiddenId, $bea));
        $this->assertNotNull(BoardPost::visibleTo($hiddenId, $ada));

        // Un nascosto non conta come non letto per i colleghi.
        $this->assertSame(1, BoardPost::unreadCountFor($bea));

        BoardPost::setHidden($hiddenId, $ada, false);
        $this->assertSame(2, BoardPost::unreadCountFor($bea));
    }

    public function testVisibilityCountsIgnoreSearchAndFollowPermissions(): void
    {
        [$ada, $bea] = $this->family();
        $now = date('Y-m-d H:i:s');
        BoardPost::create([
            'user_id' => $ada,
            'title' => 'Attivo condiviso',
            'body' => 'Magazzino',
            'color' => '#F7E9A0',
            'shared_with_family' => 1,
            'is_hidden' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        BoardPost::create([
            'user_id' => $ada,
            'title' => 'Nascosto Ada',
            'body' => 'Solo Ada',
            'color' => '#C7E4F8',
            'shared_with_family' => 1,
            'is_hidden' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        BoardPost::create([
            'user_id' => $bea,
            'title' => 'Privato Bea',
            'body' => 'Solo Bea',
            'color' => '#F8C8DC',
            'shared_with_family' => 0,
            'is_hidden' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        BoardPost::create([
            'user_id' => $bea,
            'title' => 'Nascosto Bea',
            'body' => 'Nascosto collega',
            'color' => '#D4EDC5',
            'shared_with_family' => 1,
            'is_hidden' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $ids = [$ada, $bea];
        $adaCounts = BoardPost::visibilityCounts($ids, $ada);
        $this->assertSame(['total' => 4, 'visible' => 2, 'hidden' => 2], $adaCounts);

        $beaCounts = BoardPost::visibilityCounts($ids, $bea);
        $this->assertSame(['total' => 3, 'visible' => 2, 'hidden' => 1], $beaCounts);

        $filtered = BoardPost::listed($ids, $ada, 'magazzino', 'attivi');
        $this->assertCount(1, $filtered);
        $this->assertSame($adaCounts, BoardPost::visibilityCounts($ids, $ada));
    }

    /** @return array{0:int,1:int} */
    private function family(): array
    {
        $ada = User::create([
            'name' => 'Ada',
            'email' => 'ada-board@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        $bea = User::create([
            'name' => 'Bea',
            'email' => 'bea-board@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        Household::ensure($ada);
        $invite = Household::invite($ada, 'bea-board@example.test');
        Household::acceptToken($bea, $invite['token']);

        return [$ada, $bea];
    }
}
