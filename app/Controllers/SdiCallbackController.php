<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\Sdi\SdiService;

final class SdiCallbackController
{
    public function handle(Request $request): void
    {
        $raw = (string) file_get_contents('php://input');
        $payload = json_decode($raw, true);
        if (!is_array($payload)) {
            $payload = $request->all();
        }
        $auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        $result = SdiService::handleCallback($auth, $payload);
        Response::json(['ok' => $result['ok'], 'message' => $result['message']], $result['status']);
    }
}
