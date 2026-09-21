<?php

declare(strict_types=1);

namespace App\Models;

final class PageTemplate extends Model
{
    protected static string $table = 'page_templates';
    protected static array $fillable = ['name', 'slug', 'html', 'css', 'is_default'];
}
