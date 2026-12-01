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
        $q = mb_substr($request->string('q'), 0, 120);
        $stato = $request->string('stato', 'tutti');
        if (!in_array($stato, ['tutti', 'attivi', 'disattivi'], true)) {
            $stato = 'tutti';
        }
        $twofa = $request->string('twofa', 'tutti');
        if (!in_array($twofa, ['tutti', 'si', 'no'], true)) {
            $twofa = 'tutti';
        }
        $blocco = $request->string('blocco', 'tutti');
        if (!in_array($blocco, ['tutti', 'bloccati', 'liberi'], true)) {
            $blocco = 'tutti';
        }
        $perPage = normalize_per_page($request->input('per_page', 25));
        $page = max(1, $request->int('page', 1));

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
        }, User::filtered([
            'q' => $q,
            'stato' => $stato === 'tutti' ? '' : $stato,
            'twofa' => $twofa === 'tutti' ? '' : $twofa,
        ]));

        if ($blocco === 'bloccati') {
            $users = array_values(array_filter($users, static fn (array $u): bool => !empty($u['login_locked'])));
        } elseif ($blocco === 'liberi') {
            $users = array_values(array_filter($users, static fn (array $u): bool => empty($u['login_locked'])));
        }

        [$pageUsers, $page, $totalPages, $totalRows] = paginate_slice($users, $page, $perPage);

        View::render('admin.users', [
            'title' => 'Utenti',
            'users' => $pageUsers,
            'filters' => [
                'q' => $q,
                'stato' => $stato,
                'twofa' => $twofa,
                'blocco' => $blocco,
                'per_page' => $perPage,
            ],
            'page' => $page,
            'totalPages' => $totalPages,
            'totalRows' => $totalRows,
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
        $this->clearLock($user);
        Session::flash('success', 'Accesso sbloccato per ' . (string) $user['email'] . '.');
        Response::redirect('/admin/utenti');
    }

    public function bulk(Request $request): void
    {
        $azione = $request->string('azione');
        $ids = $request->input('ids', []);
        if (!is_array($ids)) {
            $ids = [];
        }
        $ids = array_values(array_unique(array_filter(array_map(
            static fn ($v): int => (int) $v,
            $ids
        ), static fn (int $id): bool => $id > 0)));

        if ($ids === []) {
            Session::flash('error', 'Seleziona almeno un utente.');
            Response::redirect('/admin/utenti');
        }
        if (!in_array($azione, ['attiva', 'disattiva', 'sblocca', 'elimina'], true)) {
            Session::flash('error', 'Azione non valida.');
            Response::redirect('/admin/utenti');
        }

        $done = 0;
        $errors = 0;
        foreach ($ids as $id) {
            $user = User::find($id);
            if ($user === null) {
                $errors++;
                continue;
            }
            try {
                if ($azione === 'attiva') {
                    User::updateById($id, ['status' => 1]);
                } elseif ($azione === 'disattiva') {
                    User::updateById($id, ['status' => 0]);
                } elseif ($azione === 'sblocca') {
                    $this->clearLock($user);
                } else {
                    User::deleteAccount($id);
                }
                $done++;
            } catch (\Throwable) {
                $errors++;
            }
        }

        if ($done === 0) {
            Session::flash('error', 'Nessuna operazione completata' . ($errors > 0 ? ' (' . $errors . ' errori).' : '.'));
        } elseif ($errors > 0) {
            Session::flash('success', $done . ' utenti aggiornati, ' . $errors . ' non riusciti.');
        } else {
            $labels = [
                'attiva' => 'riattivati',
                'disattiva' => 'disattivati',
                'sblocca' => 'sbloccati',
                'elimina' => 'eliminati',
            ];
            Session::flash('success', $done . ' utenti ' . ($labels[$azione] ?? 'aggiornati') . '.');
        }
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

    /** @param array<string, mixed> $user */
    private function clearLock(array $user): void
    {
        RateLimiter::clearLoginLock(
            'user',
            [
                (string) ($user['email'] ?? ''),
                (string) ($user['username'] ?? ''),
            ],
            isset($user['last_login_ip']) ? (string) $user['last_login_ip'] : null,
            (int) $user['id']
        );
    }
}
