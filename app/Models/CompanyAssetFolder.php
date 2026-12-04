<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class CompanyAssetFolder extends Model
{
    protected static string $table = 'company_asset_folders';
    protected static array $fillable = [
        'household_id', 'user_id', 'kind', 'parent_id', 'name',
    ];

    private static function orderByName(): string
    {
        return Database::driver() === 'mysql'
            ? 'ORDER BY name ASC, id ASC'
            : 'ORDER BY name COLLATE NOCASE ASC, id ASC';
    }

    /** @return list<array<string, mixed>> */
    public static function childrenOf(int $householdId, string $kind, ?int $parentId): array
    {
        if (!Database::tableExists('company_asset_folders')) {
            return [];
        }
        $order = self::orderByName();
        if ($parentId === null || $parentId < 1) {
            return Database::fetchAll(
                'SELECT * FROM company_asset_folders
                 WHERE household_id = ? AND kind = ? AND parent_id IS NULL
                 ' . $order,
                [$householdId, $kind]
            );
        }

        return Database::fetchAll(
            'SELECT * FROM company_asset_folders
             WHERE household_id = ? AND kind = ? AND parent_id = ?
             ' . $order,
            [$householdId, $kind, $parentId]
        );
    }

    /** @return array<string, mixed>|null */
    public static function findInHousehold(int $id, int $householdId, string $kind): ?array
    {
        if ($id < 1 || !Database::tableExists('company_asset_folders')) {
            return null;
        }

        return Database::fetch(
            'SELECT * FROM company_asset_folders
             WHERE id = ? AND household_id = ? AND kind = ?
             LIMIT 1',
            [$id, $householdId, $kind]
        );
    }

    /**
     * @return list<array{id:int,name:string}>
     */
    public static function breadcrumb(int $folderId, int $householdId, string $kind): array
    {
        $trail = [];
        $seen = [];
        $currentId = $folderId;
        while ($currentId > 0) {
            if (isset($seen[$currentId])) {
                break;
            }
            $seen[$currentId] = true;
            $row = self::findInHousehold($currentId, $householdId, $kind);
            if ($row === null) {
                break;
            }
            array_unshift($trail, [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
            ]);
            $currentId = (int) ($row['parent_id'] ?? 0);
        }

        return $trail;
    }

    public static function normalizeName(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);

        return mb_substr($name, 0, 160);
    }

    /**
     * Conteggio elementi diretti (sottocartelle + asset) per le cartelle indicate.
     *
     * @param list<int> $folderIds
     * @return array<int, array{folders:int,assets:int,total:int}>
     */
    public static function contentCounts(int $householdId, string $kind, array $folderIds): array
    {
        $out = [];
        foreach ($folderIds as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $out[$id] = ['folders' => 0, 'assets' => 0, 'total' => 0];
            }
        }
        if ($out === [] || !Database::tableExists('company_asset_folders')) {
            return $out;
        }
        $ids = array_keys($out);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $folderRows = Database::fetchAll(
            "SELECT parent_id AS id, COUNT(*) AS n
             FROM company_asset_folders
             WHERE household_id = ? AND kind = ? AND parent_id IN ($placeholders)
             GROUP BY parent_id",
            [$householdId, $kind, ...$ids]
        );
        foreach ($folderRows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if (isset($out[$id])) {
                $out[$id]['folders'] = (int) ($row['n'] ?? 0);
            }
        }
        if (Database::tableExists('company_assets')) {
            $assetRows = Database::fetchAll(
                "SELECT folder_id AS id, COUNT(*) AS n
                 FROM company_assets
                 WHERE household_id = ? AND kind = ? AND folder_id IN ($placeholders)
                 GROUP BY folder_id",
                [$householdId, $kind, ...$ids]
            );
            foreach ($assetRows as $row) {
                $id = (int) ($row['id'] ?? 0);
                if (isset($out[$id])) {
                    $out[$id]['assets'] = (int) ($row['n'] ?? 0);
                }
            }
        }
        foreach ($out as $id => $counts) {
            $out[$id]['total'] = $counts['folders'] + $counts['assets'];
        }

        return $out;
    }

    /**
     * @return list<array{id:int,label:string,depth:int}>
     */
    public static function optionsTree(int $householdId, string $kind, ?int $excludeId = null): array
    {
        if (!Database::tableExists('company_asset_folders')) {
            return [];
        }
        $rows = Database::fetchAll(
            'SELECT id, parent_id, name FROM company_asset_folders
             WHERE household_id = ? AND kind = ?
             ' . self::orderByName(),
            [$householdId, $kind]
        );
        $byParent = [];
        foreach ($rows as $row) {
            $pid = (int) ($row['parent_id'] ?? 0);
            $byParent[$pid][] = $row;
        }
        $excludeIds = [];
        if ($excludeId !== null && $excludeId > 0) {
            $excludeIds[$excludeId] = true;
            self::collectDescendantIds($byParent, $excludeId, $excludeIds);
        }
        $out = [];
        self::walkOptions($byParent, 0, 0, $excludeIds, $out);

        return $out;
    }

    /**
     * @param array<int, list<array<string, mixed>>> $byParent
     * @param array<int, true> $excludeIds
     * @param list<array{id:int,label:string,depth:int}> $out
     */
    private static function walkOptions(array $byParent, int $parentId, int $depth, array $excludeIds, array &$out): void
    {
        foreach ($byParent[$parentId] ?? [] as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id < 1 || isset($excludeIds[$id])) {
                continue;
            }
            $name = (string) ($row['name'] ?? '');
            $prefix = $depth > 0 ? str_repeat('— ', $depth) : '';
            $out[] = [
                'id' => $id,
                'label' => $prefix . $name,
                'depth' => $depth,
            ];
            self::walkOptions($byParent, $id, $depth + 1, $excludeIds, $out);
        }
    }

    /**
     * @param array<int, list<array<string, mixed>>> $byParent
     * @param array<int, true> $excludeIds
     */
    private static function collectDescendantIds(array $byParent, int $parentId, array &$excludeIds): void
    {
        foreach ($byParent[$parentId] ?? [] as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id < 1 || isset($excludeIds[$id])) {
                continue;
            }
            $excludeIds[$id] = true;
            self::collectDescendantIds($byParent, $id, $excludeIds);
        }
    }

    public static function isValidParent(?int $parentId, int $householdId, string $kind, ?int $selfId = null): bool
    {
        if ($parentId === null || $parentId < 1) {
            return true;
        }
        $parent = self::findInHousehold($parentId, $householdId, $kind);
        if ($parent === null) {
            return false;
        }
        if ($selfId === null || $selfId < 1) {
            return true;
        }
        if ($parentId === $selfId) {
            return false;
        }
        $options = self::optionsTree($householdId, $kind, $selfId);
        foreach ($options as $opt) {
            if ((int) $opt['id'] === $parentId) {
                return true;
            }
        }

        return false;
    }

    /**
     * Elimina la cartella spostando sottocartelle e contenuti nella cartella superiore (o in radice).
     *
     * @return array{parent_id:?int,moved_folders:int,moved_assets:int}
     */
    public static function deleteMovingContents(int $id, int $householdId, string $kind): array
    {
        $folder = self::findInHousehold($id, $householdId, $kind);
        if ($folder === null) {
            throw new \RuntimeException('Cartella non trovata.');
        }
        $parentId = isset($folder['parent_id']) && $folder['parent_id'] !== null && (int) $folder['parent_id'] > 0
            ? (int) $folder['parent_id']
            : null;

        $movedFolders = Database::execute(
            'UPDATE company_asset_folders SET parent_id = ?, updated_at = ?
             WHERE household_id = ? AND kind = ? AND parent_id = ?',
            [$parentId, date('Y-m-d H:i:s'), $householdId, $kind, $id]
        );

        $movedAssets = 0;
        if (Database::tableExists('company_assets')) {
            $movedAssets = Database::execute(
                'UPDATE company_assets SET folder_id = ?, updated_at = ?
                 WHERE household_id = ? AND kind = ? AND folder_id = ?',
                [$parentId, date('Y-m-d H:i:s'), $householdId, $kind, $id]
            );
        }

        Database::execute(
            'DELETE FROM company_asset_folders WHERE id = ? AND household_id = ? AND kind = ?',
            [$id, $householdId, $kind]
        );

        return [
            'parent_id' => $parentId,
            'moved_folders' => $movedFolders,
            'moved_assets' => $movedAssets,
        ];
    }
}
