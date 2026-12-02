<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class AiUsage extends Model
{
    protected static string $table = 'ai_usage';
    protected static array $fillable = [
        'user_id', 'kind', 'model',
        'prompt_tokens', 'completion_tokens', 'total_tokens', 'requests',
        'created_at',
    ];

    /**
     * @param array<string, mixed>|null $usage OpenAI-style usage object
     */
    public static function record(
        int $userId,
        string $kind,
        string $model,
        ?array $usage
    ): void {
        $prompt = max(0, (int) ($usage['prompt_tokens'] ?? $usage['input_tokens'] ?? 0));
        $completion = max(0, (int) ($usage['completion_tokens'] ?? $usage['output_tokens'] ?? 0));
        $total = max(0, (int) ($usage['total_tokens'] ?? ($prompt + $completion)));
        self::create([
            'user_id' => max(0, $userId),
            'kind' => mb_substr($kind !== '' ? $kind : 'chat', 0, 40),
            'model' => mb_substr($model, 0, 120),
            'prompt_tokens' => $prompt,
            'completion_tokens' => $completion,
            'total_tokens' => $total,
            'requests' => 1,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @return array{
     *   today:array{requests:int,prompt_tokens:int,completion_tokens:int,total_tokens:int},
     *   month:array{requests:int,prompt_tokens:int,completion_tokens:int,total_tokens:int},
     *   all:array{requests:int,prompt_tokens:int,completion_tokens:int,total_tokens:int},
     *   by_user_today:list<array{user_id:int,name:string,requests:int,total_tokens:int}>,
     *   by_kind_month:list<array{kind:string,requests:int,total_tokens:int}>
     * }
     */
    public static function adminStats(?string $today = null, ?string $monthStart = null): array
    {
        $today ??= date('Y-m-d');
        $monthStart ??= date('Y-m-01');
        $todayFrom = $today . ' 00:00:00';
        $todayTo = $today . ' 23:59:59';
        $monthFrom = $monthStart . ' 00:00:00';

        return [
            'today' => self::aggregateBetween($todayFrom, $todayTo),
            'month' => self::aggregateBetween($monthFrom, $todayTo),
            'all' => self::aggregateBetween(null, null),
            'by_user_today' => self::byUserBetween($todayFrom, $todayTo, 8),
            'by_kind_month' => self::byKindBetween($monthFrom, $todayTo),
        ];
    }

    /**
     * @return array{requests:int,prompt_tokens:int,completion_tokens:int,total_tokens:int}
     */
    private static function aggregateBetween(?string $from, ?string $to): array
    {
        $sql = 'SELECT
                    COALESCE(SUM(requests), 0) AS requests,
                    COALESCE(SUM(prompt_tokens), 0) AS prompt_tokens,
                    COALESCE(SUM(completion_tokens), 0) AS completion_tokens,
                    COALESCE(SUM(total_tokens), 0) AS total_tokens
                FROM ai_usage';
        $params = [];
        if ($from !== null && $to !== null) {
            $sql .= ' WHERE created_at >= ? AND created_at <= ?';
            $params = [$from, $to];
        }

        $row = Database::fetch($sql, $params) ?? [];

        return [
            'requests' => (int) ($row['requests'] ?? 0),
            'prompt_tokens' => (int) ($row['prompt_tokens'] ?? 0),
            'completion_tokens' => (int) ($row['completion_tokens'] ?? 0),
            'total_tokens' => (int) ($row['total_tokens'] ?? 0),
        ];
    }

    /**
     * @return list<array{user_id:int,name:string,requests:int,total_tokens:int}>
     */
    private static function byUserBetween(string $from, string $to, int $limit = 8): array
    {
        $rows = Database::fetchAll(
            'SELECT u.user_id,
                    COALESCE(usr.name, \'Utente #\') AS name,
                    COALESCE(SUM(u.requests), 0) AS requests,
                    COALESCE(SUM(u.total_tokens), 0) AS total_tokens
             FROM ai_usage u
             LEFT JOIN users usr ON usr.id = u.user_id
             WHERE u.created_at >= ? AND u.created_at <= ?
             GROUP BY u.user_id, usr.name
             ORDER BY total_tokens DESC, requests DESC
             LIMIT ' . max(1, $limit),
            [$from, $to]
        );
        $out = [];
        foreach ($rows as $row) {
            $uid = (int) ($row['user_id'] ?? 0);
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '' || $name === 'Utente #') {
                $name = $uid > 0 ? ('Utente #' . $uid) : 'Sistema';
            }
            $out[] = [
                'user_id' => $uid,
                'name' => $name,
                'requests' => (int) ($row['requests'] ?? 0),
                'total_tokens' => (int) ($row['total_tokens'] ?? 0),
            ];
        }

        return $out;
    }

    /**
     * @return list<array{kind:string,requests:int,total_tokens:int}>
     */
    private static function byKindBetween(string $from, string $to): array
    {
        $rows = Database::fetchAll(
            'SELECT kind,
                    COALESCE(SUM(requests), 0) AS requests,
                    COALESCE(SUM(total_tokens), 0) AS total_tokens
             FROM ai_usage
             WHERE created_at >= ? AND created_at <= ?
             GROUP BY kind
             ORDER BY total_tokens DESC, requests DESC',
            [$from, $to]
        );
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'kind' => (string) ($row['kind'] ?? 'chat'),
                'requests' => (int) ($row['requests'] ?? 0),
                'total_tokens' => (int) ($row['total_tokens'] ?? 0),
            ];
        }

        return $out;
    }
}
