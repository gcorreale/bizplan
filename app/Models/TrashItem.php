<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class TrashItem extends Model
{
    protected static string $table = 'trash_items';
    protected static array $fillable = [
        'user_id', 'entity_type', 'entity_id', 'title', 'summary', 'payload_json', 'deleted_at',
    ];

    /** @return array<string, string> */
    public static function typeLabels(): array
    {
        return [
            'event' => 'Appuntamento',
            'deadline' => 'Scadenza',
            'contact' => 'Contatto',
            'transaction' => 'Movimento',
            'accounting_ledger' => 'Scheda contabile',
            'work_report' => 'Rapportino',
            'commercial_doc' => 'Documento',
            'board_post' => 'Post-it',
            'company_asset' => 'File',
        ];
    }

    public static function typeLabel(string $type): string
    {
        return self::typeLabels()[$type] ?? $type;
    }

    /** @return list<array<string, mixed>> */
    public static function forUser(int $userId): array
    {
        return Database::fetchAll(
            'SELECT * FROM trash_items WHERE user_id = ? ORDER BY deleted_at DESC, id DESC',
            [$userId]
        );
    }

    public static function countForUser(int $userId): int
    {
        $row = Database::fetch('SELECT COUNT(*) AS c FROM trash_items WHERE user_id = ?', [$userId]);

        return (int) ($row['c'] ?? 0);
    }

    /** @return array<string, mixed>|null */
    public static function owned(int $id, int $userId): ?array
    {
        return Database::fetch(
            'SELECT * FROM trash_items WHERE id = ? AND user_id = ? LIMIT 1',
            [$id, $userId]
        );
    }
}
