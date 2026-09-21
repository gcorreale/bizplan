<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Env;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;

final class RateLimitMiddleware
{
    public static function handle(Request $request): void
    {
        $ip = $request->ip();
        $max = Env::int('RATE_LIMIT_REQUESTS', 120);
        $window = Env::int('RATE_LIMIT_WINDOW', 60);

        if (RateLimiter::tooMany('ip:' . $ip, $max, $window)) {
            header('Retry-After: ' . $window);
            Response::abort(429);
        }

        if (RateLimiter::tooMany('global', 4000, 10)) {
            header('Retry-After: 10');
            Response::abort(429, 'Il servizio è temporaneamente saturo. Riprova tra pochi secondi.');
        }
    }
}
