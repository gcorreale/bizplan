<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Contact extends UserScopedModel
{
    protected static string $table = 'contacts';
    protected static array $fillable = [
        'user_id', 'first_name', 'last_name', 'company', 'display_as', 'job_title',
        'address', 'phone', 'phone_other', 'email', 'pec', 'notes',
        'latitude', 'longitude', 'shared_with_family',
    ];

    /**
     * @param list<int> $userIds
     * @return list<array<string, mixed>>
     */
    public static function listed(array $userIds, int $viewerId, string $query = ''): array
    {
        if ($userIds === []) {
            return [];
        }
        $sql = 'SELECT c.*, u.name AS owner_name
             FROM contacts c
             LEFT JOIN users u ON u.id = c.user_id
             WHERE c.user_id IN (' . self::inClause($userIds) . ')
               AND (c.user_id = ? OR c.shared_with_family = 1)';
        $params = [...$userIds, $viewerId];
        $needle = trim($query);
        if ($needle !== '') {
            $like = '%' . mb_strtolower($needle) . '%';
            $sql .= ' AND (
                LOWER(COALESCE(c.display_as, \'\')) LIKE ?
                OR LOWER(COALESCE(c.first_name, \'\')) LIKE ?
                OR LOWER(COALESCE(c.last_name, \'\')) LIKE ?
                OR LOWER(COALESCE(c.company, \'\')) LIKE ?
                OR LOWER(COALESCE(c.phone, \'\')) LIKE ?
                OR LOWER(COALESCE(c.phone_other, \'\')) LIKE ?
                OR LOWER(COALESCE(c.email, \'\')) LIKE ?
                OR LOWER(COALESCE(c.pec, \'\')) LIKE ?
            )';
            for ($i = 0; $i < 8; $i++) {
                $params[] = $like;
            }
        }
        $sql .= ' ORDER BY LOWER(COALESCE(NULLIF(c.display_as, \'\'), c.company, c.last_name, c.first_name, \'\')) ASC, c.id ASC';

        return Database::fetchAll($sql, $params);
    }

    /** @return array<string, mixed>|null */
    public static function visibleTo(int $id, int $viewerId): ?array
    {
        $row = Database::fetch(
            'SELECT c.*, u.name AS owner_name
             FROM contacts c
             LEFT JOIN users u ON u.id = c.user_id
             WHERE c.id = ?
             LIMIT 1',
            [$id]
        );
        if ($row === null) {
            return null;
        }
        if ((int) $row['user_id'] === $viewerId) {
            return $row;
        }
        if ((int) ($row['shared_with_family'] ?? 0) !== 1) {
            return null;
        }
        if (!in_array((int) $row['user_id'], Household::memberIds($viewerId), true)) {
            return null;
        }

        return $row;
    }

    public static function defaultDisplayAs(string $firstName, string $lastName, string $company = ''): string
    {
        $name = trim(trim($firstName) . ' ' . trim($lastName));
        if ($name !== '') {
            return $name;
        }

        return trim($company);
    }

    /** @param list<int> $ids */
    private static function inClause(array $ids): string
    {
        return implode(',', array_fill(0, count($ids), '?'));
    }
}
