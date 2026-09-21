<?php

declare(strict_types=1);

namespace App\Models;

final class Category extends UserScopedModel
{
    protected static string $table = 'categories';
    protected static array $fillable = ['user_id', 'name', 'type', 'color'];
}
