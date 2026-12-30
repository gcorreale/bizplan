<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Response;

final class CompanyAsset extends UserScopedModel
{
    protected static string $table = 'company_assets';
    protected static array $fillable = [
        'user_id', 'household_id', 'kind', 'title', 'original_name',
        'path', 'mime', 'size_bytes', 'share_mode', 'file_type', 'folder_id',
        'supplier', 'category', 'cost_center', 'description',
        'invoice_number', 'document_date', 'currency',
        'expires_on', 'remind_expiry', 'deadline_id', 'job_id',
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
        if (Household::isOwner($viewerId)) {
            return Database::fetchAll(
                'SELECT a.*, u.name AS owner_name
                 FROM company_assets a
                 LEFT JOIN users u ON u.id = a.user_id
                 WHERE a.kind = ?
                   AND a.household_id = ?
                   AND a.user_id IN (' . implode(',', array_fill(0, count($memberIds), '?')) . ')
                 ORDER BY a.id DESC',
                [$kind, $householdId, ...$memberIds]
            );
        }

        return Database::fetchAll(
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
        if (!HouseholdAccess::canViewAsset($viewerId, $row)) {
            return null;
        }

        return $row;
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

    /** @return array<string, mixed> */
    public static function findManageableAsset(int $id, int $actorId): array
    {
        $row = Database::fetch('SELECT * FROM company_assets WHERE id = ? LIMIT 1', [$id]);
        if ($row === null || !HouseholdAccess::canEditAsset($actorId, $row)) {
            Response::abort(404, 'Risorsa non trovata.');
        }

        return $row;
    }

    public static function deleteWithShares(int $id, int $actorId): void
    {
        $row = self::findManageableAsset($id, $actorId);
        $path = (string) ($row['path'] ?? '');
        self::deleteReadsForAsset($id);
        Database::execute('DELETE FROM company_asset_shares WHERE asset_id = ?', [$id]);
        Database::execute('DELETE FROM company_assets WHERE id = ?', [$id]);
        if ($path !== '' && str_starts_with($path, '/uploads/')) {
            $full = \App\Core\App::path('public' . $path);
            if (is_file($full)) {
                @unlink($full);
            }
        }
    }

    public static function deleteReadsForAsset(int $assetId): void
    {
        if (!Database::tableExists('company_asset_reads') || $assetId < 1) {
            return;
        }
        Database::execute('DELETE FROM company_asset_reads WHERE asset_id = ?', [$assetId]);
    }

    public static function unreadCountFor(string $kind, int $viewerId): int
    {
        if (!in_array($kind, [self::KIND_FILE, self::KIND_DOCUMENT], true)) {
            return 0;
        }
        $section = $kind === self::KIND_DOCUMENT ? 'documents' : 'files';
        if (!HouseholdAccess::can($viewerId, $section, HouseholdAccess::ACTION_VIEW)) {
            return 0;
        }
        if (!Database::tableExists('company_asset_reads')) {
            return 0;
        }
        $hid = Household::ensure($viewerId);
        $row = Database::fetch(
            'SELECT COUNT(*) AS c
             FROM company_assets a
             WHERE a.kind = ?
               AND a.household_id = ?
               AND a.user_id <> ?
               AND (
                 a.share_mode = \'company\'
                 OR (a.share_mode = \'selected\' AND EXISTS (
                   SELECT 1 FROM company_asset_shares s
                   WHERE s.asset_id = a.id AND s.user_id = ?
                 ))
               )
               AND NOT EXISTS (
                 SELECT 1 FROM company_asset_reads r
                 WHERE r.asset_id = a.id AND r.user_id = ?
               )',
            [$kind, $hid, $viewerId, $viewerId, $viewerId]
        );

        return (int) ($row['c'] ?? 0);
    }

    public static function markRead(int $assetId, int $readerId, int $authorId): void
    {
        if ($readerId < 1 || $assetId < 1 || $readerId === $authorId) {
            return;
        }
        if (!Database::tableExists('company_asset_reads')) {
            return;
        }
        $existing = Database::fetch(
            'SELECT id FROM company_asset_reads WHERE asset_id = ? AND user_id = ? LIMIT 1',
            [$assetId, $readerId]
        );
        if ($existing !== null) {
            return;
        }
        Database::insert(
            'INSERT INTO company_asset_reads (asset_id, user_id, read_at, author_notified) VALUES (?, ?, ?, 0)',
            [$assetId, $readerId, date('Y-m-d H:i:s')]
        );
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    public static function markListedAsRead(array $items, int $viewerId): void
    {
        foreach ($items as $row) {
            if (!is_array($row)) {
                continue;
            }
            $assetId = (int) ($row['id'] ?? $row['asset_id'] ?? 0);
            $authorId = (int) ($row['user_id'] ?? 0);
            $mode = (string) ($row['share_mode'] ?? 'private');
            if ($assetId < 1 || $authorId === $viewerId || $authorId < 1) {
                continue;
            }
            if (!in_array($mode, ['company', 'selected'], true)) {
                continue;
            }
            self::markRead($assetId, $viewerId, $authorId);
        }
    }

    /**
     * @return list<array{user_id:int,name:string,read_at:string}>
     */
    public static function readers(int $assetId): array
    {
        if (!Database::tableExists('company_asset_reads') || $assetId < 1) {
            return [];
        }
        $rows = Database::fetchAll(
            'SELECT r.user_id, r.read_at, u.name
             FROM company_asset_reads r
             LEFT JOIN users u ON u.id = r.user_id
             WHERE r.asset_id = ?
             ORDER BY r.read_at ASC, r.id ASC',
            [$assetId]
        );
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'user_id' => (int) ($row['user_id'] ?? 0),
                'name' => trim((string) ($row['name'] ?? '')) !== ''
                    ? (string) $row['name']
                    : ('Utente #' . (int) ($row['user_id'] ?? 0)),
                'read_at' => (string) ($row['read_at'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * @return list<array{asset_id:int,title:string,reader_name:string,read_at:string,kind:string}>
     */
    public static function pendingReadNotices(int $authorId, string $kind): array
    {
        if (!Database::tableExists('company_asset_reads') || $authorId < 1) {
            return [];
        }
        if (!in_array($kind, [self::KIND_FILE, self::KIND_DOCUMENT], true)) {
            return [];
        }
        $rows = Database::fetchAll(
            'SELECT r.asset_id, r.read_at, a.title, a.original_name, a.kind, u.name AS reader_name
             FROM company_asset_reads r
             INNER JOIN company_assets a ON a.id = r.asset_id
             LEFT JOIN users u ON u.id = r.user_id
             WHERE a.user_id = ? AND a.kind = ? AND r.author_notified = 0 AND r.user_id <> ?
             ORDER BY r.read_at DESC, r.id DESC
             LIMIT 30',
            [$authorId, $kind, $authorId]
        );
        $out = [];
        foreach ($rows as $row) {
            $title = trim((string) ($row['title'] ?? ''));
            if ($title === '') {
                $title = trim((string) ($row['original_name'] ?? ''));
            }
            if ($title === '') {
                $title = $kind === self::KIND_DOCUMENT ? 'Documento' : 'File';
            }
            $out[] = [
                'asset_id' => (int) ($row['asset_id'] ?? 0),
                'title' => $title,
                'reader_name' => trim((string) ($row['reader_name'] ?? '')) !== ''
                    ? (string) $row['reader_name']
                    : 'Un collega',
                'read_at' => (string) ($row['read_at'] ?? ''),
                'kind' => (string) ($row['kind'] ?? $kind),
            ];
        }

        return $out;
    }

    public static function markNoticesSeen(int $authorId, string $kind): void
    {
        if (!Database::tableExists('company_asset_reads') || $authorId < 1) {
            return;
        }
        if (!in_array($kind, [self::KIND_FILE, self::KIND_DOCUMENT], true)) {
            return;
        }
        Database::execute(
            'UPDATE company_asset_reads
             SET author_notified = 1
             WHERE author_notified = 0
               AND asset_id IN (SELECT id FROM company_assets WHERE user_id = ? AND kind = ?)',
            [$authorId, $kind]
        );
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
