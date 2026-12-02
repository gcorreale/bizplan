<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Page extends Model
{
    protected static string $table = 'pages';
    protected static array $fillable = [
        'title', 'slug', 'template_id', 'excerpt', 'content',
        'meta_title', 'meta_description', 'meta_keywords',
        'is_published', 'is_home', 'menu_order',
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
        return Database::fetchAll(
            'SELECT * FROM pages WHERE is_published = 1 ORDER BY menu_order ASC, title ASC, id ASC'
        );
    }

    /** @return list<array<string, mixed>> */
    public static function listedForAdmin(): array
    {
        return Database::fetchAll(
            'SELECT * FROM pages ORDER BY menu_order ASC, title ASC, id ASC'
        );
    }

    public static function nextMenuOrder(): int
    {
        $row = Database::fetch('SELECT MAX(menu_order) AS m FROM pages');
        $max = (int) ($row['m'] ?? 0);

        return $max + 10;
    }

    public static function move(int $id, string $direction): bool
    {
        $pages = self::listedForAdmin();
        $index = null;
        foreach ($pages as $i => $page) {
            if ((int) $page['id'] === $id) {
                $index = $i;
                break;
            }
        }
        if ($index === null) {
            return false;
        }
        $swapWith = $direction === 'up' ? $index - 1 : $index + 1;
        if ($swapWith < 0 || $swapWith >= count($pages)) {
            return false;
        }

        $a = $pages[$index];
        $b = $pages[$swapWith];
        $orderA = (int) ($a['menu_order'] ?? 0);
        $orderB = (int) ($b['menu_order'] ?? 0);
        if ($orderA === $orderB) {
            $orderA = ($index + 1) * 10;
            $orderB = ($swapWith + 1) * 10;
        }

        Database::execute('UPDATE pages SET menu_order = ? WHERE id = ?', [$orderB, (int) $a['id']]);
        Database::execute('UPDATE pages SET menu_order = ? WHERE id = ?', [$orderA, (int) $b['id']]);

        return true;
    }
}
