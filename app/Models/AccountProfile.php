<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Services\StorageQuota;

final class AccountProfile extends Model
{
    protected static string $table = 'account_profiles';
    protected static array $fillable = [
        'name', 'monthly_price', 'storage_quota_bytes', 'description', 'is_active', 'created_at', 'updated_at',
    ];

    /** @return list<array<string, mixed>> */
    public static function listed(bool $onlyActive = false): array
    {
        $sql = 'SELECT * FROM account_profiles';
        if ($onlyActive) {
            $sql .= ' WHERE is_active = 1';
        }
        $sql .= ' ORDER BY monthly_price ASC, name ASC, id ASC';

        return Database::fetchAll($sql);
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
