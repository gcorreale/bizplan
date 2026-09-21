<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

abstract class Model
{
    protected static string $table = '';
    /** @var list<string> */
    protected static array $fillable = [];

    public static function table(): string
    {
        return static::$table;
    }

    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM ' . static::$table . ' WHERE id = ? LIMIT 1', [$id]);
    }

    /** @return list<array<string, mixed>> */
    public static function all(): array
    {
        return Database::fetchAll('SELECT * FROM ' . static::$table . ' ORDER BY id DESC');
    }

    public static function count(): int
    {
        $row = Database::fetch('SELECT COUNT(*) AS c FROM ' . static::$table);
        return (int) ($row['c'] ?? 0);
    }

    /** @param array<string, mixed> $data */
    public static function create(array $data): int
    {
        $data = self::filter($data);
        $cols = array_keys($data);
        $placeholders = implode(', ', array_fill(0, count($cols), '?'));
        $sql = 'INSERT INTO ' . static::$table . ' (' . implode(', ', $cols) . ') VALUES (' . $placeholders . ')';
        return Database::insert($sql, array_values($data));
    }

    /** @param array<string, mixed> $data */
    public static function updateById(int $id, array $data): void
    {
        $data = self::filter($data);
        if ($data === []) {
            return;
        }
        $data['updated_at'] = date('Y-m-d H:i:s');
        $sets = implode(', ', array_map(static fn ($c) => $c . ' = ?', array_keys($data)));
        Database::execute('UPDATE ' . static::$table . ' SET ' . $sets . ' WHERE id = ?', [...array_values($data), $id]);
    }

    public static function deleteById(int $id): void
    {
        Database::execute('DELETE FROM ' . static::$table . ' WHERE id = ?', [$id]);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected static function filter(array $data): array
    {
        $out = [];
        foreach (static::$fillable as $col) {
            if (array_key_exists($col, $data)) {
                $out[$col] = $data[$col];
            }
        }
        return $out;
    }
}
