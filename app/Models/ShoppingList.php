<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Response;

final class ShoppingList extends UserScopedModel
{
    protected static string $table = 'shopping_lists';
    protected static array $fillable = ['user_id', 'title', 'archived_at', 'shared_with_family'];

    /** @return array<string, mixed> */
    public static function ensureOpen(int $userId): array
    {
        $open = self::openFor($userId);
        if ($open !== null) {
            return $open;
        }
        $id = self::create([
            'user_id' => $userId,
            'title' => 'Lista della spesa',
            'archived_at' => null,
        ]);

        return self::findOwned($id, $userId);
    }

    /** @return array<string, mixed>|null */
    public static function openFor(int $userId): ?array
    {
        return Database::fetch(
            'SELECT * FROM shopping_lists WHERE user_id = ? AND archived_at IS NULL ORDER BY id DESC LIMIT 1',
            [$userId]
        );
    }

    /** @return list<array<string, mixed>> */
    public static function archivedFor(int $userId): array
    {
        return Database::fetchAll(
            'SELECT l.*,
                    (SELECT COUNT(*) FROM shopping_items i WHERE i.list_id = l.id) AS item_count,
                    (SELECT COUNT(*) FROM shopping_items i WHERE i.list_id = l.id AND i.is_done = 1) AS done_count
             FROM shopping_lists l
             WHERE l.user_id = ? AND l.archived_at IS NOT NULL
             ORDER BY l.archived_at DESC, l.id DESC',
            [$userId]
        );
    }

    /** @return list<array<string, mixed>> */
    public static function items(int $listId): array
    {
        return Database::fetchAll(
            'SELECT * FROM shopping_items WHERE list_id = ? ORDER BY is_done ASC, id ASC',
            [$listId]
        );
    }

    public static function setShared(int $userId, bool $shared): void
    {
        $open = self::ensureOpen($userId);
        self::updateById((int) $open['id'], [
            'shared_with_family' => $shared ? 1 : 0,
        ]);
    }

