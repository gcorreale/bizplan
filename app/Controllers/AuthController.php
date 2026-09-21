<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Env;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Settings;
use App\Core\Totp;
use App\Core\Validator;
use App\Core\View;
use App\Models\Admin;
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
        $this->guardLogin($request, 'user');
        $email = strtolower($request->string('email'));
        $password = (string) $request->input('password', '');
        $user = User::findByEmail($email);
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
        $code = $request->string('code');
        $ok = Totp::verify((string) $user['twofa_secret'], $code);
        if (!$ok) {
            $ok = $this->consumeBackup($user, $code, false);
        }
        if (!$ok) {
            Session::flash('error', 'Codice non valido.');
            Response::redirect('/login/2fa');
        }
        Session::forget('user_2fa_pending');
        $this->completeUserLogin($user, $request);
    }

    public function showRegister(Request $request): void
    {
        if (Settings::get('registration_open', '1') !== '1') {
            Session::flash('error', 'Le registrazioni sono momentaneamente chiuse.');
            Response::redirect('/login');
        }
        View::render('auth.register', ['title' => 'Registrati'], 'auth');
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
        $user = User::find($id);
        $this->completeUserLogin($user, $request);
    }

    public function logout(Request $request): void
    {
        Auth::logoutUser();
        Session::flash('success', 'Sei uscito dall\'account.');
        Response::redirect('/');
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
        $this->guardLogin($request, 'admin');
        $email = strtolower($request->string('email'));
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
        $code = $request->string('code');
        $ok = Totp::verify((string) $admin['twofa_secret'], $code) || $this->consumeBackup($admin, $code, true);
        if (!$ok) {
            Session::flash('error', 'Codice non valido.');
            Response::redirect('/admin/login/2fa');
        }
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
        RateLimiter::clear('login:user:' . $request->ip());
        User::updateById((int) $user['id'], [
            'last_login_at' => date('Y-m-d H:i:s'),
            'last_login_ip' => $request->ip(),
        ]);
        Auth::loginUser($user);
        Response::redirect('/app');
    }

    private function completeAdminLogin(array $admin, Request $request): never
    {
        RateLimiter::clear('login:admin:' . $request->ip());
        Admin::updateById((int) $admin['id'], [
            'last_login_at' => date('Y-m-d H:i:s'),
            'last_login_ip' => $request->ip(),
        ]);
        Auth::loginAdmin($admin);
        Response::redirect('/admin');
    }

    private function guardLogin(Request $request, string $realm): void
    {
        $lockKey = 'login:' . $realm . ':' . $request->ip();
        $remaining = RateLimiter::remainingLock($lockKey);
        if ($remaining > 0) {
            Session::flash('error', 'Troppi tentativi. Riprova tra ' . (int) ceil($remaining / 60) . ' minuti.');
            Response::redirect($realm === 'admin' ? '/admin/login' : '/login');
        }
        if (RateLimiter::tooMany($lockKey, Env::int('LOGIN_MAX_ATTEMPTS', 5), 900)) {
            RateLimiter::lock($lockKey, Env::int('LOGIN_LOCKOUT_MINUTES', 15) * 60);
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
}
