<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\User;
use App\Services\Onboarding;

final class UserController
{
    public function index(Request $request): void
    {
        View::render('admin.users', [
            'title' => 'Utenti',
            'users' => User::all(),
        ], 'admin');
    }

    public function create(Request $request): void
    {
        View::render('admin.user-form', [
            'title' => 'Nuovo utente',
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
        Session::flash('success', (int) $user['status'] === 1 ? 'Utente disattivato.' : 'Utente riattivato.');
        Response::redirect('/admin/utenti');
    }

    public function store(Request $request): void
    {
        $errors = Validator::validate($request->all(), [
            'name' => 'required|min:2|max:80',
            'email' => 'required|email|max:190',
            'password' => 'required|min:10|confirmed',
        ]);
        $email = strtolower($request->string('email'));
        if (User::findByEmail($email)) {
            $errors['email'] = 'Questa email è già registrata.';
        }
        if ($errors !== []) {
            Validator::fail($request, $errors);
        }
        $id = User::create([
            'name' => $request->string('name'),
            'email' => $email,
            'password' => Auth::hash((string) $request->input('password')),
            'status' => 1,
        ]);
        Onboarding::seedUser($id);
        Session::flash('success', 'Utente creato. Può accedere con l\'email e la password che hai impostato.');
        Response::redirect('/admin/utenti');
    }
}
