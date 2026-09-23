<?php

declare(strict_types=1);

namespace App\Models;

final class Budget extends UserScopedModel
{
    protected static string $table = 'budgets';
    protected static array $fillable = ['user_id', 'category_id', 'amount', 'period', 'year', 'month'];

    /** @param array<string, mixed> $budget @return array{0:string,1:string} */
    public static function periodRange(array $budget, int $year, int $month): array
    {
        if (($budget['period'] ?? '') === 'yearly') {
            return [sprintf('%04d-01-01', $year), sprintf('%04d-12-31', $year)];
        }
        $from = sprintf('%04d-%02d-01', $year, max(1, min(12, $month)));
        $to = date('Y-m-t', strtotime($from) ?: time());

        return [$from, $to];
    }
}
