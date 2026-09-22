<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Consent;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;

final class CookieController
{
    public function show(Request $request): void
    {
        View::render('public.cookies', [
            'title' => 'Cookie',
        ], 'public');
    }

    public function save(Request $request): void
    {
        $mode = $request->string('mode');
        if ($mode === 'all') {
            $analytics = true;
            $profiling = true;
        } elseif ($mode === 'necessary') {
            $analytics = false;
            $profiling = false;
        } else {
            $analytics = $request->bool('analytics');
            $profiling = $request->bool('profiling');
        }
        Consent::store($analytics, $profiling);
        Session::flash('success', 'Preferenze cookie salvate.');
        $back = (string) ($_SERVER['HTTP_REFERER'] ?? '/');
        $host = parse_url($back, PHP_URL_HOST);
        $current = $_SERVER['HTTP_HOST'] ?? '';
        if (!is_string($host) || $host === '' || $host !== $current) {
            $back = '/cookie';
        }
        Response::redirect($back);
    }
}
