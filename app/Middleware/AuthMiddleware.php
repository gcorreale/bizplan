<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Core\Settings;

final class AuthMiddleware
{
    public static function handle(Request $request): void
    {
        Csrf::verify($request);
        $user = Auth::user();
        if ($user === null) {
            Response::redirect('/login');
        }
        if (Settings::get('force_2fa') === '1' && empty($user['twofa_enabled']) && !str_starts_with($request->path(), '/app/sicurezza')) {
            Response::redirect('/app/sicurezza');
        }
    }
}
