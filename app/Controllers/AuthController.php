<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Env;
use App\Core\Mailer;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Settings;
use App\Core\Totp;
use App\Core\Validator;
use App\Core\View;
use App\Models\Admin;
use App\Models\Survey;
use App\Models\User;
use App\Services\Onboarding;

final class AuthController
{
    public function showLogin(Request $request): void
    {
        View::render('auth.login', ['title' => 'Accedi'], 'auth');
    }

    public function login(Request $request): void
    {
        $email = strtolower($request->string('email'));
        $this->guardLogin($request, 'user', $email);
        $password = (string) $request->input('password', '');
        $user = User::findByLogin($email);
        if ($user === null || !Auth::verify($password, (string) $user['password']) || (int) $user['status'] !== 1) {
            $this->failLogin($request, 'user', $email);
        }
        if ((int) $user['twofa_enabled'] === 1) {
            Session::regenerate();
            Session::set('user_2fa_pending', (int) $user['id']);
            Response::redirect('/login/2fa');
        }
        $this->completeUserLogin($user, $request);
    }

    public function showTwoFactor(Request $request): void
    {
        if (!Session::get('user_2fa_pending')) {
            Response::redirect('/login');
        }
        View::render('auth.twofactor', ['title' => 'Verifica in due passaggi'], 'auth');
    }

    public function verifyTwoFactor(Request $request): void
    {
        $pending = (int) Session::get('user_2fa_pending', 0);
        if ($pending < 1) {
            Response::redirect('/login');
        }
        $user = User::find($pending);
        if ($user === null) {
            Response::redirect('/login');
        }
        $this->guardTwoFactor($request, 'user', $pending);
        $code = $request->string('code');
        $ok = Totp::verify((string) $user['twofa_secret'], $code);
        if (!$ok) {
            $ok = $this->consumeBackup($user, $code, false);
        }
        if (!$ok) {
            Session::flash('error', 'Codice non valido.');
            Response::redirect('/login/2fa');
        }
        $this->clearTwoFactor('user', $pending, $request);
        Session::forget('user_2fa_pending');
        $this->completeUserLogin($user, $request);
    }

    public function showRegister(Request $request): void
    {
        if (Settings::get('registration_open', '1') !== '1') {
            Session::flash('error', 'Le registrazioni sono momentaneamente chiuse.');
            Response::redirect('/login');
        }
        View::render('auth.register', [
            'title' => 'Registrati',
            'survey' => Survey::forPlacement('register'),
        ], 'auth');
    }

