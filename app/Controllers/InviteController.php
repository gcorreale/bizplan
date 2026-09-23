<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

final class InviteController
{
    public function open(Request $request): void
    {
        $token = $request->string('token');
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            Session::flash('error', 'Invito non valido.');
            Response::redirect('/');
        }
        Session::set('invite_token', $token);
        if (Auth::user() === null) {
            Session::flash('success', 'Accedi con l\'account invitato per rispondere.');
            Response::redirect('/login');
        }
        Response::redirect('/app/famiglia/invito?token=' . $token);
    }
}
