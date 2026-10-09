<?php

declare(strict_types=1);

namespace Tests;

use App\Core\GeoIp;
use App\Core\Request;
use App\Core\UserAgent;
use App\Core\WorldMap;
use App\Models\Visit;

final class VisitInsightTest extends DatabaseTestCase
{
    public function testBrowserAndCountryAreStoredAndCanBeFiltered(): void
    {
        $this->assertSame('chrome', UserAgent::parse('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0.0.0 Safari/537.36')['browser']);
        $this->assertSame('ios', UserAgent::parse('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Version/17.0 Mobile/15E148 Safari/604.1')['os']);
        $this->assertSame('phone', UserAgent::parse('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Version/17.0 Mobile/15E148 Safari/604.1')['device']);
        $this->assertSame('us', GeoIp::country('8.8.8.8'));
        $this->assertSame('it', GeoIp::country('79.32.10.20'));
        $this->assertSame('', GeoIp::country('127.0.0.1'));

        Visit::record([
            'path' => '/',
            'method' => 'GET',
            'ip_hash' => 'hash-it',
            'user_agent' => 'test',
            'referer' => 'https://www.google.com/search',
            'visited_at' => date('Y-m-d H:i:s'),
            'country' => 'it',
            'browser' => 'chrome',
            'os' => 'windows',
            'device' => 'computer',
        ]);
        Visit::record([
            'path' => '/privacy',
            'method' => 'GET',
            'ip_hash' => 'hash-us',
            'user_agent' => 'test',
            'referer' => '',
            'visited_at' => date('Y-m-d H:i:s'),
            'country' => 'us',
            'browser' => 'safari',
            'os' => 'ios',
            'device' => 'phone',
        ]);

        $filters = Visit::filtersFrom(new Request('GET', '/admin/visite', ['periodo' => '30', 'paese' => 'it'], [], []));
        $report = Visit::report($filters);
        $this->assertSame(1, $report['visits']);
        $this->assertSame('/', $report['latest'][0]['path']);
        $this->assertSame('it', $report['countries'][0]['key']);
        $this->assertSame(2, array_sum(array_map(static fn (array $row): int => (int) $row['total'], $report['countries'])));

        $svg = WorldMap::html(['it' => 4, 'us' => 1], 'it', '/admin/visite?periodo=30');
        $this->assertStringContainsString('paese=us', $svg);
        $this->assertStringContainsString('class="map-country is-on"', $svg);
        $this->assertStringNotContainsString('paese=it', $svg);
    }
}
