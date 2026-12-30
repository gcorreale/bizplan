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
    public function testIpUsesForwardedHeadersBehindLocalProxy(): void
    {
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '79.32.10.20, 10.0.0.1';
        unset($_SERVER['HTTP_CF_CONNECTING_IP'], $_SERVER['HTTP_TRUE_CLIENT_IP'], $_SERVER['HTTP_X_REAL_IP']);
        $this->assertSame('79.32.10.20', (new Request('GET', '/', [], [], []))->ip());

        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_CF_CONNECTING_IP'] = '8.8.8.8';
        $this->assertSame('8.8.8.8', (new Request('GET', '/', [], [], []))->ip());
        $this->assertSame('us', GeoIp::country((new Request('GET', '/', [], [], []))->ip()));

        $_SERVER['REMOTE_ADDR'] = '203.0.113.10';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '8.8.8.8';
        unset($_SERVER['HTTP_CF_CONNECTING_IP']);
        $this->assertSame('203.0.113.10', (new Request('GET', '/', [], [], []))->ip());
    }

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
            'ip' => '79.32.10.20',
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
        $this->assertSame('79.32.10.20', $report['latest'][0]['ip']);
        $this->assertSame('it', $report['countries'][0]['key']);
        $this->assertSame(2, array_sum(array_map(static fn (array $row): int => (int) $row['total'], $report['countries'])));

        $svg = WorldMap::html(['it' => 4, 'us' => 1], 'it', '/admin/visite?periodo=30');
        $this->assertStringContainsString('paese=us', $svg);
        $this->assertStringContainsString('class="map-country is-on"', $svg);
        $this->assertStringNotContainsString('paese=it', $svg);
    }

    public function testVisitIpColumnIsAddedWithoutInventingOldAddresses(): void
    {
        $this->assertTrue(\App\Core\Database::columnExists('visits', 'ip'));
        \App\Core\Database::execute(
            'INSERT INTO visits (path, method, ip_hash, user_agent, referer, visited_at, country, browser, os, device)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            ['/vecchia', 'GET', 'hash-old', 'test', '', date('Y-m-d H:i:s'), 'it', 'chrome', 'windows', 'computer']
        );
        Visit::record([
            'path' => '/nuova',
            'method' => 'GET',
            'ip_hash' => 'hash-new',
            'ip' => '203.0.113.10',
            'user_agent' => 'test',
            'referer' => '',
            'visited_at' => date('Y-m-d H:i:s'),
            'country' => 'us',
            'browser' => 'firefox',
            'os' => 'linux',
            'device' => 'computer',
        ]);

        $old = \App\Core\Database::fetch('SELECT ip FROM visits WHERE path = ?', ['/vecchia']);
        $this->assertSame('', (string) ($old['ip'] ?? ''));
        $filters = Visit::filtersFrom(new Request('GET', '/admin/visite', ['periodo' => 'tutto'], [], []));
        $report = Visit::report($filters);
        $byPath = [];
        foreach ($report['latest'] as $row) {
            $byPath[(string) $row['path']] = (string) ($row['ip'] ?? '');
        }
        $this->assertSame('', $byPath['/vecchia']);
        $this->assertSame('203.0.113.10', $byPath['/nuova']);

        $view = (string) file_get_contents(dirname(__DIR__) . '/views/admin/visits.php');
        $this->assertStringContainsString('<th>IP</th>', $view);
        $this->assertStringContainsString("\$ip !== '' ? \$ip : '—'", $view);
        $public = (string) file_get_contents(dirname(__DIR__) . '/views/public/home.php');
        $this->assertStringNotContainsString('$row[\'ip\']', $public);
        $this->assertStringNotContainsString('<th>IP</th>', $public);
    }
}
