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

    public static function formatPresenceHours(float $hours): string
    {
        if ($hours <= 0) {
            return 'ASSENTE';
        }

        return number_format($hours, 2, ',', '');
    }

    public static function italianMonthTitle(string $month): string
    {
        if (preg_match('/^\d{4}-\d{2}$/', $month) !== 1) {
            $month = date('Y-m');
        }
        $names = [
            1 => 'GENNAIO', 2 => 'FEBBRAIO', 3 => 'MARZO', 4 => 'APRILE',
            5 => 'MAGGIO', 6 => 'GIUGNO', 7 => 'LUGLIO', 8 => 'AGOSTO',
            9 => 'SETTEMBRE', 10 => 'OTTOBRE', 11 => 'NOVEMBRE', 12 => 'DICEMBRE',
        ];
        $dt = new \DateTimeImmutable($month . '-01');
        $n = (int) $dt->format('n');

        return ($names[$n] ?? mb_strtoupper($dt->format('F'))) . ' ' . $dt->format('Y');
    }

    /** Pasqua (domenica) secondo algoritmo gregoriano Meeus/Jones/Butcher. */
    public static function easterSunday(int $year): \DateTimeImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day));
    }

    /**
     * Festivi nazionali italiani fissi + Pasquetta (mappa Y-m-d → nome).
     *
     * @return array<string, string>
     */
    public static function italianHolidaysForYear(int $year): array
    {
        $fixed = [
            sprintf('%04d-01-01', $year) => 'Capodanno',
            sprintf('%04d-01-06', $year) => 'Epifania',
            sprintf('%04d-04-25', $year) => 'Liberazione',
            sprintf('%04d-05-01', $year) => 'Festa del Lavoro',
            sprintf('%04d-06-02', $year) => 'Festa della Repubblica',
            sprintf('%04d-08-15', $year) => 'Ferragosto',
            sprintf('%04d-11-01', $year) => 'Ognissanti',
            sprintf('%04d-12-08', $year) => 'Immacolata',
            sprintf('%04d-12-25', $year) => 'Natale',
            sprintf('%04d-12-26', $year) => 'Santo Stefano',
        ];
        $pasquetta = self::easterSunday($year)->modify('+1 day')->format('Y-m-d');
        $fixed[$pasquetta] = 'Pasquetta';
        ksort($fixed);

        return $fixed;
    }

    public static function italianHolidayName(string $date): ?string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return null;
        }
        $year = (int) substr($date, 0, 4);
        $map = self::italianHolidaysForYear($year);

        return $map[$date] ?? null;
    }

    /**
     * Giorni del mese in vista collega: lun–ven, domeniche, festivi IT,
     * più eventuali sabati (non festivi) con turno.
     *
     * @return list<array{
     *   date:string,
     *   date_label:string,
     *   weekday:string,
     *   hours:float,
     *   hours_label:string,
     *   description:string,
     *   is_sunday:bool,
     *   is_holiday:bool,
     *   holiday_name:string,
     *   is_special:bool,
     *   shift:?array<string,mixed>
     * }>
     */
    public static function colleagueMonthDays(int $householdId, int $personId, string $month): array
    {
        if (preg_match('/^\d{4}-\d{2}$/', $month) !== 1) {
            $month = date('Y-m');
        }
        $from = $month . '-01';
        $last = (new \DateTimeImmutable($from))->modify('last day of this month');
        $year = (int) substr($month, 0, 4);
        $holidays = self::italianHolidaysForYear($year);
        $byDate = [];
        foreach (self::forMonth($householdId, $month) as $shift) {
            if ((int) ($shift['person_id'] ?? 0) !== $personId) {
                continue;
            }
            $date = (string) ($shift['shift_date'] ?? '');
            if ($date === '' || isset($byDate[$date])) {
                continue;
            }
            $byDate[$date] = $shift;
        }

        $weekdays = [1 => 'Lun', 2 => 'Mar', 3 => 'Mer', 4 => 'Gio', 5 => 'Ven', 6 => 'Sab', 7 => 'Dom'];
        $out = [];
        $cursor = new \DateTimeImmutable($from);
        while ($cursor <= $last) {
            $date = $cursor->format('Y-m-d');
            $dow = (int) $cursor->format('N');
            $shift = $byDate[$date] ?? null;
            $holidayName = $holidays[$date] ?? '';
            $isHoliday = $holidayName !== '';
            $isSunday = $dow === 7;
            $isWeekday = $dow <= 5;
            $hasShift = is_array($shift);
            // Sabato non festivo senza turno: escluso; domeniche/festivi sempre.
            if (!$isWeekday && !$isSunday && !$isHoliday && !$hasShift) {
                $cursor = $cursor->modify('+1 day');
                continue;
            }
            $hours = 0.0;
            $description = '';
            if (is_array($shift)) {
                $hours = self::hoursBetween((string) ($shift['start_time'] ?? ''), (string) ($shift['end_time'] ?? ''));
                $description = trim((string) ($shift['label'] ?? ''));
                if ($description === '') {
                    $description = trim((string) ($shift['notes'] ?? ''));
                }
            }
            $out[] = [
                'date' => $date,
                'date_label' => $cursor->format('d/m'),
                'weekday' => $weekdays[$dow] ?? '',
                'hours' => $hours,
                'hours_label' => self::formatPresenceHours($hours),
                'description' => $description,
                'is_sunday' => $isSunday,
                'is_holiday' => $isHoliday,
                'holiday_name' => $holidayName,
                'is_special' => $isSunday || $isHoliday,
                'shift' => is_array($shift) ? $shift : null,
            ];
            $cursor = $cursor->modify('+1 day');
        }

        return $out;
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
