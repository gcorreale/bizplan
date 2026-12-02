<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Settings;
use App\Core\Response;
use App\Core\Session;
use App\Core\Totp;
use App\Core\Uploader;
use App\Core\Validator;
use App\Core\View;
use App\Models\Household;
use App\Models\User;

final class ProfileController
{
    public function about(Request $request): void
    {
        View::render('app.about', [
            'title' => 'About',
            'about' => Settings::get('about_text'),
        ], 'app');
    }

    public function show(Request $request): void
    {
        $uid = Auth::userId();
        $user = Auth::user();
        View::render('app.profile', [
            'title' => 'Profilo',
            'shared' => Household::members($uid),
            'branding' => Household::branding($uid),
            'modules' => user_modules($user),
            'planModules' => plan_modules($user),
            'moduleLabels' => app_modules(),
            'isOwner' => Household::isOwner($uid),
        ], 'app');
    }

    public function addMember(Request $request): void
    {
        $email = strtolower($request->string('email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', 'Inserisci un\'email valida.');
            Response::redirect('/app/profilo');
        }
        try {
            $message = Household::inviteAndNotify(Auth::userId(), $email);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/app/profilo');
        }
        Session::flash('success', $message);
        Response::redirect('/app/azienda');
    }

    public function removeMember(Request $request): void
    {
        try {
            Household::detach(Auth::userId(), (int) $request->param('id'));
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/app/profilo');
        }
        Session::flash('success', 'Condivisione interrotta. I dati restano di ciascun account.');
        Response::redirect('/app/profilo');
    }

