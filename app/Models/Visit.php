<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Request;
use App\Core\UserAgent;

final class Visit extends Model
{
    protected static string $table = 'visits';
    protected static array $fillable = [
        'path', 'method', 'ip_hash', 'ip', 'user_agent', 'referer', 'user_id', 'visited_at',
        'country', 'browser', 'os', 'device',
    ];

    public static function record(array $data): void
    {
        self::create($data);
    }

    public static function countSince(string $since): int
    {
        $row = Database::fetch('SELECT COUNT(*) AS c FROM visits WHERE visited_at >= ?', [$since]);
        return (int) ($row['c'] ?? 0);
    }

    /** @return list<array<string, mixed>> */
    public static function byDay(int $days = 14): array
    {
        $since = date('Y-m-d H:i:s', strtotime('-' . $days . ' days'));

        return Database::fetchAll(
            'SELECT DATE(visited_at) AS day, COUNT(*) AS total FROM visits WHERE visited_at >= ? GROUP BY DATE(visited_at) ORDER BY day ASC',
            [$since]
        );
    }

    /** @return list<array<string, mixed>> */
    public static function topPages(int $limit = 10): array
    {
        return Database::fetchAll(
            'SELECT path, COUNT(*) AS total FROM visits GROUP BY path ORDER BY total DESC LIMIT ' . (int) $limit
        );
    }

    public static function uniqueIps(string $since): int
    {
        $row = Database::fetch('SELECT COUNT(DISTINCT ip_hash) AS c FROM visits WHERE visited_at >= ?', [$since]);
        return (int) ($row['c'] ?? 0);
    }

    /** @return array<string, mixed> */
    public static function filtersFrom(Request $request): array
    {
        $periods = ['oggi', '7', '30', 'anno', 'tutto', 'custom'];
        $period = $request->string('periodo');
        if (!in_array($period, $periods, true)) {
            $period = '30';
        }
        $fromInput = self::date($request->string('from'));
        $toInput = self::date($request->string('to'));
        if ($request->string('applica') === '1' && ($fromInput !== '' || $toInput !== '')) {
            $period = 'custom';
        }
        [$from, $to] = self::bounds($period, $fromInput, $toInput);
        $country = strtolower($request->string('paese'));
        if ($country !== 'xx' && !preg_match('/^[a-z]{2}$/', $country)) {
            $country = '';
        }
        $browser = $request->string('browser');
        if (!isset(UserAgent::BROWSERS[$browser])) {
            $browser = '';
        }
        $device = $request->string('dispositivo');
        if (!isset(UserAgent::DEVICES[$device])) {
            $device = '';
        }

        return [
            'periodo' => $period,
            'from_input' => $fromInput,
            'to_input' => $toInput,
            'from' => $from,
            'to' => $to,
            'country' => $country,
            'browser' => $browser,
            'device' => $device,
        ];
    }

    /** @param array<string, mixed> $filters
     *  @return array{visits:int,unique:int,days:list<array<string,mixed>>,countries:list<array<string,mixed>>,browsers:list<array<string,mixed>>,systems:list<array<string,mixed>>,devices:list<array<string,mixed>>,pages:list<array<string,mixed>>,latest:list<array<string,mixed>>}
     */
    public static function report(array $filters): array
    {
        [$where, $params] = self::constraints($filters, false);
        [$whereMap, $paramsMap] = self::constraints($filters, true);
        $visits = Database::fetch('SELECT COUNT(*) AS c FROM visits ' . $where, $params);
        $unique = Database::fetch('SELECT COUNT(DISTINCT ip_hash) AS c FROM visits ' . $where, $params);

        return [
            'visits' => (int) ($visits['c'] ?? 0),
            'unique' => (int) ($unique['c'] ?? 0),
            'days' => self::grouped('DATE(visited_at)', $where, $params, 'day'),
            'countries' => self::grouped("COALESCE(NULLIF(country, ''), 'xx')", $whereMap, $paramsMap, 'key'),
            'browsers' => self::grouped("COALESCE(NULLIF(browser, ''), 'other')", $where, $params, 'key'),
            'systems' => self::grouped("COALESCE(NULLIF(os, ''), 'other')", $where, $params, 'key'),
            'devices' => self::grouped("COALESCE(NULLIF(device, ''), 'other')", $where, $params, 'key'),
            'pages' => Database::fetchAll(
                'SELECT path, COUNT(*) AS total FROM visits ' . $where . ' GROUP BY path ORDER BY total DESC LIMIT 12',
                $params
            ),
            'latest' => Database::fetchAll(
                'SELECT * FROM visits ' . $where . ' ORDER BY visited_at DESC, id DESC LIMIT 80',
                $params
            ),
        ];
    }

    /** @param array<string, mixed> $filters
     *  @return array{0:string,1:list<mixed>}
     */
    private static function constraints(array $filters, bool $ignoreCountry): array
    {
        $sql = [];
        $params = [];
        if (($filters['from'] ?? '') !== '') {
            $sql[] = 'visited_at >= ?';
            $params[] = $filters['from'];
        }
        if (($filters['to'] ?? '') !== '') {
            $sql[] = 'visited_at < ?';
            $params[] = $filters['to'];
        }
        if (!$ignoreCountry && ($filters['country'] ?? '') !== '') {
            if ($filters['country'] === 'xx') {
                $sql[] = "(country IS NULL OR country = '')";
            } else {
                $sql[] = 'country = ?';
                $params[] = $filters['country'];
            }
        }
        if (($filters['browser'] ?? '') !== '') {
            $sql[] = 'browser = ?';
            $params[] = $filters['browser'];
        }
        if (($filters['device'] ?? '') !== '') {
            $sql[] = 'device = ?';
            $params[] = $filters['device'];
        }
        $where = $sql === [] ? '' : 'WHERE ' . implode(' AND ', $sql);

        return [$where, $params];
    }

    /** @param list<mixed> $params
     *  @return list<array<string, mixed>>
     */
    private static function grouped(string $expr, string $where, array $params, string $alias): array
    {
        return Database::fetchAll(
            'SELECT ' . $expr . ' AS ' . $alias . ', COUNT(*) AS total FROM visits ' . $where
            . ' GROUP BY 1 ORDER BY total DESC, 1 ASC',
            $params
        );
    }

    private static function date(string $value): string
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return '';
        }
        $stamp = strtotime($value . ' 00:00:00');

        return $stamp ? date('Y-m-d', $stamp) : '';
    }

    /** @return array{0:string,1:string} */
    private static function bounds(string $period, string $fromInput, string $toInput): array
    {
        $tomorrow = date('Y-m-d 00:00:00', strtotime('tomorrow') ?: time());
        if ($period === 'oggi') {
            return [date('Y-m-d 00:00:00'), $tomorrow];
        }
        if ($period === '7' || $period === '30') {
            $days = (int) $period - 1;
            return [date('Y-m-d 00:00:00', strtotime('-' . $days . ' days') ?: time()), $tomorrow];
        }
        if ($period === 'anno') {
            return [date('Y-01-01 00:00:00'), $tomorrow];
        }
        if ($period === 'tutto') {
            return ['', ''];
        }
        $from = $fromInput !== '' ? $fromInput . ' 00:00:00' : '';
        $to = $toInput !== '' ? date('Y-m-d 00:00:00', strtotime($toInput . ' +1 day') ?: time()) : '';

        return [$from, $to];
    }
}
