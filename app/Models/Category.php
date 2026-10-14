<?php

declare(strict_types=1);

namespace App\Models;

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
}
