<?php

declare(strict_types=1);

namespace Tests;

use App\Models\AccountProfile;
use App\Models\Household;
use App\Models\User;
use App\Services\Subscription;

final class SubscriptionTest extends DatabaseTestCase
{
    public function testPaidPlanColumnsExistAndLegacyUsersStayActive(): void
    {
        $uid = $this->user('Legacy', 'legacy-plan@example.test');
        $user = User::find($uid);
        $this->assertNotNull($user);
        $this->assertSame('active', (string) ($user['subscription_status'] ?? ''));
        $this->assertFalse(Subscription::isReadOnly($uid));
    }

    public function testEnsurePaidPlanColumnsDoesNotReactivateNone(): void
    {
        $uid = $this->user('Nessuno', 'nessuno-plan@example.test');
        User::updateById($uid, [
            'subscription_status' => Subscription::STATUS_NONE,
            'account_profile_id' => null,
        ]);
        \App\Core\Database::migrate();
        $user = User::find($uid);
        $this->assertNotNull($user);
        $this->assertSame(Subscription::STATUS_NONE, (string) ($user['subscription_status'] ?? ''));
        $this->assertTrue(Subscription::isReadOnly($uid));
    }

    public function testStartTrialAssignsDefaultProfile(): void
    {
        $uid = $this->user('Trial', 'trial-plan@example.test');
        User::updateById($uid, ['subscription_status' => 'none', 'account_profile_id' => null]);
        Subscription::startTrial($uid);
        $user = User::find($uid);
        $this->assertSame(Subscription::STATUS_TRIALING, (string) ($user['subscription_status'] ?? ''));
        $this->assertNotSame('', (string) ($user['trial_ends_at'] ?? ''));
        $this->assertGreaterThan(0, (int) ($user['account_profile_id'] ?? 0));
        $left = Subscription::trialDaysLeft($uid);
        $this->assertNotNull($left);
        $this->assertGreaterThan(0, (int) $left);
    }

    public function testExpiredTrialIsReadOnly(): void
    {
        $uid = $this->user('Expired', 'expired-plan@example.test');
        User::updateById($uid, [
            'subscription_status' => Subscription::STATUS_TRIALING,
            'trial_ends_at' => date('Y-m-d', strtotime('-1 day') ?: time()),
        ]);
        $this->assertTrue(Subscription::isReadOnly($uid));
    }

    public function testModuleEnabledRespectsPlan(): void
    {
        $uid = $this->user('Mods', 'mods-plan@example.test');
        $profileId = AccountProfile::create([
            'name' => 'Solo Calendario',
            'monthly_price' => 1,
            'annual_price' => 10,
            'storage_quota_bytes' => 209715200,
            'description' => 'Test',
            'max_users' => 0,
            'allowed_modules_json' => AccountProfile::encodeAllowedModules(['events']),
            'ai_daily_limit' => 5,
            'trial_days' => 7,
            'stripe_price_id' => '',
            'features_text' => "Solo calendario\n",
            'badge' => 'Test',
            'sort_order' => 99,
            'is_public' => 1,
            'is_trial_default' => 0,
            'is_active' => 1,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        User::updateById($uid, [
            'account_profile_id' => $profileId,
            'subscription_status' => Subscription::STATUS_ACTIVE,
            'modules_json' => '',
        ]);
        $user = User::find($uid);
        $this->assertTrue(module_enabled($user, 'events'));
        $this->assertFalse(module_enabled($user, 'warehouse'));
        $this->assertFalse(module_enabled($user, 'invoices'));
        $this->assertSame(5, Subscription::aiDailyLimit($uid));
    }

    public function testMaxUsersBlocksInvite(): void
    {
        $owner = $this->user('OwnerMax', 'owner-max@example.test');
        $guest = $this->user('GuestMax', 'guest-max@example.test');
        $profileId = AccountProfile::create([
            'name' => 'Mono',
            'monthly_price' => 0,
            'annual_price' => 0,
            'storage_quota_bytes' => 209715200,
            'description' => '',
            'max_users' => 1,
            'allowed_modules_json' => '[]',
            'ai_daily_limit' => 0,
            'trial_days' => 0,
            'stripe_price_id' => '',
            'features_text' => '',
            'badge' => '',
            'sort_order' => 50,
            'is_public' => 0,
            'is_trial_default' => 0,
            'is_active' => 1,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        User::updateById($owner, [
            'account_profile_id' => $profileId,
            'subscription_status' => Subscription::STATUS_ACTIVE,
        ]);
        Household::ensure($owner);
        Household::ensure($guest);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/limite/i');
        Household::invite($owner, 'guest-max@example.test');
    }

    public function testExtendTrialAndActivatePlan(): void
    {
        $uid = $this->user('AdminSub', 'admin-sub@example.test');
        Subscription::startTrial($uid);
        Subscription::extendTrial($uid, 10);
        $user = User::find($uid);
        $this->assertSame(Subscription::STATUS_TRIALING, (string) $user['subscription_status']);
        $this->assertGreaterThanOrEqual(date('Y-m-d', strtotime('+9 days') ?: time()), (string) $user['trial_ends_at']);

        $profiles = AccountProfile::listed(true);
        $this->assertNotEmpty($profiles);
        $pid = (int) $profiles[0]['id'];
        Subscription::activatePlan($uid, $pid, '2030-01-15');
        $user = User::find($uid);
        $this->assertSame(Subscription::STATUS_ACTIVE, (string) $user['subscription_status']);
        $this->assertSame($pid, (int) $user['account_profile_id']);
        $this->assertSame('2030-01-15', (string) $user['subscription_ends_at']);
        $this->assertFalse(Subscription::isReadOnly($uid));
    }

    private function user(string $name, string $email): int
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
    }
}
