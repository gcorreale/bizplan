<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Page extends Model
{
    protected static string $table = 'pages';
    protected static array $fillable = [
        'title', 'slug', 'template_id', 'excerpt', 'content',
        'meta_title', 'meta_description', 'meta_keywords', 'is_published', 'is_home',
    ];

    public static function home(): ?array
    {
        return Database::fetch('SELECT * FROM pages WHERE is_home = 1 AND is_published = 1 LIMIT 1');
    }

    public static function publishedBySlug(string $slug): ?array
    {
        return Database::fetch('SELECT * FROM pages WHERE slug = ? AND is_published = 1 LIMIT 1', [$slug]);
    }

    /** @return list<array<string, mixed>> */
    public static function published(): array
    {
        return Database::fetchAll('SELECT * FROM pages WHERE is_published = 1 ORDER BY is_home DESC, title ASC');
    }
}
