<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Models\AiUsage;
use App\Models\User;

final class AiUsageTest extends DatabaseTestCase
{
    public function testMigrationCreatesAiUsageTable(): void
    {
        $tables = array_column(Database::fetchAll("SELECT name FROM sqlite_master WHERE type = 'table'"), 'name');
        $this->assertContains('ai_usage', $tables);
        $cols = array_column(Database::fetchAll('PRAGMA table_info(ai_usage)'), 'name');
        $this->assertContains('prompt_tokens', $cols);
        $this->assertContains('total_tokens', $cols);
    }

    public function testRecordAndAdminStats(): void
    {
        $uid = User::create([
            'name' => 'Ada',
            'email' => 'ada-ai-usage@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        AiUsage::record($uid, 'chat', 'gpt-4o-mini', [
            'prompt_tokens' => 120,
            'completion_tokens' => 40,
            'total_tokens' => 160,
        ]);
        AiUsage::record($uid, 'transcribe', 'whisper-1', null);
        AiUsage::record($uid, 'chat', 'gpt-4o-mini', [
            'input_tokens' => 10,
            'output_tokens' => 5,
        ]);

        $stats = AiUsage::adminStats(date('Y-m-d'), date('Y-m-01'));
        $this->assertSame(3, $stats['today']['requests']);
        $this->assertSame(175, $stats['today']['total_tokens']); // 160 + 0 + 15
        $this->assertSame(130, $stats['today']['prompt_tokens']);
        $this->assertSame(45, $stats['today']['completion_tokens']);
        $this->assertNotEmpty($stats['by_user_today']);
        $this->assertSame('Ada', $stats['by_user_today'][0]['name']);
        $kinds = array_column($stats['by_kind_month'], 'kind');
        $this->assertContains('chat', $kinds);
        $this->assertContains('transcribe', $kinds);
    }
}
