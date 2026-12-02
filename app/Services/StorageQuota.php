<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\User;

final class StorageQuota
{
    public const DEFAULT_BYTES = 209715200; // 200 MB

    public static function quotaBytes(int $userId): int
    {
        $user = User::find($userId);
        if ($user === null) {
            return self::DEFAULT_BYTES;
        }
        $quota = (int) ($user['storage_quota_bytes'] ?? 0);

        return $quota > 0 ? $quota : self::DEFAULT_BYTES;
    }

    public static function usedBytes(int $userId): int
    {
        $tables = [
            'board_post_attachments',
            'work_report_attachments',
            'transaction_attachments',
            'company_assets',
            'household_person_documents',
            'contact_attachments',
        ];
        $total = 0;
        foreach ($tables as $table) {
            if (!Database::tableExists($table)) {
                continue;
            }
            $row = Database::fetch(
                'SELECT COALESCE(SUM(size_bytes), 0) AS c FROM ' . $table . ' WHERE user_id = ?',
                [$userId]
            );
            $total += (int) ($row['c'] ?? 0);
        }

        return $total;
    }

    public static function remainingBytes(int $userId): int
    {
        return max(0, self::quotaBytes($userId) - self::usedBytes($userId));
    }

    public static function assertCanStore(int $userId, int $incomingBytes): void
    {
        if ($incomingBytes <= 0) {
            return;
        }
        $remaining = self::remainingBytes($userId);
        if ($incomingBytes > $remaining) {
            throw new \RuntimeException(
                'Spazio file esaurito. Disponibili '
                . self::formatBytes($remaining)
                . ' su '
                . self::formatBytes(self::quotaBytes($userId))
                . '.'
            );
        }
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2, ',', '.') . ' GB';
        }
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, $bytes % 1048576 === 0 ? 0 : 1, ',', '.') . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 0, ',', '.') . ' KB';
        }

        return $bytes . ' B';
    }

    public static function parseMb(mixed $raw, int $defaultMb = 200): int
    {
        if (is_string($raw) && strtolower(trim($raw)) === '') {
            return $defaultMb * 1048576;
        }
        $n = (float) $raw;
        if ($n < 1) {
            $n = (float) $defaultMb;
        }
        if ($n > 102400) { // 100 GB hard cap
            $n = 102400;
        }

        return (int) round($n * 1048576);
    }
}