    /**
     * Liste aperte e condivise dagli altri componenti della famiglia.
     *
     * @return list<array<string, mixed>>
     */
    public static function sharedOpenFor(int $viewerId): array
    {
        $others = array_values(array_filter(
            Household::memberIds($viewerId),
            static fn (int $id): bool => $id !== $viewerId
        ));
        if ($others === []) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($others), '?'));
        // Referente: anche liste private aperte dei sottoutenti.
        $shareSql = Household::isOwner($viewerId)
            ? ''
            : ' AND l.shared_with_family = 1';
        $lists = Database::fetchAll(
            'SELECT l.*, u.name AS owner_name
             FROM shopping_lists l
             JOIN users u ON u.id = l.user_id
             WHERE l.user_id IN (' . $placeholders . ')' . $shareSql . '
               AND l.archived_at IS NULL
             ORDER BY u.name ASC, l.id DESC',
            $others
        );
        foreach ($lists as &$list) {
            $list['items'] = self::items((int) $list['id']);
        }

        return $lists;
    }

    public static function viewerMayToggle(int $itemId, int $userId): bool
    {
        $row = Database::fetch(
            'SELECT l.user_id AS owner_id, l.archived_at, l.shared_with_family
             FROM shopping_items i
             JOIN shopping_lists l ON l.id = i.list_id
             WHERE i.id = ?
             LIMIT 1',
            [$itemId]
        );
        if ($row === null) {
            return false;
        }
        $ownerId = (int) $row['owner_id'];
        if ($ownerId === $userId || HouseholdAccess::isPrincipalOf($userId, $ownerId)) {
            return true;
        }
        if ((int) $row['shared_with_family'] !== 1 || ($row['archived_at'] ?? null) !== null) {
            return false;
        }

        return in_array($ownerId, Household::memberIds($userId), true);
    }

    public static function addItem(int $listId, int $userId, string $label): int
    {
        self::findManageable($listId, $userId, null);

        return Database::insert(
            'INSERT INTO shopping_items (list_id, user_id, label, is_done) VALUES (?, ?, ?, 0)',
            [$listId, $userId, $label]
        );
    }

    /** @return array<string, mixed> */
    public static function itemOwned(int $itemId, int $userId): array
    {
        $row = Database::fetch(
            'SELECT i.*, l.archived_at, l.user_id AS owner_id, l.shared_with_family
             FROM shopping_items i
             JOIN shopping_lists l ON l.id = i.list_id
             WHERE i.id = ?
             LIMIT 1',
            [$itemId]
        );
        if ($row === null) {
            Response::abort(404, 'Risorsa non trovata.');
        }
        $ownerId = (int) ($row['owner_id'] ?? 0);
        $shared = (int) ($row['shared_with_family'] ?? 0) === 1;
        if (!HouseholdAccess::canEditRecord($userId, $ownerId, null, $shared)) {
            Response::abort(404, 'Risorsa non trovata.');
        }

        return $row;
    }

    public static function renameItem(int $itemId, int $userId, string $label): array
    {
        $item = self::itemOwned($itemId, $userId);
        Database::execute(
            'UPDATE shopping_items SET label = ?, updated_at = ? WHERE id = ?',
            [$label, date('Y-m-d H:i:s'), $itemId]
        );

        return $item;
    }

    /** @return array<string, mixed> */
    public static function toggleItem(int $itemId, int $userId): array
    {
        if (!self::viewerMayToggle($itemId, $userId)) {
            Response::abort(404, 'Risorsa non trovata.');
        }
        $item = Database::fetch(
            'SELECT i.*, l.archived_at, l.user_id AS owner_id
             FROM shopping_items i
             JOIN shopping_lists l ON l.id = i.list_id
             WHERE i.id = ?
             LIMIT 1',
            [$itemId]
        );
        if ($item === null) {
            Response::abort(404, 'Risorsa non trovata.');
        }
        $done = (int) $item['is_done'] === 1 ? 0 : 1;
        Database::execute(
            'UPDATE shopping_items SET is_done = ?, updated_at = ? WHERE id = ?',
            [$done, date('Y-m-d H:i:s'), $itemId]
        );

        return $item;
    }

    /** @return array<string, mixed> */
    public static function deleteItem(int $itemId, int $userId): array
    {
        $item = self::itemOwned($itemId, $userId);
        Database::execute('DELETE FROM shopping_items WHERE id = ?', [$itemId]);

        return $item;
    }

    public static function archiveOpen(int $userId): void
    {
        $open = self::openFor($userId);
        if ($open === null) {
            return;
        }
        $count = Database::fetch(
            'SELECT COUNT(*) AS c FROM shopping_items WHERE list_id = ?',
            [(int) $open['id']]
        );
        if ((int) ($count['c'] ?? 0) < 1) {
            throw new \RuntimeException('Aggiungi almeno una voce prima di archiviare la lista.');
        }
        $months = [1 => 'gennaio', 2 => 'febbraio', 3 => 'marzo', 4 => 'aprile', 5 => 'maggio', 6 => 'giugno', 7 => 'luglio', 8 => 'agosto', 9 => 'settembre', 10 => 'ottobre', 11 => 'novembre', 12 => 'dicembre'];
        $now = new \DateTimeImmutable('now');
        $title = 'Lista del ' . $now->format('j') . ' ' . ($months[(int) $now->format('n')] ?? '') . ' ' . $now->format('Y');
        self::updateById((int) $open['id'], [
            'title' => $title,
            'archived_at' => $now->format('Y-m-d H:i:s'),
        ]);
    }

    public static function deleteList(int $id, int $userId): void
    {
        self::findManageable($id, $userId, null);
        Database::execute('DELETE FROM shopping_items WHERE list_id = ?', [$id]);
        self::deleteManageable($id, $userId, null);
    }
}
