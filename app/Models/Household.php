<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use RuntimeException;

final class Household
{
    public static function ensure(int $userId, string $name = 'Famiglia'): int
    {
        $row = Database::fetch('SELECT household_id FROM household_users WHERE user_id = ?', [$userId]);
        if ($row) {
            return (int) $row['household_id'];
        }
        $id = Database::insert('INSERT INTO households (name) VALUES (?)', [$name]);
        Database::insert(
            'INSERT INTO household_users (household_id, user_id, role) VALUES (?, ?, ?)',
            [$id, $userId, 'owner']
        );
        return $id;
    }

    public static function backfill(): void
    {
        $users = Database::fetchAll('SELECT id, name FROM users');
        foreach ($users as $user) {
            self::ensure((int) $user['id'], 'Famiglia di ' . $user['name']);
        }
    }

    /** @return list<array<string, mixed>> */
    public static function members(int $userId): array
    {
        $hid = self::ensure($userId);
        return Database::fetchAll(
            'SELECT u.id, u.name, u.email, hu.role
             FROM household_users hu
             JOIN users u ON u.id = hu.user_id
             WHERE hu.household_id = ?
             ORDER BY CASE hu.role WHEN \'owner\' THEN 0 ELSE 1 END, u.name ASC',
            [$hid]
        );
    }

    /** @return list<int> */
    public static function memberIds(int $userId): array
    {
        return array_map(static fn (array $member): int => (int) $member['id'], self::members($userId));
    }

    public static function addByEmail(int $actorId, string $email): void
    {
        $target = User::findByEmail(strtolower(trim($email)));
        if ($target === null || (int) $target['status'] !== 1) {
            throw new RuntimeException('Nessun utente attivo con questa email. Deve essere già registrato.');
        }
        $targetId = (int) $target['id'];
        if ($targetId === $actorId) {
            throw new RuntimeException('Non puoi aggiungere te stesso.');
        }
        $actorHouse = self::ensure($actorId);
        $targetHouse = self::ensure($targetId);
        if ($actorHouse === $targetHouse) {
            throw new RuntimeException('Questo utente fa già parte della famiglia condivisa.');
        }
        Database::execute(
            'UPDATE household_users SET household_id = ?, role = ? WHERE household_id = ?',
            [$actorHouse, 'member', $targetHouse]
        );
        Database::execute('DELETE FROM households WHERE id = ?', [$targetHouse]);
    }

    public static function detach(int $actorId, int $targetId): void
    {
        $houseId = self::ensure($actorId);
        $ids = self::memberIds($actorId);
        if (!in_array($targetId, $ids, true) || count($ids) < 2) {
            throw new RuntimeException('Impossibile separare questo componente.');
        }
        Database::execute(
            'DELETE FROM household_users WHERE user_id = ? AND household_id = ?',
            [$targetId, $houseId]
        );
        $user = User::find($targetId);
        $newId = Database::insert(
            'INSERT INTO households (name) VALUES (?)',
            ['Famiglia di ' . ($user['name'] ?? 'utente')]
        );
        Database::insert(
            'INSERT INTO household_users (household_id, user_id, role) VALUES (?, ?, ?)',
            [$newId, $targetId, 'owner']
        );
        $owner = Database::fetch(
            'SELECT id FROM household_users WHERE household_id = ? AND role = ? LIMIT 1',
            [$houseId, 'owner']
        );
        if ($owner === null) {
            $next = Database::fetch(
                'SELECT user_id FROM household_users WHERE household_id = ? ORDER BY id ASC LIMIT 1',
                [$houseId]
            );
            if ($next) {
                Database::execute(
                    'UPDATE household_users SET role = ? WHERE user_id = ?',
                    ['owner', $next['user_id']]
                );
            }
        }
    }
}
