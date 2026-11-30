<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use RuntimeException;

final class HouseholdRole extends Model
{
    protected static string $table = 'household_roles';
    protected static array $fillable = [
        'household_id', 'name', 'code', 'description', 'permissions', 'is_active', 'sort_order',
    ];

    /** @return array<string, string> */
    public static function defaultCatalog(): array
    {
        return [
            'amministratore' => 'Amministratore',
            'tecnico' => 'Tecnico',
            'operaio' => 'Operaio',
            'contabile' => 'Contabile',
            'commerciale' => 'Commerciale',
            'magazziniere' => 'Magazziniere',
            'collaboratore' => 'Collaboratore',
        ];
    }

    public static function ensureDefaults(int $householdId): void
    {
        $count = Database::fetch(
            'SELECT COUNT(*) AS c FROM household_roles WHERE household_id = ?',
            [$householdId]
        );
        if ((int) ($count['c'] ?? 0) > 0) {
            return;
        }
        $order = 0;
        $perms = HouseholdAccess::encodePermissions(HouseholdAccess::defaultPermissions(true));
        foreach (self::defaultCatalog() as $code => $name) {
            self::create([
                'household_id' => $householdId,
                'name' => $name,
                'code' => $code,
                'description' => '',
                'permissions' => $perms,
                'is_active' => 1,
                'sort_order' => $order++,
            ]);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function listed(int $householdId, string $query = '', string $stato = ''): array
    {
        self::ensureDefaults($householdId);
        $sql = 'SELECT * FROM household_roles WHERE household_id = ?';
        $params = [$householdId];
        if ($stato === 'attivi') {
            $sql .= ' AND is_active = 1';
        } elseif ($stato === 'disattivi') {
            $sql .= ' AND is_active = 0';
        }
        $needle = trim($query);
        if ($needle !== '') {
            $like = '%' . mb_strtolower($needle) . '%';
            $sql .= ' AND (LOWER(name) LIKE ? OR LOWER(code) LIKE ? OR LOWER(COALESCE(description, \'\')) LIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        $sql .= ' ORDER BY sort_order ASC, LOWER(name) ASC, id ASC';

        return Database::fetchAll($sql, $params);
    }

    /** @return array<string, string> code => name (solo attivi) */
    public static function optionsMap(int $householdId): array
    {
        self::ensureDefaults($householdId);
        $rows = Database::fetchAll(
            'SELECT code, name FROM household_roles
             WHERE household_id = ? AND is_active = 1
             ORDER BY sort_order ASC, LOWER(name) ASC, id ASC',
            [$householdId]
        );
        $out = [];
        foreach ($rows as $row) {
            $code = trim((string) ($row['code'] ?? ''));
            if ($code === '') {
                $code = 'role_' . (string) ($row['id'] ?? '0');
            }
            $out[$code] = (string) ($row['name'] ?? $code);
        }

        return $out !== [] ? $out : self::defaultCatalog();
    }

    /** @return list<array<string, mixed>> */
    public static function activeForSelect(int $householdId): array
    {
        self::ensureDefaults($householdId);

        return Database::fetchAll(
            'SELECT id, name, code FROM household_roles
             WHERE household_id = ? AND is_active = 1
             ORDER BY sort_order ASC, LOWER(name) ASC, id ASC',
            [$householdId]
        );
    }

    /** @return array<string, mixed>|null */
    public static function findInHousehold(int $id, int $householdId): ?array
    {
        return Database::fetch(
            'SELECT * FROM household_roles WHERE id = ? AND household_id = ? LIMIT 1',
            [$id, $householdId]
        );
    }

    public static function slugify(string $name): string
    {
        $slug = mb_strtolower(trim($name), 'UTF-8');
        $slug = preg_replace('/[^a-z0-9]+/u', '_', $slug) ?? '';
        $slug = trim($slug, '_');

        return $slug !== '' ? mb_substr($slug, 0, 60) : 'ruolo';
    }

    public static function uniqueCode(int $householdId, string $preferred, ?int $exceptId = null): string
    {
        $base = self::slugify($preferred);
        $code = $base;
        $n = 2;
        while (true) {
            $sql = 'SELECT id FROM household_roles WHERE household_id = ? AND code = ?';
            $params = [$householdId, $code];
            if ($exceptId !== null) {
                $sql .= ' AND id != ?';
                $params[] = $exceptId;
            }
            $sql .= ' LIMIT 1';
            if (Database::fetch($sql, $params) === null) {
                return $code;
            }
            $code = $base . '_' . $n;
            $n++;
        }
    }

    public static function createRole(int $householdId, array $data): int
    {
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new RuntimeException('Inserisci il nome del ruolo.');
        }
        $code = trim((string) ($data['code'] ?? ''));
        if ($code === '') {
            $code = self::uniqueCode($householdId, $name);
        } else {
            $code = self::uniqueCode($householdId, $code);
        }

        $permissions = isset($data['permissions'])
            ? HouseholdAccess::encodePermissions(
                is_array($data['permissions']) ? $data['permissions'] : HouseholdAccess::normalizePermissions($data['permissions'])
            )
            : HouseholdAccess::encodePermissions(HouseholdAccess::defaultPermissions(true));

        return self::create([
            'household_id' => $householdId,
            'name' => mb_substr($name, 0, 120),
            'code' => $code,
            'description' => mb_substr(trim((string) ($data['description'] ?? '')), 0, 500),
            'permissions' => $permissions,
            'is_active' => !empty($data['is_active']) ? 1 : 0,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);
    }

    public static function updateRole(int $id, int $householdId, array $data): void
    {
        $row = self::findInHousehold($id, $householdId);
        if ($row === null) {
            throw new RuntimeException('Ruolo non trovato.');
        }
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new RuntimeException('Inserisci il nome del ruolo.');
        }
        $code = trim((string) ($data['code'] ?? (string) $row['code']));
        if ($code === '') {
            $code = self::uniqueCode($householdId, $name, $id);
        } else {
            $code = self::uniqueCode($householdId, $code, $id);
        }
        $oldCode = (string) ($row['code'] ?? '');
        $patch = [
            'name' => mb_substr($name, 0, 120),
            'code' => $code,
            'description' => mb_substr(trim((string) ($data['description'] ?? '')), 0, 500),
            'is_active' => !empty($data['is_active']) ? 1 : 0,
            'sort_order' => (int) ($data['sort_order'] ?? (int) ($row['sort_order'] ?? 0)),
        ];
        if (array_key_exists('permissions', $data)) {
            $patch['permissions'] = HouseholdAccess::encodePermissions(
                is_array($data['permissions']) ? $data['permissions'] : HouseholdAccess::normalizePermissions($data['permissions'])
            );
        }
        self::updateById($id, $patch);
        if ($oldCode !== '' && $oldCode !== $code) {
            Database::execute(
                'UPDATE household_users SET job_role = ?, updated_at = ? WHERE household_id = ? AND job_role = ?',
                [$code, date('Y-m-d H:i:s'), $householdId, $oldCode]
            );
        }
    }

    public static function deleteRole(int $id, int $householdId): void
    {
        $row = self::findInHousehold($id, $householdId);
        if ($row === null) {
            throw new RuntimeException('Ruolo non trovato.');
        }
        $used = Database::fetch(
            'SELECT COUNT(*) AS c FROM household_people WHERE household_id = ? AND role_id = ?',
            [$householdId, $id]
        );
        if ((int) ($used['c'] ?? 0) > 0) {
            throw new RuntimeException('Il ruolo è assegnato a uno o più componenti. Riassegnali prima di eliminarlo.');
        }
        $code = (string) ($row['code'] ?? '');
        if ($code !== '') {
            Database::execute(
                'UPDATE household_users SET job_role = ?, updated_at = ? WHERE household_id = ? AND job_role = ?',
                ['collaboratore', date('Y-m-d H:i:s'), $householdId, $code]
            );
        }
        self::deleteById($id);
    }

    public static function setActive(int $id, int $householdId, bool $active): void
    {
        $row = self::findInHousehold($id, $householdId);
        if ($row === null) {
            throw new RuntimeException('Ruolo non trovato.');
        }
        self::updateById($id, ['is_active' => $active ? 1 : 0]);
    }
}