    public function update(Request $request): void
    {
        $user = Auth::user();
        $errors = Validator::validate($request->all(), [
            'name' => 'required|max:80',
            'email' => 'required|email',
        ]);
        $email = strtolower($request->string('email'));
        $existing = User::findByEmail($email);
        if ($existing && (int) $existing['id'] !== (int) $user['id']) {
            $errors['email'] = 'Email già in uso.';
        }
        $password = (string) $request->input('password', '');
        $mustChange = (int) ($user['must_change_password'] ?? 0) === 1;
        if ($mustChange && $password === '') {
            $errors['password'] = 'Scegli una nuova password prima di continuare.';
        }
        if ($password !== '') {
            if (strlen($password) < 10) {
                $errors['password'] = 'Minimo 10 caratteri.';
            }
            if ($password !== (string) $request->input('password_confirmation', '')) {
                $errors['password'] = 'La conferma non coincide.';
            }
        }
        $username = strtolower(trim($request->string('username')));
        if ($username !== '') {
            if (!preg_match('/^[a-z0-9._-]{3,60}$/', $username)) {
                $errors['username'] = 'Nome utente non valido.';
            } else {
                $byUser = User::findByUsername($username);
                if ($byUser !== null && (int) $byUser['id'] !== (int) $user['id']) {
                    $errors['username'] = 'Nome utente già in uso.';
                }
            }
        }
        if ($errors !== []) {
            Validator::fail($request, $errors);
        }
        $planMods = plan_modules($user);
        $currentMods = user_modules($user);
        $moduleFlags = [];
        foreach (array_keys(app_modules()) as $key) {
            if (empty($planMods[$key])) {
                // Fuori piano: conserva la preferenza precedente (si riattiva se il piano lo include).
                $moduleFlags[$key] = !empty($currentMods[$key]);
                continue;
            }
            $moduleFlags[$key] = $request->bool('module_' . $key);
        }
        $payload = [
            'name' => $request->string('name'),
            'email' => $email,
            'username' => $username,
            'newsletter_opt_in' => $request->bool('newsletter') ? 1 : 0,
            'share_balance' => $request->bool('share_balance') ? 1 : 0,
            'show_balance' => $request->bool('show_balance') ? 1 : 0,
            'piggy_enabled' => $request->bool('piggy_enabled') ? 1 : 0,
            'modules_json' => json_encode($moduleFlags, JSON_UNESCAPED_UNICODE) ?: '{}',
        ];
        if ($request->bool('newsletter') && (int) ($user['newsletter_opt_in'] ?? 0) !== 1) {
            $payload['newsletter_opt_in_at'] = date('Y-m-d H:i:s');
        }
        if (!$request->bool('newsletter')) {
            $payload['newsletter_opt_in_at'] = null;
        }
        if ($password !== '') {
            $payload['password'] = Auth::hash($password);
            $payload['must_change_password'] = 0;
        }
        $photo = $request->file('photo');
        if ($photo !== null && ($photo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                $payload['photo_path'] = Uploader::image($photo, 'avatars', 3145728);
            } catch (\RuntimeException $e) {
                Session::flash('error', $e->getMessage());
                Response::redirect('/app/profilo');
            }
        } elseif ($request->string('remove_photo') === '1') {
            $payload['photo_path'] = '';
        }
        $companyEmail = strtolower(trim($request->string('company_email')));
        if ($companyEmail !== '' && !filter_var($companyEmail, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', 'Email aziendale non valida.');
            Response::redirect('/app/profilo');
        }
        $branding = ['company_email' => $companyEmail];
        $logo = $request->file('company_logo');
        if ($logo !== null && ($logo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                $branding['logo_path'] = Uploader::image($logo, 'company-logos', 3145728);
            } catch (\RuntimeException $e) {
                Session::flash('error', $e->getMessage());
                Response::redirect('/app/profilo');
            }
        } elseif ($request->string('remove_company_logo') === '1') {
            $branding['logo_path'] = '';
        }
        User::updateById((int) $user['id'], $payload);
        if (array_key_exists('photo_path', $payload)) {
            Database::execute(
                'UPDATE household_people SET photo_path = ?, updated_at = ? WHERE user_id = ?',
                [(string) $payload['photo_path'], date('Y-m-d H:i:s'), (int) $user['id']]
            );
        }
        if (Household::isOwner((int) $user['id'])) {
            $branding['privacy_text'] = mb_substr(trim($request->string('privacy_text')), 0, 20000);
        }
        Household::updateBranding((int) $user['id'], $branding);
        Session::flash('success', $mustChange ? 'Password aggiornata. Ora puoi usare BizPlan.' : 'Profilo aggiornato.');
        $token = (string) Session::get('invite_token', '');
        if ($mustChange && $token !== '') {
            Response::redirect('/app/azienda/invito?token=' . rawurlencode($token));
        }
        Response::redirect('/app/profilo');
    }

    public function security(Request $request): void
    {
        View::render('app.security', [
            'title' => 'Sicurezza',
            'pendingSecret' => Session::get('twofa_setup_secret'),
        ], 'app');
    }

    public function enableTwoFactor(Request $request): void
    {
        $user = Auth::user();
        $secret = Totp::secret();
        Session::set('twofa_setup_secret', $secret);
        Session::flash('success', 'Scansiona il QR e conferma il codice.');
        Response::redirect('/app/sicurezza');
    }

    public function confirmTwoFactor(Request $request): void
    {
        $user = Auth::user();
        $secret = (string) Session::get('twofa_setup_secret', '');
        if ($secret === '' || !Totp::verify($secret, $request->string('code'))) {
            Session::flash('error', 'Codice non valido. Riprova.');
            Response::redirect('/app/sicurezza');
        }
        $plain = Totp::backupCodes();
        $hashed = array_map(static fn ($c) => Auth::hash($c), $plain);
        User::updateById((int) $user['id'], [
            'twofa_secret' => $secret,
            'twofa_enabled' => 1,
            'twofa_backup' => json_encode($hashed, JSON_THROW_ON_ERROR),
        ]);
        Session::forget('twofa_setup_secret');
        Session::flash('backup_codes', $plain);
        Session::flash('success', 'Autenticazione a due fattori attivata. Conserva i codici di recupero.');
        Response::redirect('/app/sicurezza');
    }

    public function disableTwoFactor(Request $request): void
    {
        $user = Auth::user();
        $password = (string) $request->input('password', '');
        if (!Auth::verify($password, (string) $user['password'])) {
            Session::flash('error', 'Password non corretta.');
            Response::redirect('/app/sicurezza');
        }
        User::updateById((int) $user['id'], [
            'twofa_secret' => '',
            'twofa_enabled' => 0,
            'twofa_backup' => '[]',
        ]);
        Session::flash('success', '2FA disattivata.');
        Response::redirect('/app/sicurezza');
    }
}
