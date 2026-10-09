<?php

declare(strict_types=1);

namespace App\Core;

final class UserAgent
{
    /** @var array<string, string> */
    public const BROWSERS = [
        'chrome' => 'Chrome',
        'edge' => 'Edge',
        'firefox' => 'Firefox',
        'safari' => 'Safari',
        'opera' => 'Opera',
        'samsung' => 'Samsung Internet',
        'bot' => 'Bot',
        'other' => 'Altro',
    ];

    /** @var array<string, string> */
    public const SYSTEMS = [
        'windows' => 'Windows',
        'macos' => 'macOS',
        'ios' => 'iOS',
        'android' => 'Android',
        'linux' => 'Linux',
        'chromeos' => 'ChromeOS',
        'other' => 'Altro',
    ];

    /** @var array<string, string> */
    public const DEVICES = [
        'computer' => 'Computer',
        'phone' => 'Telefono',
        'tablet' => 'Tablet',
        'other' => 'Altro',
    ];

    /** @return array{browser:string,os:string,device:string} */
    public static function parse(string $ua): array
    {
        $ua = trim($ua);
        $browser = 'other';
        $os = 'other';
        $device = 'computer';
        if ($ua === '') {
            return ['browser' => $browser, 'os' => $os, 'device' => 'other'];
        }
        if (preg_match('/bot|crawl|spider|slurp|preview/i', $ua)) {
            $browser = 'bot';
            $device = 'other';
        } elseif (preg_match('/Edg\//', $ua)) {
            $browser = 'edge';
        } elseif (preg_match('/OPR\/|Opera/', $ua)) {
            $browser = 'opera';
        } elseif (str_contains($ua, 'SamsungBrowser')) {
            $browser = 'samsung';
        } elseif (preg_match('/Chrome\/|CriOS/', $ua)) {
            $browser = 'chrome';
        } elseif (preg_match('/Firefox\/|FxiOS/', $ua)) {
            $browser = 'firefox';
        } elseif (str_contains($ua, 'Safari')) {
            $browser = 'safari';
        }

        if (str_contains($ua, 'Android')) {
            $os = 'android';
        } elseif (preg_match('/iPhone|iPad|iPod/', $ua)) {
            $os = 'ios';
        } elseif (str_contains($ua, 'Windows')) {
            $os = 'windows';
        } elseif (preg_match('/Mac OS X|Macintosh/', $ua)) {
            $os = 'macos';
        } elseif (str_contains($ua, 'CrOS')) {
            $os = 'chromeos';
        } elseif (str_contains($ua, 'Linux')) {
            $os = 'linux';
        }

        if (preg_match('/iPad|Tablet/i', $ua) || ($os === 'android' && !str_contains($ua, 'Mobile'))) {
            $device = 'tablet';
        } elseif (preg_match('/Mobile|iPhone|iPod/i', $ua)) {
            $device = 'phone';
        } elseif ($browser === 'bot') {
            $device = 'other';
        }

        return ['browser' => $browser, 'os' => $os, 'device' => $device];
    }

    public static function browser(string $key): string
    {
        return self::BROWSERS[$key] ?? 'Altro';
    }

    public static function system(string $key): string
    {
        return self::SYSTEMS[$key] ?? 'Altro';
    }

    public static function device(string $key): string
    {
        return self::DEVICES[$key] ?? 'Altro';
    }
}
