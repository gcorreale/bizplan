<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Consent;
use App\Core\GeoIp;
use App\Core\Request;
use App\Core\Settings;
use App\Core\UserAgent;
use App\Models\Visit;

final class VisitLogger
{
    public static function handle(Request $request): void
    {
        if (Settings::get('analytics_enabled', '1') !== '1') {
            return;
        }
        if (!Consent::allows('analytics')) {
            return;
        }
        if ($request->isAsset()) {
            return;
        }
        $path = $request->path();
        if (str_starts_with($path, '/admin') || str_starts_with($path, '/app')) {
            return;
        }
        $user = Auth::user();
        $agent = UserAgent::parse($request->userAgent());
        $ip = substr($request->ip(), 0, 45);
        Visit::record([
            'path' => substr($path, 0, 255),
            'method' => $request->method(),
            'ip_hash' => hash('sha256', $request->ip() . ($_ENV['APP_KEY'] ?? 'fp')),
            'ip' => $ip,
            'user_agent' => $request->userAgent(),
            'referer' => $request->referer(),
            'user_id' => $user['id'] ?? null,
            'visited_at' => date('Y-m-d H:i:s'),
            'country' => GeoIp::country($request->ip()),
            'browser' => $agent['browser'],
            'os' => $agent['os'],
            'device' => $agent['device'],
        ]);
    }
}
