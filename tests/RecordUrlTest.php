<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Deadline;
use App\Models\Event;
use App\Models\Household;
use App\Models\User;

final class RecordUrlTest extends DatabaseTestCase
{
    public function testOptionalUrlAcceptsEmptyAndHttpLinks(): void
    {
        $this->assertSame('', normalize_optional_http_url(''));
        $this->assertSame('', normalize_optional_http_url('   '));
        $this->assertSame('https://example.test/doc', normalize_optional_http_url('https://example.test/doc'));
        $this->assertSame('http://example.test', normalize_optional_http_url('http://example.test'));
        $this->assertSame('https://example.test/path', normalize_optional_http_url('example.test/path'));
        $this->assertNull(normalize_optional_http_url('javascript:alert(1)'));
        $this->assertNull(normalize_optional_http_url('not a url'));
        $this->assertSame('https://example.test/doc', record_url_href('https://example.test/doc'));
        $this->assertSame('', record_url_href(''));
        $this->assertSame('', record_url_href('javascript:alert(1)'));
    }

    public function testEventAndDeadlinePersistOptionalUrl(): void
    {
        $uid = $this->user('AdaUrl', 'ada-url@example.test');
        Household::ensure($uid);

        $eventId = Event::create([
            'user_id' => $uid,
            'interested_user_id' => $uid,
            'title' => 'Con URL',
            'start_at' => '2026-12-24 10:00:00',
            'url' => 'https://example.test/evento',
            'shared_with_family' => 0,
        ]);
        $emptyEventId = Event::create([
            'user_id' => $uid,
            'interested_user_id' => $uid,
            'title' => 'Senza URL',
            'start_at' => '2026-12-24 11:00:00',
            'url' => '',
            'shared_with_family' => 0,
        ]);
        $this->assertSame('https://example.test/evento', (string) (Event::find($eventId)['url'] ?? ''));
        $this->assertSame('', (string) (Event::find($emptyEventId)['url'] ?? ''));

        $deadlineId = Deadline::create([
            'user_id' => $uid,
            'title' => 'Scadenza con URL',
            'due_on' => '2026-12-30',
            'url' => 'https://example.test/scadenza',
        ]);
        $emptyDeadlineId = Deadline::create([
            'user_id' => $uid,
            'title' => 'Scadenza senza URL',
            'due_on' => '2026-12-31',
            'url' => '',
        ]);
        $this->assertSame('https://example.test/scadenza', (string) (Deadline::find($deadlineId)['url'] ?? ''));
        $this->assertSame('', (string) (Deadline::find($emptyDeadlineId)['url'] ?? ''));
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
