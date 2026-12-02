<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Services\StorageQuota;

final class AccountProfile extends Model
{
    protected static string $table = 'account_profiles';
    protected static array $fillable = [
        'name', 'monthly_price', 'annual_price', 'storage_quota_bytes', 'description',
        'max_users', 'allowed_modules_json', 'ai_daily_limit', 'trial_days',
        'stripe_price_id', 'features_text', 'badge', 'sort_order',
        'is_public', 'is_trial_default', 'is_active', 'created_at', 'updated_at',
    ];

    /** @return list<array<string, mixed>> */
    public static function listed(bool $onlyActive = false): array
    {
        $sql = 'SELECT * FROM account_profiles';
        if ($onlyActive) {
            $sql .= ' WHERE is_active = 1';
        }
        $sql .= ' ORDER BY sort_order ASC, monthly_price ASC, name ASC, id ASC';

        return Database::fetchAll($sql);
    }

    /** @return list<array<string, mixed>> */
    public static function publicListed(): array
    {
        return Database::fetchAll(
            'SELECT * FROM account_profiles WHERE is_active = 1 AND is_public = 1
             ORDER BY sort_order ASC, monthly_price ASC, name ASC, id ASC'
        );
    }

    /** @return array<string, mixed>|null */
    public static function trialDefault(): ?array
    {
        $row = Database::fetch(
            'SELECT * FROM account_profiles WHERE is_trial_default = 1 AND is_active = 1
             ORDER BY sort_order ASC, id ASC LIMIT 1'
        );
        if ($row !== null) {
            return $row;
        }

        return Database::fetch(
            'SELECT * FROM account_profiles WHERE is_active = 1 ORDER BY monthly_price ASC, id ASC LIMIT 1'
        );
    }

    /** @return array<int, string> */
    public static function optionsMap(bool $onlyActive = true): array
    {
        $out = [];
        foreach (self::listed($onlyActive) as $row) {
            $out[(int) $row['id']] = (string) $row['name'];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $profile
     * @return list<string>
     */
    public static function decodeAllowedModules(array $profile): array
    {
        $raw = trim((string) ($profile['allowed_modules_json'] ?? ''));
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }
        $keys = array_keys(app_modules());
        $out = [];
        foreach ($decoded as $item) {
            $key = is_string($item) ? $item : '';
            if ($key !== '' && in_array($key, $keys, true)) {
                $out[] = $key;
            }
        }

        return array_values(array_unique($out));
    }

    /** @param list<string>|array<string, mixed> $modules */
    public static function encodeAllowedModules(array $modules): string
    {
        $keys = array_keys(app_modules());
        $out = [];
        foreach ($modules as $key => $value) {
            if (is_int($key) || ctype_digit((string) $key)) {
                $mod = (string) $value;
                if (in_array($mod, $keys, true)) {
                    $out[] = $mod;
                }
                continue;
            }
            if (!empty($value) && in_array((string) $key, $keys, true)) {
                $out[] = (string) $key;
            }
        }

        return json_encode(array_values(array_unique($out)), JSON_UNESCAPED_UNICODE) ?: '[]';
    }

    /** @return list<string> */
    public static function featureLines(array $profile): array
    {
        $raw = str_replace("\r\n", "\n", (string) ($profile['features_text'] ?? ''));
        $lines = [];
        foreach (explode("\n", $raw) as $line) {
            $line = trim($line);
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    public static function clearTrialDefaultExcept(?int $keepId): void
    {
        if ($keepId !== null && $keepId > 0) {
            Database::execute(
                'UPDATE account_profiles SET is_trial_default = 0 WHERE id <> ?',
                [$keepId]
            );

            return;
        }
        Database::execute('UPDATE account_profiles SET is_trial_default = 0');
    }

    public static function applyToUser(int $userId, ?int $profileId): void
    {
        if ($profileId === null || $profileId < 1) {
            Database::execute('UPDATE users SET account_profile_id = NULL WHERE id = ?', [$userId]);

            return;
        }
        $profile = self::find($profileId);
        if ($profile === null) {
            return;
        }
        $quota = (int) ($profile['storage_quota_bytes'] ?? 0);
        if ($quota < 1) {
            $quota = StorageQuota::DEFAULT_BYTES;
        }
        Database::execute(
            'UPDATE users SET account_profile_id = ?, storage_quota_bytes = ? WHERE id = ?',
            [$profileId, $quota, $userId]
        );
    }
}
