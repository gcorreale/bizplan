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
use App\Models\AccountProfile;
use App\Models\Household;
use App\Models\User;
use App\Services\Onboarding;
use App\Services\Subscription;
use App\Services\StorageQuota;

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
        $tipo = $request->string('tipo', 'tutti');
        if (!in_array($tipo, ['tutti', 'principali', 'sotto'], true)) {
            $tipo = 'tutti';
        }
        $perPage = normalize_per_page($request->input('per_page', 25));
        $page = max(1, $request->int('page', 1));

        $profiles = AccountProfile::optionsMap(false);

        $users = array_map(static function (array $user) use ($profiles): array {
            $user['login_locked'] = RateLimiter::isLoginLocked(
                'user',
                [
                    (string) ($user['email'] ?? ''),
                    (string) ($user['username'] ?? ''),
                ],
                isset($user['last_login_ip']) ? (string) $user['last_login_ip'] : null
            );
            $info = Household::adminHierarchyInfo((int) $user['id']);
            $user['is_main'] = (bool) ($info['is_owner'] ?? true);
            $user['owner_name'] = (string) ($info['owner_name'] ?? '');
            $user['owner_id'] = (int) ($info['owner_id'] ?? $user['id']);
            $user['dependents'] = (int) ($info['dependents'] ?? 0);
            $user['storage_used'] = StorageQuota::usedBytes((int) $user['id']);
            $user['storage_quota'] = StorageQuota::quotaBytes((int) $user['id']);
            $pid = (int) ($user['account_profile_id'] ?? 0);
            $user['profile_name'] = $pid > 0 ? (string) ($profiles[$pid] ?? 'Profilo #' . $pid) : '';
            $status = trim((string) ($user['subscription_status'] ?? ''));
            if ($status === '') {
                $status = Subscription::STATUS_ACTIVE;
            }
            $user['subscription_status'] = $status;
            $user['subscription_label'] = Subscription::statusLabel($status);
            $user['trial_ends_at'] = (string) ($user['trial_ends_at'] ?? '');
            $user['subscription_ends_at'] = (string) ($user['subscription_ends_at'] ?? '');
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
        if ($tipo === 'principali') {
            $users = array_values(array_filter($users, static fn (array $u): bool => !empty($u['is_main'])));
        } elseif ($tipo === 'sotto') {
            $users = array_values(array_filter($users, static fn (array $u): bool => empty($u['is_main'])));
        }

        $mainOwners = array_values(array_filter(
            $users,
            static fn (array $u): bool => !empty($u['is_main'])
        ));
        usort(
            $mainOwners,
            static fn (array $a, array $b): int => strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''))
        );
        $users = self::treeOrder($users);

        [$pageUsers, $page, $totalPages, $totalRows] = paginate_slice($users, $page, $perPage);

        View::render('admin.users', [
            'title' => 'Utenti',
            'users' => $pageUsers,
            'mainOwners' => $mainOwners,
            'filters' => [
                'q' => $q,
                'stato' => $stato,
                'twofa' => $twofa,
                'blocco' => $blocco,
                'tipo' => $tipo,
                'per_page' => $perPage,
            ],
            'page' => $page,
            'totalPages' => $totalPages,
            'totalRows' => $totalRows,
        ], 'admin');
    }

    /**
     * @param list<array<string, mixed>> $users
     * @return list<array<string, mixed>>
     */
    private static function treeOrder(array $users): array
    {
        $byId = [];
        foreach ($users as $user) {
            $byId[(int) $user['id']] = $user;
        }
        $children = [];
        $roots = [];
        foreach ($users as $user) {
            $id = (int) $user['id'];
            if (!empty($user['is_main'])) {
                $roots[] = $id;
                continue;
            }
            $ownerId = (int) ($user['owner_id'] ?? 0);
            if ($ownerId > 0 && isset($byId[$ownerId])) {
                $children[$ownerId][] = $id;
            } else {
                $roots[] = $id;
            }
        }
        $roots = array_values(array_unique($roots));
        usort(
            $roots,
            static function (int $a, int $b) use ($byId): int {
                $aMain = !empty($byId[$a]['is_main']) ? 0 : 1;
                $bMain = !empty($byId[$b]['is_main']) ? 0 : 1;
                if ($aMain !== $bMain) {
                    return $aMain <=> $bMain;
                }

                return strcasecmp((string) ($byId[$a]['name'] ?? ''), (string) ($byId[$b]['name'] ?? ''));
            }
        );
        $out = [];
        $placed = [];
        foreach ($roots as $rootId) {
            if (!isset($byId[$rootId]) || isset($placed[$rootId])) {
                continue;
            }
            $root = $byId[$rootId];
            $isRootMain = !empty($root['is_main']);
            $root['tree_depth'] = $isRootMain ? 0 : 1;
            $root['tree_prefix'] = $isRootMain ? '' : '|- ';
            $out[] = $root;
            $placed[$rootId] = true;
            $kids = $children[$rootId] ?? [];
            usort(
                $kids,
                static fn (int $a, int $b): int => strcasecmp(
                    (string) ($byId[$a]['name'] ?? ''),
                    (string) ($byId[$b]['name'] ?? '')
                )
            );
            foreach ($kids as $kidId) {
                if (!isset($byId[$kidId]) || isset($placed[$kidId])) {
                    continue;
                }
                $kid = $byId[$kidId];
                $kid['tree_depth'] = 1;
                $kid['tree_prefix'] = '|- ';
                $out[] = $kid;
                $placed[$kidId] = true;
            }
        }
        foreach ($users as $user) {
            $id = (int) $user['id'];
            if (isset($placed[$id])) {
                continue;
            }
            $user['tree_depth'] = empty($user['is_main']) ? 1 : 0;
            $user['tree_prefix'] = empty($user['is_main']) ? '|- ' : '';
            $out[] = $user;
        }

        return $out;
    }

    public function move(Request $request): void
    {
        $user = User::find((int) $request->param('id'));
        if ($user === null) {
            Response::abort(404);
        }
        $ownerId = (int) $request->input('owner_id', 0);
        try {
            Household::adminReassign((int) $user['id'], $ownerId);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/admin/utenti');
        }
        Session::flash(
            'success',
            $ownerId > 0
                ? 'Utente spostato sotto il principale selezionato.'
                : 'Utente reso principale (referente della propria azienda).'
        );
        Response::redirect('/admin/utenti');
    }

    public function create(Request $request): void
    {
        View::render('admin.user-form', [
            'title' => 'Nuovo utente',
            'profiles' => AccountProfile::listed(true),
            'hierarchy' => null,
            'storageUsed' => 0,
            'storageQuota' => StorageQuota::DEFAULT_BYTES,
        ], 'admin');
    }

    public function edit(Request $request): void
    {
        $user = User::find((int) $request->param('id'));
        if ($user === null) {
            Response::abort(404);
        }
        $uid = (int) $user['id'];
        View::render('admin.user-form', [
            'title' => 'Modifica utente',
            'user' => $user,
            'profiles' => AccountProfile::listed(false),
            'hierarchy' => Household::adminHierarchyInfo($uid),
            'storageUsed' => StorageQuota::usedBytes($uid),
            'storageQuota' => StorageQuota::quotaBytes($uid),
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
            'storage_quota_bytes' => StorageQuota::parseMb($request->input('storage_quota_mb', 200), 200),
        ];
        if (trim($password) !== '') {
            $fields['password'] = Auth::hash($password);
            $fields['must_change_password'] = 1;
        }
        $isMain = (bool) (Household::adminHierarchyInfo((int) $user['id'])['is_owner'] ?? true);
        if ($isMain) {
            $profileRaw = trim($request->string('account_profile_id'));
            $profileId = $profileRaw === '' ? null : (int) $profileRaw;
            $fields['account_profile_id'] = $profileId;
            $subStatus = trim($request->string('subscription_status', Subscription::STATUS_ACTIVE));
            if (!in_array($subStatus, Subscription::statuses(), true)) {
                $subStatus = Subscription::STATUS_ACTIVE;
            }
            $fields['subscription_status'] = $subStatus;
            $trialEnds = trim($request->string('trial_ends_at'));
            $fields['trial_ends_at'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $trialEnds) === 1 ? $trialEnds : null;
            $subEnds = trim($request->string('subscription_ends_at'));
            $fields['subscription_ends_at'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $subEnds) === 1 ? $subEnds : null;
        }
        User::updateById((int) $user['id'], $fields);

        Session::flash('success', trim($password) !== ''
            ? 'Utente aggiornato. Al prossimo accesso dovrà scegliere una nuova password.'
            : 'Utente aggiornato.');
        Response::redirect('/admin/utenti');
    }

    public function extendTrial(Request $request): void
    {
        $user = User::find((int) $request->param('id'));
        if ($user === null) {
            Response::abort(404);
        }
        if (!Household::isOwner((int) $user['id'])) {
            Session::flash('error', 'La prova si gestisce sull’utente principale.');
            Response::redirect('/admin/utenti/' . (int) $user['id']);
        }
        $days = max(1, min(365, (int) $request->input('trial_days', 14)));
        Subscription::extendTrial((int) $user['id'], $days);
        Session::flash('success', 'Prova prolungata di ' . $days . ' giorni.');
        Response::redirect('/admin/utenti/' . (int) $user['id']);
    }

    public function activatePlan(Request $request): void
    {
        $user = User::find((int) $request->param('id'));
        if ($user === null) {
            Response::abort(404);
        }
        if (!Household::isOwner((int) $user['id'])) {
            Session::flash('error', 'Il piano si attiva sull’utente principale.');
            Response::redirect('/admin/utenti/' . (int) $user['id']);
        }
        $profileId = (int) $request->input('account_profile_id', 0);
        $ends = trim($request->string('subscription_ends_at'));
        $endsAt = preg_match('/^\d{4}-\d{2}-\d{2}$/', $ends) === 1 ? $ends : null;
        try {
            Subscription::activatePlan((int) $user['id'], $profileId, $endsAt);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/admin/utenti/' . (int) $user['id']);
        }
        Session::flash('success', 'Piano attivato manualmente.');
        Response::redirect('/admin/utenti/' . (int) $user['id']);
    }

    public function toggle(Request $request): void
    {
        $user = User::find((int) $request->param('id'));
        if ($user === null) {
            Response::abort(404);
        }
        $next = (int) $user['status'] === 1 ? 0 : 1;
        User::setStatusWithDependents((int) $user['id'], $next);
        $msg = $next === 0 ? 'Utente disattivato.' : 'Utente riattivato.';
        if (Household::isOwner((int) $user['id'])) {
            $msg = $next === 0
                ? 'Utente principale disattivato: disattivate anche le utenze sotto di lui.'
                : 'Utente principale riattivato: riattivate anche le utenze sotto di lui.';
        }
        Session::flash('success', $msg);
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
                    User::setStatusWithDependents($id, 1);
                } elseif ($azione === 'disattiva') {
                    User::setStatusWithDependents($id, 0);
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
        $quota = StorageQuota::parseMb($request->input('storage_quota_mb', 200), 200);
        $profileRaw = trim($request->string('account_profile_id'));
        $profileId = $profileRaw !== '' ? (int) $profileRaw : null;
        $id = User::create([
            'name' => $request->string('name'),
            'email' => $email,
            'password' => Auth::hash((string) $request->input('password')),
            'status' => 1,
            'must_change_password' => 1,
            'storage_quota_bytes' => $quota,
            'account_profile_id' => $profileId,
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