    public function register(Request $request): void
    {
        if (Settings::get('registration_open', '1') !== '1') {
            Response::abort(403, 'Registrazioni chiuse.');
        }
        if ($request->string('website') !== '') {
            Response::redirect('/register');
        }
        if (RateLimiter::tooMany('register:' . $request->ip(), 8, 3600)) {
            Response::abort(429, 'Troppe registrazioni da questo indirizzo.');
        }
        $errors = Validator::validate($request->all(), [
            'name' => 'required|min:2|max:80',
            'email' => 'required|email|max:190',
            'password' => 'required|min:10|confirmed',
        ]);
        $survey = Survey::forPlacement('register');
        $answers = [];
        if ($survey !== null && $survey['questions'] !== []) {
            $answers = Survey::readAnswers($request, $survey['questions']);
            $errors = array_merge($errors, Survey::validateAnswers($survey, $answers));
        }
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
            'newsletter_opt_in' => $request->bool('newsletter') ? 1 : 0,
            'newsletter_opt_in_at' => $request->bool('newsletter') ? date('Y-m-d H:i:s') : null,
            'subscription_status' => \App\Services\Subscription::STATUS_NONE,
        ]);
        Onboarding::seedUser($id);
        \App\Services\Subscription::startTrial($id);
        if ($survey !== null && $answers !== []) {
            Survey::storeResponse((int) $survey['id'], $id, $answers);
        }
        $user = User::find($id);
        $this->completeUserLogin($user, $request);
    }

    public function logout(Request $request): void
    {
        Auth::logoutUser();
        Session::flash('success', 'Sei uscito dall\'account.');
        Response::redirect('/');
    }

    public function showForgot(Request $request): void
    {
        View::render('auth.forgot', ['title' => 'Recupera password'], 'auth');
    }

    public function sendForgot(Request $request): void
    {
        if (RateLimiter::tooMany('reset:' . $request->ip(), 5, 3600)) {
            Session::flash('error', 'Troppe richieste. Riprova più tardi.');
            Response::redirect('/password-dimenticata');
        }
        $email = strtolower($request->string('email'));
        $user = filter_var($email, FILTER_VALIDATE_EMAIL) ? User::findByEmail($email) : null;
        if ($user !== null && (int) $user['status'] === 1) {
            $token = bin2hex(random_bytes(32));
            $hash = hash('sha256', $token);
            $expires = date('Y-m-d H:i:s', time() + 3600);
            Database::execute('DELETE FROM password_resets WHERE email = ?', [$email]);
            Database::insert(
                'INSERT INTO password_resets (email, token_hash, expires_at) VALUES (?, ?, ?)',
                [$email, $hash, $expires]
            );
            $link = rtrim((string) Env::get('APP_URL', ''), '/') . '/password/reimposta?token=' . $token;
            $sent = Mailer::send(
                $email,
                'Reimposta la password',
                '<p>Hai chiesto di reimpostare la password di FamilyPlan.</p><p><a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">Scegli una nuova password</a></p><p>Il link scade tra un\'ora. Se non hai fatto tu la richiesta, ignora questo messaggio.</p>'
            );
            if (!$sent) {
                Database::execute('DELETE FROM password_resets WHERE email = ?', [$email]);
                Session::flash('error', 'Non è stato possibile inviare l\'email. Riprova tra qualche minuto.');
                Response::redirect('/password-dimenticata');
            }
        }
        Session::flash('success', 'Se l\'email è registrata, ti abbiamo inviato il link per reimpostare la password.');
        Response::redirect('/login');
    }

    public function showReset(Request $request): void
    {
        $token = $request->string('token');
        if ($this->resetRow($token) === null) {
            Session::flash('error', 'Il link non è valido oppure è scaduto.');
            Response::redirect('/password-dimenticata');
        }
        View::render('auth.reset', ['title' => 'Nuova password', 'token' => $token], 'auth');
    }

    public function resetPassword(Request $request): void
    {
        $token = $request->string('token');
        $row = $this->resetRow($token);
        if ($row === null) {
            Session::flash('error', 'Il link non è valido oppure è scaduto.');
            Response::redirect('/password-dimenticata');
        }
        $errors = Validator::validate($request->all(), [
            'password' => 'required|min:10|confirmed',
        ]);
        if ($errors !== []) {
            Validator::fail($request, $errors);
        }
        $deleted = Database::execute('DELETE FROM password_resets WHERE id = ?', [(int) $row['id']]);
        if ($deleted < 1) {
            Session::flash('error', 'Il link non è valido oppure è scaduto.');
            Response::redirect('/password-dimenticata');
        }
        $user = User::findByEmail((string) $row['email']);
        if ($user !== null) {
            User::updateById((int) $user['id'], [
                'password' => Auth::hash((string) $request->input('password')),
                'must_change_password' => 0,
            ]);
        }
        Session::flash('success', 'Password aggiornata. Ora puoi accedere.');
        Response::redirect('/login');
    }

    public function showAdminLogin(Request $request): void
    {
        if (Auth::admin()) {
            Response::redirect('/admin');
        }
        View::render('auth.admin-login', ['title' => 'Accesso amministratore'], 'auth');
    }

    public function adminLogin(Request $request): void
    {
        $email = strtolower($request->string('email'));
        $this->guardLogin($request, 'admin', $email);
        $password = (string) $request->input('password', '');
        $admin = Admin::findByEmail($email);
        if ($admin === null || !Auth::verify($password, (string) $admin['password'])) {
            $this->failLogin($request, 'admin', $email);
        }
        if ((int) $admin['twofa_enabled'] === 1) {
            Session::regenerate();
            Session::set('admin_2fa_pending', (int) $admin['id']);
            Response::redirect('/admin/login/2fa');
        }
        $this->completeAdminLogin($admin, $request);
    }

    public function showAdminTwoFactor(Request $request): void
    {
        if (!Session::get('admin_2fa_pending')) {
            Response::redirect('/admin/login');
        }
        View::render('auth.admin-twofactor', ['title' => 'Verifica amministratore'], 'auth');
    }

    public function verifyAdminTwoFactor(Request $request): void
    {
        $pending = (int) Session::get('admin_2fa_pending', 0);
        $admin = Admin::find($pending);
        if ($admin === null) {
            Response::redirect('/admin/login');
        }
        $this->guardTwoFactor($request, 'admin', $pending);
        $code = $request->string('code');
        $ok = Totp::verify((string) $admin['twofa_secret'], $code) || $this->consumeBackup($admin, $code, true);
        if (!$ok) {
            Session::flash('error', 'Codice non valido.');
            Response::redirect('/admin/login/2fa');
        }
        $this->clearTwoFactor('admin', $pending, $request);
        Session::forget('admin_2fa_pending');
        $this->completeAdminLogin($admin, $request);
    }

    public function adminLogout(Request $request): void
    {
        Auth::logoutAdmin();
        Response::redirect('/admin/login');
    }

    private function completeUserLogin(array $user, Request $request): never
    {
        RateLimiter::clearLoginLock('user', [
            (string) ($user['email'] ?? ''),
            (string) ($user['username'] ?? ''),
        ], $request->ip(), (int) $user['id']);
        User::updateById((int) $user['id'], [
            'last_login_at' => date('Y-m-d H:i:s'),
            'last_login_ip' => $request->ip(),
        ]);
        $token = (string) Session::get('invite_token', '');
        Auth::loginUser($user);
        if ($token !== '' && (int) ($user['must_change_password'] ?? 0) !== 1) {
            Response::redirect('/app/famiglia/invito?token=' . rawurlencode($token));
        }
        Response::redirect('/app');
    }

    private function completeAdminLogin(array $admin, Request $request): never
    {
        RateLimiter::clearLoginLock('admin', [
            (string) ($admin['email'] ?? ''),
        ], $request->ip(), (int) $admin['id']);
        Admin::updateById((int) $admin['id'], [
            'last_login_at' => date('Y-m-d H:i:s'),
            'last_login_ip' => $request->ip(),
        ]);
        Auth::loginAdmin($admin);
        Response::redirect('/admin');
    }

    private function guardTwoFactor(Request $request, string $realm, int $pendingId): void
    {
        $userKey = '2fa:' . $realm . ':' . $pendingId;
        $ipKey = '2fa:' . $realm . ':ip:' . $request->ip();
        if (RateLimiter::tooMany($userKey, 5, 900) || RateLimiter::tooMany($ipKey, 20, 900)) {
            Session::forget($realm === 'admin' ? 'admin_2fa_pending' : 'user_2fa_pending');
            Session::flash('error', 'Troppi tentativi. Riprova tra qualche minuto.');
            Response::redirect($realm === 'admin' ? '/admin/login' : '/login');
        }
    }

    private function clearTwoFactor(string $realm, int $pendingId, Request $request): void
    {
        RateLimiter::clear('2fa:' . $realm . ':' . $pendingId);
        RateLimiter::clear('2fa:' . $realm . ':ip:' . $request->ip());
    }

    private function guardLogin(Request $request, string $realm, string $login = ''): void
    {
        $ipKey = 'login:' . $realm . ':' . $request->ip();
        $ident = strtolower(trim($login));
        $identKey = $ident !== '' ? 'login:' . $realm . ':ident:' . $ident : '';
        $maxAttempts = Env::int('LOGIN_MAX_ATTEMPTS', 5);
        $lockSeconds = Env::int('LOGIN_LOCKOUT_MINUTES', 15) * 60;

        $remaining = RateLimiter::remainingLock($ipKey);
        if ($identKey !== '') {
            $remaining = max($remaining, RateLimiter::remainingLock($identKey));
        }
        if ($remaining > 0) {
            Session::flash('error', 'Troppi tentativi. Riprova tra ' . (int) ceil($remaining / 60) . ' minuti.');
            Response::redirect($realm === 'admin' ? '/admin/login' : '/login');
        }

        $blocked = RateLimiter::tooMany($ipKey, $maxAttempts, 900);
        if ($identKey !== '') {
            $blocked = RateLimiter::tooMany($identKey, $maxAttempts, 900) || $blocked;
        }
        if ($blocked) {
            RateLimiter::lock($ipKey, $lockSeconds);
            if ($identKey !== '') {
                RateLimiter::lock($identKey, $lockSeconds, $request->ip());
            }
            Session::flash('error', 'Account temporaneamente bloccato per troppi tentativi.');
            Response::redirect($realm === 'admin' ? '/admin/login' : '/login');
        }
    }

    private function failLogin(Request $request, string $realm, string $email): never
    {
        usleep(random_int(150000, 400000));
        Session::flash('error', 'Credenziali non valide.');
        Session::flash('old', ['email' => $email]);
        Response::redirect($realm === 'admin' ? '/admin/login' : '/login');
    }

    private function consumeBackup(array $record, string $code, bool $isAdmin): bool
    {
        $codes = json_decode((string) ($record['twofa_backup'] ?? '[]'), true);
        if (!is_array($codes) || $codes === []) {
            return false;
        }
        foreach ($codes as $i => $hash) {
            if (is_string($hash) && Auth::verify(strtoupper(trim($code)), $hash)) {
                unset($codes[$i]);
                $payload = ['twofa_backup' => json_encode(array_values($codes), JSON_THROW_ON_ERROR)];
                if ($isAdmin) {
                    Admin::updateById((int) $record['id'], $payload);
                } else {
                    User::updateById((int) $record['id'], $payload);
                }
                return true;
            }
        }
        return false;
    }

    /** @return array<string, mixed>|null */
    private function resetRow(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        return Database::fetch(
            'SELECT * FROM password_resets WHERE token_hash = ? AND expires_at >= ? LIMIT 1',
            [hash('sha256', $token), date('Y-m-d H:i:s')]
        );
    }
}
