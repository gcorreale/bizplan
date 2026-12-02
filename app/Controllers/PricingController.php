<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Settings;
use App\Core\View;
use App\Models\AccountProfile;
use App\Services\Subscription;

final class PricingController
{
    public function index(Request $request): void
    {
        $uid = Auth::user() !== null ? Auth::userId() : 0;
        View::render('public.pricing', [
            'title' => 'Prezzi',
            'metaDescription' => 'Piani BizPlan: prova gratuita e abbonamenti per la tua azienda.',
            'plans' => AccountProfile::publicListed(),
            'currentProfileId' => $uid > 0 ? (int) ((Subscription::billingUser($uid)['account_profile_id'] ?? 0)) : 0,
            'readOnly' => $uid > 0 && Subscription::isReadOnly($uid),
            'trialDaysLeft' => $uid > 0 ? Subscription::trialDaysLeft($uid) : null,
            'siteName' => Settings::get('site_name', 'BizPlan'),
        ]);
    }
}
