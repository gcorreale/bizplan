<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Models\Page;

final class PageMenuOrderTest extends DatabaseTestCase
{
    public function testMenuOrderColumnExists(): void
    {
        $cols = Database::fetchAll('PRAGMA table_info(pages)');
        $names = array_map(static fn (array $c): string => (string) $c['name'], $cols);
        $this->assertContains('menu_order', $names);
    }

    public function testPublishedPagesFollowMenuOrder(): void
    {
        $this->clearPages();
        Page::create($this->pageData('Zeta', 'zeta', 30, true));
        Page::create($this->pageData('Alpha', 'alpha', 10, true));
        Page::create($this->pageData('Beta', 'beta', 20, true));
        Page::create($this->pageData('Draft', 'draft', 5, false));

        $published = array_values(array_filter(
            Page::published(),
            static fn (array $p): bool => (int) ($p['is_home'] ?? 0) === 0
        ));
        $titles = array_map(static fn (array $p): string => (string) $p['title'], $published);

        $this->assertSame(['Alpha', 'Beta', 'Zeta'], $titles);
    }

    public function testMoveSwapsNeighborOrder(): void
    {
        $this->clearPages();
        $a = Page::create($this->pageData('Prima', 'prima', 10, true));
        $b = Page::create($this->pageData('Seconda', 'seconda', 20, true));

        $this->assertTrue(Page::move($b, 'up'));
        $pages = Page::listedForAdmin();
        $this->assertSame('Seconda', (string) $pages[0]['title']);
        $this->assertSame('Prima', (string) $pages[1]['title']);
        $this->assertSame(10, (int) $pages[0]['menu_order']);
        $this->assertSame(20, (int) $pages[1]['menu_order']);
    }

    private function clearPages(): void
    {
        Database::execute('DELETE FROM pages');
    }

    /** @return array<string, mixed> */
    private function pageData(string $title, string $slug, int $order, bool $published): array
    {
        return [
            'title' => $title,
            'slug' => $slug,
            'template_id' => null,
            'excerpt' => '',
            'content' => '<p>' . $title . '</p>',
            'meta_title' => '',
            'meta_description' => '',
            'meta_keywords' => '',
            'is_published' => $published ? 1 : 0,
            'is_home' => 0,
            'menu_order' => $order,
        ];
    }
}
