<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\AccountProfile;
use App\Services\Sdi\SdiConfig;
use App\Services\Sdi\SdiOpenApiClient;
use App\Services\Sdi\SdiService;

final class SdiController
{
    public function index(Request $request): void
    {
        SdiConfig::ensureDefaults();
        $profiles = AccountProfile::listed(false);
        $plans = [];
        foreach ($profiles as $profile) {
            $row = \App\Core\Database::fetch(
                'SELECT * FROM sdi_plans WHERE account_profile_id = ?',
                [(int) $profile['id']]
            );
            $plans[] = [
                'id' => (int) $profile['id'],
                'name' => (string) $profile['name'],
                'enabled' => (int) ($row['enabled'] ?? 0) === 1,
                'monthly_quota' => $row['monthly_quota'] ?? '',
            ];
        }
        $households = \App\Core\Database::fetchAll('SELECT id, name FROM households ORDER BY name ASC, id ASC');
        View::render('admin.sdi', [
            'title' => 'Fatturazione elettronica SDI',
            'enabled' => SdiConfig::enabled(),
            'environment' => SdiConfig::environment(),
            'recipient' => SdiConfig::recipientCode(),
            'applySignature' => SdiConfig::applySignature(),
            'applyLegalStorage' => SdiConfig::applyLegalStorage(),
            'receivePassive' => SdiConfig::receivePassive(),
            'monthlyQuota' => SdiConfig::defaultQuota(),
            'monthlyCap' => SdiConfig::globalCap(),
            'unitCost' => SdiConfig::unitCost(),
            'tokenSandboxLast4' => SdiConfig::tokenLast4(SdiConfig::ENV_SANDBOX),
            'tokenProductionLast4' => SdiConfig::tokenLast4(SdiConfig::ENV_PRODUCTION),
            'expiresSandbox' => SdiConfig::tokenExpiresOn(SdiConfig::ENV_SANDBOX),
            'expiresProduction' => SdiConfig::tokenExpiresOn(SdiConfig::ENV_PRODUCTION),
            'expiryWarning' => SdiConfig::tokenExpiryWarning(),
            'callbackUrl' => SdiConfig::callbackUrl(),
            'callbackLast4' => SdiConfig::callbackSecretLast4(),
            'verified' => SdiConfig::verified(),
            'verifiedAt' => SdiConfig::verifiedAt(),
            'pending' => SdiService::pendingCount(),
            'scopesSandbox' => SdiConfig::scopesFor(SdiConfig::ENV_SANDBOX),
            'scopesProduction' => SdiConfig::scopesFor(SdiConfig::ENV_PRODUCTION),
            'audit' => SdiConfig::auditLog(),
            'plans' => $plans,
            'companies' => SdiService::companiesAdmin(),
            'households' => $households,
            'usage' => SdiService::usageReport(),
        ], 'admin');
    }

    public function save(Request $request): void
    {
        $adminId = (int) (Auth::admin()['id'] ?? 0);
        $result = SdiConfig::save([
            'enabled' => $request->bool('sdi_enabled'),
            'environment' => $request->string('sdi_environment', 'sandbox'),
            'confirm_production' => $request->bool('confirm_production'),
            'recipient_code' => $request->string('sdi_recipient_code', SdiConfig::DEFAULT_RECIPIENT),
            'apply_signature' => $request->bool('sdi_apply_signature'),
            'apply_legal_storage' => $request->bool('sdi_apply_legal_storage'),
            'receive_passive' => $request->bool('sdi_receive_passive'),
            'monthly_quota' => $request->int('sdi_monthly_quota', 50),
            'monthly_cap' => $request->int('sdi_monthly_cap', 500),
            'unit_cost' => $request->string('sdi_unit_cost', '0.10'),
            'token_sandbox' => $request->string('sdi_token_sandbox'),
            'token_production' => $request->string('sdi_token_production'),
            'expires_sandbox' => $request->string('sdi_expires_sandbox'),
            'expires_production' => $request->string('sdi_expires_production'),
        ], $adminId);
        Session::flash($result['ok'] ? 'success' : 'error', $result['message']);
        Response::redirect('/admin/sdi');
    }

    public function verify(Request $request): void
    {
        $adminId = (int) (Auth::admin()['id'] ?? 0);
        $environment = SdiConfig::environment();
        $result = SdiOpenApiClient::verifyConnection($environment);
        SdiConfig::markVerified($result['ok'], $environment);
        SdiConfig::audit($adminId, 'verify', $result['ok'] ? 'ok' : 'fail');
        Session::flash($result['ok'] ? 'success' : 'error', $result['message']);
        Response::redirect('/admin/sdi');
    }

    public function rotateSecret(Request $request): void
    {
        SdiConfig::regenerateCallbackSecret((int) (Auth::admin()['id'] ?? 0));
        Session::flash('success', 'Segreto di callback rigenerato. Aggiorna le ApiConfiguration delle aziende.');
        Response::redirect('/admin/sdi');
    }

    public function savePlan(Request $request): void
    {
        $profileId = $request->int('account_profile_id');
        $quotaRaw = $request->string('monthly_quota');
        SdiService::savePlan(
            $profileId,
            $request->bool('enabled'),
            $quotaRaw === '' ? null : max(0, (int) $quotaRaw),
            (int) (Auth::admin()['id'] ?? 0)
        );
        Session::flash('success', 'Piano SDI aggiornato.');
        Response::redirect('/admin/sdi');
    }

    public function saveCompany(Request $request): void
    {
        $hid = $request->int('household_id');
        $quotaRaw = $request->string('monthly_quota');
        $payload = [
            'enabled' => $request->bool('enabled'),
            'monthly_quota' => $quotaRaw === '' ? null : $quotaRaw,
        ];
        if ($request->has('apply_signature')) {
            $payload['apply_signature'] = $request->bool('apply_signature');
        }
        if ($request->has('apply_legal_storage')) {
            $payload['apply_legal_storage'] = $request->bool('apply_legal_storage');
        }
        if ($request->has('receive_passive')) {
            $payload['receive_passive'] = $request->bool('receive_passive');
        }
        SdiService::saveCompany($hid, $payload, (int) (Auth::admin()['id'] ?? 0));
        Session::flash('success', 'Azienda aggiornata.');
        Response::redirect('/admin/sdi');
    }

    public function approveVat(Request $request): void
    {
        try {
            SdiService::approveVat($request->int('household_id'), (int) (Auth::admin()['id'] ?? 0));
            Session::flash('success', 'Partita IVA approvata.');
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
        }
        Response::redirect('/admin/sdi');
    }

    public function registerCompany(Request $request): void
    {
        $result = SdiService::registerCompany($request->int('household_id'));
        Session::flash($result['ok'] ? 'success' : 'error', $result['message']);
        Response::redirect('/admin/sdi');
    }
}
