<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;

final class AdminMiddleware
{
    public static function handle(Request $request): void
    {
        Csrf::verify($request);
        if (Auth::admin() === null) {
            Response::redirect('/admin/login');
        }
    }
}
