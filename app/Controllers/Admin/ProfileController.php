<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Totp;
use App\Core\View;
use App\Models\Admin;

final class ProfileController
{
    public function show(Request $request): void
    {
        View::render('admin.profile', [
            'title' => 'Account admin',
            'pendingSecret' => Session::get('admin_twofa_setup'),
        ], 'admin');
    }

    public function update(Request $request): void
    {
        $admin = Auth::admin();
        $payload = ['name' => $request->string('name')];
        $password = (string) $request->input('password', '');
        if ($password !== '') {
            if (strlen($password) < 12) {
                Session::flash('error', 'La nuova password deve avere almeno 12 caratteri.');
                Response::redirect('/admin/account');
            }
            if ($password !== (string) $request->input('password_confirmation', '')) {
                Session::flash('error', 'La conferma password non coincide.');
                Response::redirect('/admin/account');
            }
            $payload['password'] = Auth::hash($password);
            $payload['must_change_password'] = 0;
        }
        Admin::updateById((int) $admin['id'], $payload);
        Session::flash('success', 'Account aggiornato.');
        Response::redirect('/admin/account');
    }

    public function enableTwoFactor(Request $request): void
    {
        Session::set('admin_twofa_setup', Totp::secret());
        Response::redirect('/admin/account');
    }

    public function confirmTwoFactor(Request $request): void
    {
        $admin = Auth::admin();
        $secret = (string) Session::get('admin_twofa_setup', '');
        if ($secret === '' || !Totp::verify($secret, $request->string('code'))) {
            Session::flash('error', 'Codice 2FA non valido.');
            Response::redirect('/admin/account');
        }
        $plain = Totp::backupCodes();
        Admin::updateById((int) $admin['id'], [
            'twofa_secret' => $secret,
            'twofa_enabled' => 1,
            'twofa_backup' => json_encode(array_map(static fn ($c) => Auth::hash($c), $plain), JSON_THROW_ON_ERROR),
        ]);
        Session::forget('admin_twofa_setup');
        Session::flash('backup_codes', $plain);
        Session::flash('success', '2FA amministratore attivata.');
        Response::redirect('/admin/account');
    }
}
