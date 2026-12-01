<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\RateLimiter;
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
        $users = array_map(static function (array $user): array {
            $user['login_locked'] = RateLimiter::isLoginLocked(
                'user',
                [
                    (string) ($user['email'] ?? ''),
                    (string) ($user['username'] ?? ''),
                ],
                isset($user['last_login_ip']) ? (string) $user['last_login_ip'] : null
            );
            return $user;
        }, User::all());

        View::render('admin.users', [
            'title' => 'Utenti',
            'users' => $users,
        ], 'admin');
    }

    public function create(Request $request): void
    {
        View::render('admin.user-form', [
            'title' => 'Nuovo utente',
        ], 'admin');
    }

    public function edit(Request $request): void
    {
        $user = User::find((int) $request->param('id'));
        if ($user === null) {
            Response::abort(404);
        }
        View::render('admin.user-form', [
            'title' => 'Modifica utente',
            'user' => $user,
        ], 'admin');
    }

    public function update(Request $request): void
    {
        $user = User::find((int) $request->param('id'));
        if ($user === null) {
            Response::abort(404);
        }
        $password = (string) $request->input('password', '');
        $rules = [
            'name' => 'required|min:2|max:80',
            'email' => 'required|email|max:190',
        ];
        if (trim($password) !== '') {
            $rules['password'] = 'min:10|confirmed';
        }
        $errors = Validator::validate($request->all(), $rules);
        $email = strtolower($request->string('email'));
        $existing = User::findByEmail($email);
        if ($existing !== null && (int) $existing['id'] !== (int) $user['id']) {
            $errors['email'] = 'Questa email è già registrata.';
        }
        if ($errors !== []) {
            Validator::fail($request, $errors);
        }
        $fields = [
            'name' => $request->string('name'),
            'email' => $email,
        ];
        if (trim($password) !== '') {
            $fields['password'] = Auth::hash($password);
            $fields['must_change_password'] = 1;
        }
        User::updateById((int) $user['id'], $fields);
        Session::flash('success', trim($password) !== ''
            ? 'Utente aggiornato. Al prossimo accesso dovrà scegliere una nuova password.'
            : 'Utente aggiornato.');
        Response::redirect('/admin/utenti');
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

    public function destroy(Request $request): void
    {
        $id = (int) $request->param('id');
        $user = User::find($id);
        if ($user === null) {
            Response::abort(404);
        }
        try {
            User::deleteAccount($id);
        } catch (\RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect('/admin/utenti');
        } catch (\Throwable $exception) {
            Session::flash('error', 'Impossibile eliminare l\'utente: ' . $exception->getMessage());
            Response::redirect('/admin/utenti');
        }
        Session::flash('success', 'Utente eliminato definitivamente.');
        Response::redirect('/admin/utenti');
    }

    public function unlock(Request $request): void
    {
        $user = User::find((int) $request->param('id'));
        if ($user === null) {
            Response::abort(404);
        }
        RateLimiter::clearLoginLock(
            'user',
            [
                (string) ($user['email'] ?? ''),
                (string) ($user['username'] ?? ''),
            ],
            isset($user['last_login_ip']) ? (string) $user['last_login_ip'] : null,
            (int) $user['id']
        );
        Session::flash('success', 'Accesso sbloccato per ' . (string) $user['email'] . '.');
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
            'must_change_password' => 1,
        ]);
        Onboarding::seedUser($id);
        Session::flash('success', 'Utente creato. Al primo accesso dovrà scegliere una nuova password.');
        Response::redirect('/admin/utenti');
    }
}
