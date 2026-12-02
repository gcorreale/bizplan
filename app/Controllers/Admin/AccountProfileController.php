<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\AccountProfile;
use App\Services\StorageQuota;

final class AccountProfileController
{
    public function index(Request $request): void
    {
        $profiles = array_map(static function (array $profile): array {
            $id = (int) ($profile['id'] ?? 0);
            $profile['assigned_count'] = $id > 0
                ? (int) (\App\Core\Database::fetch(
                    'SELECT COUNT(*) AS c FROM users WHERE account_profile_id = ?',
                    [$id]
                )['c'] ?? 0)
                : 0;

            return $profile;
        }, AccountProfile::listed(false));
        View::render('admin.account-profiles', [
            'title' => 'Profili commerciali',
            'profiles' => $profiles,
        ], 'admin');
    }

    public function create(Request $request): void
    {
        View::render('admin.account-profile-form', [
            'title' => 'Nuovo profilo commerciale',
            'profile' => null,
        ], 'admin');
    }

    public function store(Request $request): void
    {
        $payload = $this->payload($request);
        AccountProfile::create([
            ...$payload,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        Session::flash('success', 'Profilo creato.');
        Response::redirect('/admin/profili');
    }

    public function edit(Request $request): void
    {
        $profile = AccountProfile::find((int) $request->param('id'));
        if ($profile === null) {
            Response::abort(404);
        }
        View::render('admin.account-profile-form', [
            'title' => 'Modifica profilo commerciale',
            'profile' => $profile,
        ], 'admin');
    }

    public function update(Request $request): void
    {
        $profile = AccountProfile::find((int) $request->param('id'));
        if ($profile === null) {
            Response::abort(404);
        }
        $payload = $this->payload($request);
        AccountProfile::updateById((int) $profile['id'], $payload);
        Session::flash('success', 'Profilo aggiornato.');
        Response::redirect('/admin/profili');
    }

    public function toggle(Request $request): void
    {
        $profile = AccountProfile::find((int) $request->param('id'));
        if ($profile === null) {
            Response::abort(404);
        }
        $next = (int) ($profile['is_active'] ?? 0) === 1 ? 0 : 1;
        AccountProfile::updateById((int) $profile['id'], ['is_active' => $next]);
        Session::flash('success', $next === 1 ? 'Profilo attivato.' : 'Profilo disattivato.');
        Response::redirect('/admin/profili');
    }

    public function destroy(Request $request): void
    {
        $profile = AccountProfile::find((int) $request->param('id'));
        if ($profile === null) {
            Response::abort(404);
        }
        AccountProfile::deleteById((int) $profile['id']);
        Session::flash('success', 'Profilo eliminato.');
        Response::redirect('/admin/profili');
    }

    /** @return array<string, mixed> */
    private function payload(Request $request): array
    {
        $name = mb_substr(trim($request->string('name')), 0, 120);
        $errors = [];
        if ($name === '') {
            $errors['name'] = 'Indica un nome per il profilo.';
        }
        $price = (float) str_replace(',', '.', $request->string('monthly_price', '0'));
        if ($price < 0) {
            $errors['monthly_price'] = 'Prezzo non valido.';
        }
        $quotaMb = $request->input('storage_quota_mb', 200);
        $quotaBytes = StorageQuota::parseMb($quotaMb, 200);
        if ($errors !== []) {
            Validator::fail($request, $errors);
        }

        return [
            'name' => $name,
            'monthly_price' => round($price, 2),
            'storage_quota_bytes' => $quotaBytes,
            'description' => mb_substr(trim($request->string('description')), 0, 2000),
            'is_active' => $request->bool('is_active') ? 1 : 0,
        ];
    }
}
