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

        return self::inRange($householdId, $from, $to);
    }

    /** @return list<array<string, mixed>> */
    public static function forWeek(int $householdId, string $weekStart): array
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $weekStart) !== 1) {
            $weekStart = self::mondayOf(date('Y-m-d'));
        }
        $from = $weekStart;
        $to = (new \DateTimeImmutable($from))->modify('+6 days')->format('Y-m-d');

        return self::inRange($householdId, $from, $to);
    }

    public static function mondayOf(string $date): string
    {
        $dt = new \DateTimeImmutable(preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : date('Y-m-d'));
        $dow = (int) $dt->format('N'); // 1=Mon … 7=Sun

        return $dt->modify('-' . ($dow - 1) . ' days')->format('Y-m-d');
    }

    /**
     * @return array{start:string,end:string,dates:list<string>,labels:list<string>}
     */
    public static function weekMeta(string $weekStart): array
    {
        $start = self::mondayOf($weekStart);
        $base = new \DateTimeImmutable($start);
        $dates = [];
        $labels = ['Lun', 'Mar', 'Mer', 'Gio', 'Ven', 'Sab', 'Dom'];
        for ($i = 0; $i < 7; $i++) {
            $dates[] = $base->modify('+' . $i . ' days')->format('Y-m-d');
        }

        return [
            'start' => $start,
            'end' => $dates[6],
            'dates' => $dates,
            'labels' => $labels,
        ];
    }

    public static function hoursBetween(string $start, string $end): float
    {
        if (preg_match('/^\d{2}:\d{2}/', $start) !== 1 || preg_match('/^\d{2}:\d{2}/', $end) !== 1) {
            return 0.0;
        }
        $s = strtotime('1970-01-01 ' . substr($start, 0, 5) . ':00');
        $e = strtotime('1970-01-01 ' . substr($end, 0, 5) . ':00');
        if ($s === false || $e === false || $e <= $s) {
            return 0.0;
        }

        return round(($e - $s) / 3600, 2);
    }

    public static function deleteForPersonDate(int $householdId, int $personId, string $date): void
    {
        Database::execute(
            'DELETE FROM work_shifts WHERE household_id = ? AND person_id = ? AND shift_date = ?',
            [$householdId, $personId, $date]
        );
    }

    /** @return list<array<string, mixed>> */
    private static function inRange(int $householdId, string $from, string $to): array
    {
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
