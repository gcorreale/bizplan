<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class WorkShift extends Model
{
    protected static string $table = 'work_shifts';
    protected static array $fillable = [
        'household_id', 'person_id', 'user_id', 'created_by',
        'shift_date', 'start_time', 'end_time', 'label', 'color', 'notes',
    ];

    /** @return list<array<string, mixed>> */
    public static function forMonth(int $householdId, string $month): array
    {
        if (preg_match('/^\d{4}-\d{2}$/', $month) !== 1) {
            $month = date('Y-m');
        }
        $from = $month . '-01';
        $to = (new \DateTimeImmutable($from))->modify('last day of this month')->format('Y-m-d');

        $nameExpr = Database::driver() === 'mysql'
            ? 'TRIM(CONCAT(COALESCE(p.first_name, \'\'), \' \', COALESCE(p.last_name, \'\')))'
            : 'TRIM(COALESCE(p.first_name, \'\') || \' \' || COALESCE(p.last_name, \'\'))';

        return Database::fetchAll(
            'SELECT s.*,
                    CASE
                      WHEN ' . $nameExpr . ' <> \'\' THEN ' . $nameExpr . '
                      WHEN u.name IS NOT NULL AND u.name <> \'\' THEN u.name
                      ELSE \'Turno\'
                    END AS person_name
             FROM work_shifts s
             LEFT JOIN household_people p ON p.id = s.person_id
             LEFT JOIN users u ON u.id = s.user_id
             WHERE s.household_id = ?
               AND s.shift_date >= ?
               AND s.shift_date <= ?
             ORDER BY s.shift_date ASC, s.start_time ASC, s.id ASC',
            [$householdId, $from, $to]
        );
    }
}
