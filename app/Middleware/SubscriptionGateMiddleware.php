<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\Subscription;

/**
 * Se prova/abbonamento scaduti: GET ok, scritture bloccate tranne profilo/pagamento.
 */
final class SubscriptionGateMiddleware
{
    public static function handle(Request $request): void
    {
        $user = Auth::user();
        if ($user === null) {
            return;
        }
        $uid = (int) ($user['id'] ?? 0);
        if ($uid < 1 || !Subscription::isReadOnly($uid)) {
            return;
        }
        $method = strtoupper($request->method());
        if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }
        $path = $request->path();
        if (self::writeAllowed($path)) {
            return;
        }
        $msg = 'La prova è terminata: scegli un piano per continuare.';
        $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
        $isAjax = str_contains($accept, 'application/json')
            || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
            || str_starts_with($path, '/app/assistente');
        if ($isAjax) {
            Response::json(['ok' => false, 'error' => $msg, 'readonly' => true, 'upgrade' => '/prezzi'], 402);
        }
        Session::flash('error', $msg);
        Response::redirect('/prezzi');
    }

    private static function writeAllowed(string $path): bool
    {
        if ($path === '/logout') {
            return true;
        }
        if ($path === '/app/profilo' || str_starts_with($path, '/app/profilo/')) {
            return true;
        }
        if ($path === '/app/sicurezza' || str_starts_with($path, '/app/sicurezza/')) {
            return true;
        }
        if ($path === '/app/menu' || str_starts_with($path, '/app/menu/')) {
            return true;
        }
        if ($path === '/prezzi' || str_starts_with($path, '/prezzi/')) {
            return true;
        }

        return false;
    }
}
