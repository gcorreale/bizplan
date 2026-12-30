<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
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
        if ((int) ($user['must_change_password'] ?? 0) === 1 && $request->path() !== '/app/profilo') {
            Session::flash('error', 'Prima di continuare scegli una nuova password.');
            Response::redirect('/app/profilo');
        }
        if (Settings::get('force_2fa') === '1' && empty($user['twofa_enabled']) && !str_starts_with($request->path(), '/app/sicurezza')) {
            Response::redirect('/app/sicurezza');
        }
        $module = module_for_path($request->path());
        if ($module === null) {
            foreach (['/app/preventivi', '/app/ordini', '/app/fatture-fornitori', '/app/fatture', '/app/ddt', '/app/commesse', '/app/avvenimenti', '/app/rapportini', '/app/scadenze', '/app/movimenti', '/app/salvadanaio', '/app/schede-contabili', '/app/magazzino'] as $prefix) {
                if ($request->path() === $prefix || str_starts_with($request->path(), $prefix . '/')) {
                    $module = module_for_path($prefix);
                    break;
                }
            }
        }
        if ($module !== null && !module_enabled($user, $module)) {
            if (!\App\Services\Subscription::moduleAllowed($user, $module)) {
                Session::flash('error', 'Questo modulo non è incluso nel tuo piano. Vedi i piani su /prezzi.');
            } else {
                Session::flash('error', 'Questo modulo è disattivato nel tuo profilo.');
            }
            Response::redirect('/app');
        }
    }
}
