<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Models\Deadline;
use App\Models\Event;
use App\Models\User;
use App\Services\AiAssistantTools;

final class AiAssistantToolsTest extends DatabaseTestCase
{
    public function testCreateEventWritesRealCalendarRow(): void
    {
        $uid = $this->user('Giuseppe', 'ai-event@example.test');
        $user = ['id' => $uid, 'name' => 'Giuseppe', 'modules_json' => ''];

        $result = AiAssistantTools::run('create_event', [
            'title' => 'Riunione clienti',
            'start_at' => '2026-12-05 15:30',
            'location' => 'Ufficio',
            'description' => 'Portare preventivo',
        ], $uid, $user);

        $this->assertTrue($result['ok']);
        $this->assertSame('Appuntamento creato nel calendario.', $result['message']);
        $this->assertGreaterThan(0, (int) ($result['data']['id'] ?? 0));

        $row = Database::fetch('SELECT * FROM events WHERE id = ?', [(int) $result['data']['id']]);
        $this->assertNotNull($row);
        $this->assertSame('Riunione clienti', $row['title']);
        $this->assertSame('2026-12-05 15:30:00', $row['start_at']);
        $this->assertSame('Ufficio', $row['location']);
        $this->assertSame($uid, (int) $row['user_id']);
    }

    public function testCreateEventAllDayFromDateOnly(): void
    {
        $uid = $this->user('Ada', 'ai-allday@example.test');
        $user = ['id' => $uid, 'name' => 'Ada', 'modules_json' => ''];

        $result = AiAssistantTools::run('create_event', [
            'title' => 'Fiera',
            'start_at' => '2026-12-10',
        ], $uid, $user);

        $this->assertTrue($result['ok']);
        $row = Event::findOwned((int) $result['data']['id'], $uid);
        $this->assertSame(1, (int) $row['all_day']);
        $this->assertSame('2026-12-10 00:00:00', $row['start_at']);
    }

    public function testCreateEventFailsWithoutTitle(): void
    {
        $uid = $this->user('Bea', 'ai-notitle@example.test');
        $result = AiAssistantTools::run('create_event', [
            'title' => '  ',
            'start_at' => '2026-12-05 10:00',
        ], $uid, ['id' => $uid, 'modules_json' => '']);

        $this->assertFalse($result['ok']);
        $this->assertSame(0, (int) Database::fetch('SELECT COUNT(*) AS c FROM events')['c']);
    }

    public function testListDeadlinesReturnsOpenItems(): void
    {
        $uid = $this->user('Carlo', 'ai-deadline@example.test');
        Deadline::create([
            'user_id' => $uid,
            'title' => 'Affitto',
            'due_on' => '2026-12-15',
            'amount' => 800,
            'is_active' => 1,
            'is_completed' => 0,
            'color' => '#C45C26',
        ]);
        Deadline::create([
            'user_id' => $uid,
            'title' => 'Vecchia',
            'due_on' => '2026-01-01',
            'amount' => 10,
            'is_active' => 1,
            'is_completed' => 1,
            'color' => '#C45C26',
        ]);

        $result = AiAssistantTools::run('list_deadlines', [
            'status' => 'open',
            'limit' => 10,
        ], $uid, ['id' => $uid, 'modules_json' => '']);

        $this->assertTrue($result['ok']);
        $this->assertSame(1, (int) ($result['data']['count'] ?? 0));
        $this->assertSame('Affitto', $result['data']['items'][0]['title']);
        $this->assertSame('2026-12-15', $result['data']['items'][0]['due_on']);
    }

    public function testDefinitionsRespectDisabledModules(): void
    {
        $user = [
            'modules_json' => json_encode([
                'events' => false,
                'deadlines' => true,
                'work_reports' => true,
                'transactions' => true,
            ], JSON_THROW_ON_ERROR),
        ];
        $tools = AiAssistantTools::definitions($user);
        $names = array_map(static fn (array $t): string => (string) ($t['function']['name'] ?? ''), $tools);
        $this->assertNotContains('create_event', $names);
        $this->assertContains('list_deadlines', $names);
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
