<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Consent;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Settings;
use App\Core\View;

final class CookieController
{
    public function edit(Request $request): void
    {
        View::render('admin.cookies', [
            'title' => 'Cookie',
            'stats' => Consent::stats(),
        ], 'admin');
    }

    public function save(Request $request): void
    {
        Settings::putMany([
            'cookie_title' => $request->string('cookie_title', 'Cookie'),
            'cookie_text' => $request->string('cookie_text'),
            'cookie_analytics_text' => $request->string('cookie_analytics_text'),
            'cookie_profiling_text' => $request->string('cookie_profiling_text'),
        ]);
        Session::flash('success', 'Testi cookie aggiornati.');
        Response::redirect('/admin/cookie');
    }
}
