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
        $this->assertStringContainsString('role="tablist"', $view);
        $this->assertStringContainsString('Risultati per pagina', $view);
        $this->assertStringContainsString('name="pagina"', $view);
        $this->assertStringContainsString('name="sorgente"', $view);
        $this->assertStringContainsString('name="ip"', $view);
        $public = (string) file_get_contents(dirname(__DIR__) . '/views/public/home.php');
        $this->assertStringNotContainsString('$row[\'ip\']', $public);
        $this->assertStringNotContainsString('<th>IP</th>', $public);
    }

    public function testVisitorListFiltersAndPaginates(): void
    {
        for ($i = 1; $i <= 30; $i++) {
            Visit::record([
                'path' => $i <= 12 ? '/privacy' : '/',
                'method' => 'GET',
                'ip_hash' => 'hash-' . $i,
                'ip' => $i <= 12 ? '203.0.113.' . $i : '198.51.100.10',
                'user_agent' => 'test',
                'referer' => $i <= 5 ? 'https://www.google.com/search' : '',
                'visited_at' => date('Y-m-d H:i:s', time() - $i),
                'country' => $i <= 12 ? 'it' : 'us',
                'browser' => $i <= 12 ? 'chrome' : 'safari',
                'os' => 'windows',
                'device' => $i <= 12 ? 'computer' : 'phone',
            ]);
        }

        $filters = Visit::filtersFrom(new Request('GET', '/admin/visite', [
            'periodo' => 'tutto',
            'tab' => 'visitatori',
            'pagina' => 'privacy',
            'paese' => 'it',
            'browser' => 'chrome',
            'dispositivo' => 'computer',
            'sorgente' => 'google',
            'ip' => '203.0.113',
            'per_page' => '10',
            'page' => '1',
        ], [], []));
        $this->assertSame('visitatori', $filters['tab']);
        $this->assertSame('privacy', $filters['path']);
        $this->assertSame(10, $filters['per_page']);
        $defaults = Visit::filtersFrom(new Request('GET', '/admin/visite', ['periodo' => 'tutto'], [], []));
        $this->assertSame(25, $defaults['per_page']);
        $this->assertSame('riepilogo', $defaults['tab']);
        $report = Visit::report($filters);
        $this->assertSame(5, $report['latest_total']);
        $this->assertCount(5, $report['latest']);
        $this->assertSame('/privacy', $report['latest'][0]['path']);
        $this->assertSame(12, $report['visits']);

        $pageOne = Visit::report(Visit::filtersFrom(new Request('GET', '/admin/visite', [
            'periodo' => 'tutto',
            'tab' => 'visitatori',
            'per_page' => '10',
            'page' => '1',
        ], [], [])));
        $pageTwo = Visit::report(Visit::filtersFrom(new Request('GET', '/admin/visite', [
            'periodo' => 'tutto',
            'tab' => 'visitatori',
            'per_page' => '10',
            'page' => '2',
            'paese' => 'it',
        ], [], [])));
        $this->assertSame(30, $pageOne['latest_total']);
        $this->assertCount(10, $pageOne['latest']);
        $this->assertSame(3, $pageOne['total_pages']);
        $this->assertSame(12, $pageTwo['latest_total']);
        $this->assertCount(2, $pageTwo['latest']);
        $this->assertSame(2, $pageTwo['page']);

        $direct = Visit::report(Visit::filtersFrom(new Request('GET', '/admin/visite', [
            'periodo' => 'tutto',
            'sorgente' => 'Diretto',
            'per_page' => '50',
        ], [], [])));
        $this->assertSame(25, $direct['latest_total']);
    }
}
