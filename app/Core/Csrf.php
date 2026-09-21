<?php

declare(strict_types=1);

namespace App\Core;

final class Csrf
{
    public static function token(): string
    {
        $token = Session::get('_csrf');
        if (!is_string($token) || strlen($token) < 32) {
            $token = bin2hex(random_bytes(32));
            Session::set('_csrf', $token);
        }
        return $token;
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . View::e(self::token()) . '">';
    }

    public static function verify(Request $request): void
    {
        if (!$request->isPost()) {
            return;
        }
        $token = (string) $request->input('_csrf', '');
        $session = Session::get('_csrf', '');
        if (!is_string($session) || $session === '' || !hash_equals($session, $token)) {
            Response::abort(403, 'Token di sicurezza non valido. Ricarica la pagina e riprova.');
        }
    }
}
