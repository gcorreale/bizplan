<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Category extends UserScopedModel
{
    protected static string $table = 'categories';
    protected static array $fillable = ['user_id', 'name', 'type', 'color'];

    /** @return list<array<string, mixed>> */
    public static function forUser(int $userId, string $order = 'id DESC'): array
    {
        $rows = parent::forUser($userId, $order);
        usort($rows, static function (array $a, array $b): int {
            return strcmp(mb_strtolower((string) $a['name']), mb_strtolower((string) $b['name']));
        });

        return $rows;
    }

    /**
     * Categorie degli altri componenti con un nome uguale o simile.
     *
     * @return list<array{name:string,type:string,owner_name:string}>
     */
    public static function similarInFamily(int $userId, string $name): array
    {
        $others = array_values(array_filter(
            Household::memberIds($userId),
            static fn (int $id): bool => $id !== $userId
        ));
        if ($others === [] || self::fold($name) === '') {
            return [];
        }
        $rows = Database::fetchAll(
            'SELECT c.name, c.type, u.name AS owner_name
             FROM categories c
             JOIN users u ON u.id = c.user_id
             WHERE c.user_id IN (' . implode(',', array_fill(0, count($others), '?')) . ')
             ORDER BY u.name ASC, c.name ASC',
            $others
        );
        $matches = [];
        foreach ($rows as $row) {
            if (!self::namesAreSimilar($name, (string) $row['name'])) {
                continue;
            }
            $matches[] = [
                'name' => (string) $row['name'],
                'type' => (string) $row['type'],
                'owner_name' => (string) $row['owner_name'],
            ];
        }

        return $matches;
    }

    public static function fold(string $name): string
    {
        $name = mb_strtolower(trim($name));
        $name = strtr($name, [
            'à' => 'a', 'á' => 'a', 'è' => 'e', 'é' => 'e', 'ì' => 'i', 'í' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ù' => 'u', 'ú' => 'u', 'ä' => 'a', 'ö' => 'o', 'ü' => 'u',
        ]);
        $name = preg_replace('/[^a-z0-9]+/u', ' ', $name) ?? $name;

        return trim(preg_replace('/\s+/', ' ', $name) ?? $name);
    }

    public static function namesAreSimilar(string $left, string $right): bool
    {
        $a = self::fold($left);
        $b = self::fold($right);
        if ($a === '' || $b === '') {
            return false;
        }
        if ($a === $b) {
            return true;
        }
        $shorter = mb_strlen($a) <= mb_strlen($b) ? $a : $b;
        $longer = $shorter === $a ? $b : $a;
        if (mb_strlen($shorter) >= 4 && str_contains($longer, $shorter)) {
            return true;
        }
        $compactA = str_replace(' ', '', $a);
        $compactB = str_replace(' ', '', $b);
        $length = max(strlen($compactA), strlen($compactB));
        if ($length > 255 || $length < 4) {
            return false;
        }
        $distance = levenshtein($compactA, $compactB);
        if ($distance <= 1) {
            return true;
        }

        return $length >= 8 && $distance <= 2;
    }
}
