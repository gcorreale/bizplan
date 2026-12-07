<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Response;

abstract class UserScopedModel extends Model
{
    /** @return list<array<string, mixed>> */
    public static function forUser(int $userId, string $order = 'id DESC'): array
    {
        return Database::fetchAll(
            'SELECT * FROM ' . static::$table . ' WHERE user_id = ? ORDER BY ' . $order,
            [$userId]
        );
    }

    /** @return array<string, mixed>|null */
    public static function owned(int $id, int $userId): ?array
    {
        return Database::fetch(
            'SELECT * FROM ' . static::$table . ' WHERE id = ? AND user_id = ? LIMIT 1',
            [$id, $userId]
        );
    }

    /** @return array<string, mixed> */
    public static function findOwned(int $id, int $userId): array
    {
        $row = static::owned($id, $userId);
        if ($row === null) {
            Response::abort(404, 'Risorsa non trovata.');
        }
        return $row;
    }

    public static function deleteOwned(int $id, int $userId): void
    {
        $deleted = Database::execute('DELETE FROM ' . static::$table . ' WHERE id = ? AND user_id = ?', [$id, $userId]);
        if ($deleted < 1) {
            Response::abort(404, 'Risorsa non trovata.');
        }
    }

    /**
     * Carica un record mutabile dall'attore: proprio, referente azienda, o condiviso con edit.
     *
     * @return array<string, mixed>
     */
    public static function findManageable(
        int $id,
        int $actorId,
        ?string $section = null,
        string $notFound = 'Risorsa non trovata.'
    ): array {
        $row = Database::fetch(
            'SELECT * FROM ' . static::$table . ' WHERE id = ? LIMIT 1',
            [$id]
        );

        return HouseholdAccess::assertCanEditRow($row, $actorId, $section, $notFound);
    }

    public static function deleteManageable(int $id, int $actorId, ?string $section = null): void
    {
        self::findManageable($id, $actorId, $section);
        $deleted = Database::execute('DELETE FROM ' . static::$table . ' WHERE id = ?', [$id]);
        if ($deleted < 1) {
            Response::abort(404, 'Risorsa non trovata.');
        }
    }

    public static function countFor(int $userId): int
    {
        $row = Database::fetch('SELECT COUNT(*) AS c FROM ' . static::$table . ' WHERE user_id = ?', [$userId]);
        return (int) ($row['c'] ?? 0);
    }
}
