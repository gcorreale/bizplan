<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Household;
use App\Models\ShoppingList;
use App\Models\User;
use RuntimeException;

final class ShoppingListTest extends DatabaseTestCase
{
    public function testOpenListAcceptsItemsAndArchiveKeepsThemEditable(): void
    {
        $ada = User::create([
            'name' => 'Ada',
            'email' => 'ada-shop@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        $bea = User::create([
            'name' => 'Bea',
            'email' => 'bea-shop@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);

        $list = ShoppingList::ensureOpen($ada);
        $this->assertNull($list['archived_at']);
        $this->assertSame((int) $list['id'], (int) ShoppingList::ensureOpen($ada)['id']);

        try {
            ShoppingList::archiveOpen($ada);
            $this->fail('Una lista vuota non si archivia.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('almeno una voce', $e->getMessage());
        }

        $milk = ShoppingList::addItem((int) $list['id'], $ada, 'Latte');
        $bread = ShoppingList::addItem((int) $list['id'], $ada, 'Pane');
        ShoppingList::toggleItem($milk, $ada);
        ShoppingList::renameItem($bread, $ada, 'Pane integrale');

        $items = ShoppingList::items((int) $list['id']);
        $this->assertSame('Pane integrale', $items[0]['label']);
        $this->assertSame(0, (int) $items[0]['is_done']);
        $this->assertSame('Latte', $items[1]['label']);
        $this->assertSame(1, (int) $items[1]['is_done']);

        ShoppingList::archiveOpen($ada);
        $this->assertNull(ShoppingList::openFor($ada));
        $archived = ShoppingList::archivedFor($ada);
        $this->assertCount(1, $archived);
        $this->assertSame(2, (int) $archived[0]['item_count']);
        $this->assertSame(1, (int) $archived[0]['done_count']);
        $this->assertStringStartsWith('Lista del ', (string) $archived[0]['title']);

        ShoppingList::toggleItem($milk, $ada);
        $this->assertSame(0, (int) ShoppingList::itemOwned($milk, $ada)['is_done']);
        $this->assertSame([], ShoppingList::archivedFor($bea));
        $this->assertNull(ShoppingList::owned((int) $archived[0]['id'], $bea));

        $fresh = ShoppingList::ensureOpen($ada);
        $this->assertNotSame((int) $archived[0]['id'], (int) $fresh['id']);

        ShoppingList::deleteItem($bread, $ada);
        ShoppingList::deleteList((int) $archived[0]['id'], $ada);
        $this->assertSame([], ShoppingList::archivedFor($ada));
        $this->assertSame([], ShoppingList::items((int) $archived[0]['id']));
    }

    public function testFamilyCanCheckASharedOpenListUntilItIsArchived(): void
    {
        $ada = User::create([
            'name' => 'Ada',
            'email' => 'ada-share@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        $bea = User::create([
            'name' => 'Bea',
            'email' => 'bea-share@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        Household::ensure($ada);
        $invite = Household::invite($ada, 'bea-share@example.test');
        Household::acceptToken($bea, $invite['token']);

        $list = ShoppingList::ensureOpen($ada);
        $milk = ShoppingList::addItem((int) $list['id'], $ada, 'Latte');
        $this->assertSame([], ShoppingList::sharedOpenFor($bea));
        $this->assertFalse(ShoppingList::viewerMayToggle($milk, $bea));

        ShoppingList::setShared($ada, true);
        $shared = ShoppingList::sharedOpenFor($bea);
        $this->assertCount(1, $shared);
        $this->assertSame('Ada', $shared[0]['owner_name']);
        $this->assertSame('Latte', $shared[0]['items'][0]['label']);
        $this->assertTrue(ShoppingList::viewerMayToggle($milk, $bea));
        $this->assertSame([], ShoppingList::sharedOpenFor($ada));

        ShoppingList::toggleItem($milk, $bea);
        $this->assertSame(1, (int) ShoppingList::itemOwned($milk, $ada)['is_done']);

        ShoppingList::setShared($ada, false);
        $this->assertSame([], ShoppingList::sharedOpenFor($bea));
        $this->assertFalse(ShoppingList::viewerMayToggle($milk, $bea));

        ShoppingList::setShared($ada, true);
        ShoppingList::addItem((int) $list['id'], $ada, 'Frutta');
        $stillOpen = ShoppingList::openFor($ada);
        $this->assertSame((int) $list['id'], (int) $stillOpen['id']);
        $this->assertSame(1, (int) $stillOpen['shared_with_family']);
        $this->assertCount(1, ShoppingList::sharedOpenFor($bea));

        ShoppingList::archiveOpen($ada);
        $this->assertSame([], ShoppingList::sharedOpenFor($bea));
        $this->assertFalse(ShoppingList::viewerMayToggle($milk, $bea));
        $this->assertCount(1, ShoppingList::archivedFor($ada));
        $this->assertTrue(ShoppingList::viewerMayToggle($milk, $ada));
    }
}
