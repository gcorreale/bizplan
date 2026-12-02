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
            'title' => 'Piani commerciali',
            'profiles' => $profiles,
        ], 'admin');
    }

    public function create(Request $request): void
    {
        View::render('admin.account-profile-form', [
            'title' => 'Nuovo piano commerciale',
            'profile' => null,
            'moduleLabels' => app_modules(),
        ], 'admin');
    }

    public function store(Request $request): void
    {
        $payload = $this->payload($request);
        $id = AccountProfile::create([
            ...$payload,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        if (!empty($payload['is_trial_default'])) {
            AccountProfile::clearTrialDefaultExcept((int) $id);
        }
        Session::flash('success', 'Piano creato.');
        Response::redirect('/admin/profili');
    }

    public function edit(Request $request): void
    {
        $profile = AccountProfile::find((int) $request->param('id'));
        if ($profile === null) {
            Response::abort(404);
        }
        View::render('admin.account-profile-form', [
            'title' => 'Modifica piano commerciale',
            'profile' => $profile,
            'moduleLabels' => app_modules(),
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
        if (!empty($payload['is_trial_default'])) {
            AccountProfile::clearTrialDefaultExcept((int) $profile['id']);
        }
        Session::flash('success', 'Piano aggiornato.');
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
        Session::flash('success', $next === 1 ? 'Piano attivato.' : 'Piano disattivato.');
        Response::redirect('/admin/profili');
    }

    public function destroy(Request $request): void
    {
        $profile = AccountProfile::find((int) $request->param('id'));
        if ($profile === null) {
            Response::abort(404);
        }
        AccountProfile::deleteById((int) $profile['id']);
        Session::flash('success', 'Piano eliminato.');
        Response::redirect('/admin/profili');
    }

    /** @return array<string, mixed> */
    private function payload(Request $request): array
    {
        $name = mb_substr(trim($request->string('name')), 0, 120);
        $errors = [];
        if ($name === '') {
            $errors['name'] = 'Indica un nome per il piano.';
        }
        $price = (float) str_replace(',', '.', $request->string('monthly_price', '0'));
        if ($price < 0) {
            $errors['monthly_price'] = 'Prezzo mensile non valido.';
        }
        $annual = (float) str_replace(',', '.', $request->string('annual_price', '0'));
        if ($annual < 0) {
            $errors['annual_price'] = 'Prezzo annuale non valido.';
        }
        $quotaMb = $request->input('storage_quota_mb', 200);
        $quotaBytes = StorageQuota::parseMb($quotaMb, 200);
        $maxUsers = max(0, (int) $request->input('max_users', 0));
        $aiLimit = max(0, (int) $request->input('ai_daily_limit', 0));
        $trialDays = max(0, min(365, (int) $request->input('trial_days', 0)));
        $sortOrder = (int) $request->input('sort_order', 0);
        $modules = [];
        $moduleKeys = array_keys(app_modules());
        foreach ($moduleKeys as $key) {
            if ($request->bool('module_' . $key)) {
                $modules[] = $key;
            }
        }
        // Tutti selezionati = nessun vincolo (JSON vuoto), come i piani legacy.
        if (count($modules) === count($moduleKeys)) {
            $modules = [];
        }
        if ($errors !== []) {
            Validator::fail($request, $errors);
        }

        return [
            'name' => $name,
            'monthly_price' => round($price, 2),
            'annual_price' => round($annual, 2),
            'storage_quota_bytes' => $quotaBytes,
            'description' => mb_substr(trim($request->string('description')), 0, 2000),
            'max_users' => $maxUsers,
            'allowed_modules_json' => AccountProfile::encodeAllowedModules($modules),
            'ai_daily_limit' => $aiLimit,
            'trial_days' => $trialDays,
            'stripe_price_id' => mb_substr(trim($request->string('stripe_price_id')), 0, 120),
            'features_text' => mb_substr(trim($request->string('features_text')), 0, 5000),
            'badge' => mb_substr(trim($request->string('badge')), 0, 80),
            'sort_order' => $sortOrder,
            'is_public' => $request->bool('is_public') ? 1 : 0,
            'is_trial_default' => $request->bool('is_trial_default') ? 1 : 0,
            'is_active' => $request->bool('is_active') ? 1 : 0,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
    }
}
