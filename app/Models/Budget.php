<?php

declare(strict_types=1);

namespace App\Models;

final class Budget extends UserScopedModel
{
    protected static string $table = 'budgets';
    protected static array $fillable = ['user_id', 'category_id', 'amount', 'period', 'year', 'month'];
}
