<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class CompanyAsset extends UserScopedModel
{
    protected static string $table = 'company_assets';
    protected static array $fillable = [
        'user_id', 'household_id', 'kind', 'title', 'original_name',
        'path', 'mime', 'size_bytes', 'share_mode', 'file_type',
        'supplier', 'category', 'cost_center', 'description',
        'invoice_number', 'document_date', 'currency',
        'expires_on', 'remind_expiry', 'deadline_id',
    ];

    public const KIND_DOCUMENT = 'document';
    public const KIND_FILE = 'file';

    /**
     * @param list<int> $memberIds
     * @return list<array<string, mixed>>
     */
    public static function listed(string $kind, int $viewerId, int $householdId, array $memberIds): array
    {
        if ($memberIds === []) {
            return [];
        }
        $rows = Database::fetchAll(
            'SELECT a.*, u.name AS owner_name
             FROM company_assets a
             LEFT JOIN users u ON u.id = a.user_id
             WHERE a.kind = ?
               AND a.household_id = ?
               AND (
                 a.user_id = ?
                 OR a.share_mode = \'company\'
                 OR (a.share_mode = \'selected\' AND EXISTS (
                   SELECT 1 FROM company_asset_shares s
                   WHERE s.asset_id = a.id AND s.user_id = ?
                 ))
               )
             ORDER BY a.id DESC',
            [$kind, $householdId, $viewerId, $viewerId]
        );

        return $rows;
    }

    /** @return array<string, mixed>|null */
    public static function visibleTo(int $id, int $viewerId): ?array
    {
        $row = Database::fetch(
            'SELECT a.*, u.name AS owner_name
             FROM company_assets a
             LEFT JOIN users u ON u.id = a.user_id
             WHERE a.id = ?
             LIMIT 1',
            [$id]
        );
        if ($row === null) {
            return null;
        }
        if ((int) $row['user_id'] === $viewerId) {
            return $row;
        }
        $members = Household::memberIds($viewerId);
        if (!in_array((int) $row['user_id'], $members, true)) {
            return null;
        }
        $mode = (string) ($row['share_mode'] ?? 'private');
        if ($mode === 'company') {
            return $row;
        }
        if ($mode === 'selected') {
            $share = Database::fetch(
                'SELECT id FROM company_asset_shares WHERE asset_id = ? AND user_id = ? LIMIT 1',
                [$id, $viewerId]
            );
            if ($share !== null) {
                return $row;
            }
        }

        return null;
    }

    /** @return list<int> */
    public static function sharedUserIds(int $assetId): array
    {
        $rows = Database::fetchAll(
            'SELECT user_id FROM company_asset_shares WHERE asset_id = ? ORDER BY user_id ASC',
            [$assetId]
        );

        return array_map(static fn (array $row): int => (int) $row['user_id'], $rows);
    }

    /** @param list<int> $userIds */
    public static function replaceShares(int $assetId, array $userIds): void
    {
        Database::execute('DELETE FROM company_asset_shares WHERE asset_id = ?', [$assetId]);
        foreach (array_unique($userIds) as $uid) {
            if ($uid < 1) {
                continue;
            }
            Database::insert(
                'INSERT INTO company_asset_shares (asset_id, user_id) VALUES (?, ?)',
                [$assetId, $uid]
            );
        }
    }

    public static function deleteWithShares(int $id, int $ownerId): void
    {
        $row = self::findOwned($id, $ownerId);
        $path = (string) ($row['path'] ?? '');
        Database::execute('DELETE FROM company_asset_shares WHERE asset_id = ?', [$id]);
        Database::execute('DELETE FROM company_assets WHERE id = ? AND user_id = ?', [$id, $ownerId]);
        if ($path !== '' && str_starts_with($path, '/uploads/')) {
            $full = \App\Core\App::path('public' . $path);
            if (is_file($full)) {
                @unlink($full);
            }
        }
    }

    public static function formatSize(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1048576) {
            return number_format($bytes / 1024, 1, ',', '.') . ' KB';
        }

        return number_format($bytes / 1048576, 1, ',', '.') . ' MB';
    }
}
