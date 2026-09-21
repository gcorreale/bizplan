<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\User;

final class UserController
{
    public function index(Request $request): void
    {
        View::render('admin.users', [
            'title' => 'Utenti',
            'users' => User::all(),
        ], 'admin');
    }

    public function toggle(Request $request): void
    {
        $user = User::find((int) $request->param('id'));
        if ($user === null) {
            Response::abort(404);
        }
        User::updateById((int) $user['id'], [
            'status' => (int) $user['status'] === 1 ? 0 : 1,
        ]);
        Session::flash('success', 'Stato utente aggiornato.');
        Response::redirect('/admin/utenti');
    }
}
