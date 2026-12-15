<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class DeadlineArchiveFolder extends Model
{
    protected static string $table = 'deadline_archive_folders';
    protected static array $fillable = [
        'user_id', 'name',
    ];

    private static function orderByName(): string
    {
        return Database::driver() === 'mysql'
            ? 'ORDER BY name ASC, id ASC'
            : 'ORDER BY name COLLATE NOCASE ASC, id ASC';
    }

    /** @param list<int> $userIds */
    public static function listedForUsers(array $userIds): array
    {
        if ($userIds === [] || !Database::tableExists('deadline_archive_folders')) {
            return [];
        }

        return Database::fetchAll(
            'SELECT f.*, u.name AS owner_name
             FROM deadline_archive_folders f
             LEFT JOIN users u ON u.id = f.user_id
             WHERE f.user_id IN (' . implode(',', array_fill(0, count($userIds), '?')) . ')
             ' . self::orderByName(),
            $userIds
        );
    }

    /** @return array<string, mixed>|null */
    public static function findOwned(int $id, int $userId): ?array
    {
        if ($id < 1 || !Database::tableExists('deadline_archive_folders')) {
            return null;
        }

        return Database::fetch(
            'SELECT * FROM deadline_archive_folders WHERE id = ? AND user_id = ? LIMIT 1',
            [$id, $userId]
        );
    }

    /**
     * Cartella accessibile: propria, oppure del subordinato se l’attore è referente.
     *
     * @return array<string, mixed>|null
     */
    public static function findAccessible(int $id, int $actorId): ?array
    {
        if ($id < 1 || !Database::tableExists('deadline_archive_folders')) {
            return null;
        }
        $row = Database::fetch(
            'SELECT * FROM deadline_archive_folders WHERE id = ? LIMIT 1',
            [$id]
        );
        if ($row === null) {
            return null;
        }
        $ownerId = (int) ($row['user_id'] ?? 0);
        if ($ownerId === $actorId || HouseholdAccess::isPrincipalOf($actorId, $ownerId)) {
            return $row;
        }

        return null;
    }

    public static function findOrCreateByName(int $userId, string $name): int
    {
        $name = mb_substr(trim($name), 0, 120);
        if ($name === '') {
            throw new \InvalidArgumentException('Indica un nome per la cartella di archivio.');
        }
        if (!Database::tableExists('deadline_archive_folders')) {
            throw new \RuntimeException('Tabelle archivio scadenze non disponibili.');
        }
        $existing = Database::fetch(
            'SELECT id FROM deadline_archive_folders
             WHERE user_id = ? AND LOWER(TRIM(name)) = LOWER(?)
             LIMIT 1',
            [$userId, $name]
        );
        if ($existing !== null) {
            return (int) $existing['id'];
        }

        return self::create([
            'user_id' => $userId,
            'name' => $name,
        ]);
    }
}
