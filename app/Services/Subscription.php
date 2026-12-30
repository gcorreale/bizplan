<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Settings;
use App\Models\AccountProfile;
use App\Models\Household;
use App\Models\User;
use RuntimeException;

/**
 * Piani a pagamento legati ai profili commerciali del referente.
 */
final class Subscription
{
    public const STATUS_TRIALING = 'trialing';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_PAST_DUE = 'past_due';
    public const STATUS_CANCELED = 'canceled';
    public const STATUS_NONE = 'none';

    /** @return list<string> */
    public static function statuses(): array
    {
        return [
            self::STATUS_TRIALING,
            self::STATUS_ACTIVE,
            self::STATUS_PAST_DUE,
            self::STATUS_CANCELED,
            self::STATUS_NONE,
        ];
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            self::STATUS_TRIALING => 'In prova',
            self::STATUS_ACTIVE => 'Attivo',
            self::STATUS_PAST_DUE => 'Pagamento in ritardo',
            self::STATUS_CANCELED => 'Annullato',
            default => 'Nessuno',
        };
    }

    /** Referente/utente principale che porta il piano. */
    public static function billingOwnerId(int $userId): int
    {
        if ($userId < 1) {
            return 0;
        }
        if (Household::isOwner($userId)) {
            return $userId;
        }
        $hid = Household::ensure($userId);
        $owner = Database::fetch(
            'SELECT user_id FROM household_users WHERE household_id = ? AND role = ? LIMIT 1',
            [$hid, 'owner']
        );
        $oid = (int) ($owner['user_id'] ?? 0);

        return $oid > 0 ? $oid : $userId;
    }

    /** @return array<string, mixed>|null */
    public static function billingUser(int $userId): ?array
    {
        $oid = self::billingOwnerId($userId);

        return $oid > 0 ? User::find($oid) : null;
    }

    /** @return array<string, mixed>|null */
    public static function profileForUser(int $userId): ?array
    {
        $owner = self::billingUser($userId);
        if ($owner === null) {
            return null;
        }
        $pid = (int) ($owner['account_profile_id'] ?? 0);
        if ($pid < 1) {
            return null;
        }

        return AccountProfile::find($pid);
    }

    public static function statusForUser(int $userId): string
    {
        $owner = self::billingUser($userId);
        if ($owner === null) {
            return self::STATUS_NONE;
        }
        $status = trim((string) ($owner['subscription_status'] ?? ''));
        if ($status === '' || !in_array($status, self::statuses(), true)) {
            return self::STATUS_ACTIVE; // legacy / non impostato = attivo
        }

        return $status;
    }

    public static function isReadOnly(int $userId): bool
    {
        $owner = self::billingUser($userId);
        if ($owner === null) {
            return false;
        }
        $status = self::statusForUser($userId);
        $today = date('Y-m-d');
        if ($status === self::STATUS_TRIALING) {
            $ends = trim((string) ($owner['trial_ends_at'] ?? ''));
            if ($ends === '') {
                return false;
            }

            return $ends < $today;
        }
        if ($status === self::STATUS_ACTIVE || $status === self::STATUS_PAST_DUE) {
            $ends = trim((string) ($owner['subscription_ends_at'] ?? ''));
            if ($ends === '') {
                return false; // abbonamento senza scadenza = attivo
            }

            return $ends < $today;
        }

        return true; // canceled / none
    }

    /** Giorni rimanenti di prova (null se non in trial). */
    public static function trialDaysLeft(int $userId): ?int
    {
        $owner = self::billingUser($userId);
        if ($owner === null || self::statusForUser($userId) !== self::STATUS_TRIALING) {
            return null;
        }
        $ends = trim((string) ($owner['trial_ends_at'] ?? ''));
        if ($ends === '' || !preg_match('/^\d{4}-\d{2}-\d{2}/', $ends)) {
            return null;
        }
        $endTs = strtotime(substr($ends, 0, 10) . ' 23:59:59');
        if ($endTs === false) {
            return null;
        }
        $left = (int) ceil(($endTs - time()) / 86400);

        return max(0, $left);
    }

    /**
     * Moduli ammessi dal piano del referente.
     * Array vuoto in profilo = tutti i moduli (retrocompatibilità).
     *
     * @return array<string, bool>
     */
    public static function planModules(?array $user): array
    {
        $keys = array_keys(app_modules());
        $all = [];
        foreach ($keys as $key) {
            $all[$key] = true;
        }
        $uid = (int) ($user['id'] ?? 0);
        if ($uid < 1) {
            return $all;
        }
        $profile = self::profileForUser($uid);
        if ($profile === null) {
            return $all;
        }
        $allowed = AccountProfile::decodeAllowedModules($profile);
        if ($allowed === []) {
            return $all;
        }
        $out = [];
        foreach ($keys as $key) {
            $out[$key] = in_array($key, $allowed, true);
        }

        return $out;
    }

    public static function moduleAllowed(?array $user, string $module): bool
    {
        if (!array_key_exists($module, app_modules())) {
            return true;
        }
        $plan = self::planModules($user);
        if ($module === 'jobs' && empty($plan['jobs'])) {
            return !empty($plan['quotes']) || !empty($plan['orders']) || !empty($plan['invoices']) || !empty($plan['ddt']) || !empty($plan['work_reports']);
        }

        return !empty($plan[$module]);
    }

    public static function aiDailyLimit(int $userId): int
    {
        $global = max(1, (int) Settings::get('ai_daily_limit', '40'));
        $profile = self::profileForUser($userId);
        if ($profile === null) {
            return $global;
        }
        $limit = (int) ($profile['ai_daily_limit'] ?? 0);

        return $limit > 0 ? $limit : $global;
    }

    public static function maxUsers(int $ownerId): int
    {
        $profile = self::profileForUser($ownerId);

        return $profile !== null ? (int) ($profile['max_users'] ?? 0) : 0;
    }

    public static function memberCount(int $ownerId): int
    {
        return count(Household::memberIds($ownerId));
    }

    /** Lancia se aggiungere un utente supera max_users del piano. */
    public static function assertCanAddMember(int $ownerId): void
    {
        $ownerId = self::billingOwnerId($ownerId);
        $max = self::maxUsers($ownerId);
        if ($max < 1) {
            return; // 0 = illimitati
        }
        $count = self::memberCount($ownerId);
        if ($count >= $max) {
            throw new RuntimeException(
                'Hai raggiunto il limite di ' . $max . ' utent'
                . ($max === 1 ? 'e' : 'i')
                . ' del tuo piano. Passa a un piano superiore su /prezzi.'
            );
        }
    }

    public static function startTrial(int $userId): void
    {
        $profile = AccountProfile::trialDefault();
        $trialDays = $profile !== null ? max(0, (int) ($profile['trial_days'] ?? 0)) : 14;
        if ($trialDays < 1) {
            $trialDays = 14;
        }
        $ends = date('Y-m-d', strtotime('+' . $trialDays . ' days') ?: time());
        $fields = [
            'subscription_status' => self::STATUS_TRIALING,
            'trial_ends_at' => $ends,
            'subscription_ends_at' => null,
        ];
        if ($profile !== null) {
            $quota = (int) ($profile['storage_quota_bytes'] ?? 0);
            if ($quota < 1) {
                $quota = StorageQuota::DEFAULT_BYTES;
            }
            $fields['account_profile_id'] = (int) $profile['id'];
            $fields['storage_quota_bytes'] = $quota;
        }
        User::updateById($userId, $fields);
    }

    public static function extendTrial(int $userId, int $extraDays): void
    {
        $extraDays = max(1, min(365, $extraDays));
        $user = User::find($userId);
        if ($user === null) {
            return;
        }
        $current = trim((string) ($user['trial_ends_at'] ?? ''));
        $base = ($current !== '' && $current >= date('Y-m-d'))
            ? $current
            : date('Y-m-d');
        $ends = date('Y-m-d', strtotime($base . ' +' . $extraDays . ' days') ?: time());
        User::updateById($userId, [
            'subscription_status' => self::STATUS_TRIALING,
            'trial_ends_at' => $ends,
        ]);
    }

    public static function activatePlan(int $userId, int $profileId, ?string $endsAt = null): void
    {
        $profile = AccountProfile::find($profileId);
        if ($profile === null) {
            throw new RuntimeException('Piano non trovato.');
        }
        $quota = (int) ($profile['storage_quota_bytes'] ?? 0);
        if ($quota < 1) {
            $quota = StorageQuota::DEFAULT_BYTES;
        }
        $ends = null;
        if ($endsAt !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $endsAt) === 1) {
            $ends = $endsAt;
        }
        User::updateById($userId, [
            'account_profile_id' => $profileId,
            'storage_quota_bytes' => $quota,
            'subscription_status' => self::STATUS_ACTIVE,
            'subscription_ends_at' => $ends,
        ]);
    }
}
