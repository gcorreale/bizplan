<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\ShoppingList;

final class ShoppingListController
{
    public function index(Request $request): void
    {
        $uid = Auth::userId();
        $list = ShoppingList::ensureOpen($uid);
        View::render('app.shopping', [
            'title' => 'Lista della spesa',
            'list' => $list,
            'items' => ShoppingList::items((int) $list['id']),
            'editingId' => $request->int('voce'),
            'archived' => false,
            'sharedLists' => ShoppingList::sharedOpenFor($uid),
        ], 'app');
    }

    public function add(Request $request): void
    {
        $uid = Auth::userId();
        $listId = $request->int('list_id');
        $list = ShoppingList::findManageable($listId, $uid, null);
        $label = $this->label($request);
        ShoppingList::addItem($listId, $uid, $label);
        Session::flash('success', 'Voce aggiunta.');
        Response::redirect($this->back($list));
    }

    public function update(Request $request): void
    {
        $uid = Auth::userId();
        $item = ShoppingList::renameItem((int) $request->param('id'), $uid, $this->label($request));
        Session::flash('success', 'Voce aggiornata.');
        Response::redirect($this->back($item));
    }

    public function toggle(Request $request): void
    {
        $uid = Auth::userId();
        $item = ShoppingList::toggleItem((int) $request->param('id'), $uid);
        Response::redirect($this->back($item));
    }

    public function destroyItem(Request $request): void
    {
        $uid = Auth::userId();
        $item = ShoppingList::deleteItem((int) $request->param('id'), $uid);
        Session::flash('success', 'Voce eliminata.');
        Response::redirect($this->back($item));
    }

    public function share(Request $request): void
    {
        $shared = $request->bool('shared_with_family');
        ShoppingList::setShared(Auth::userId(), $shared);
        Session::flash('success', $shared ? 'Lista condivisa con la famiglia.' : 'Lista visibile solo a te.');
        Response::redirect('/app/lista');
    }

    public function archive(Request $request): void
    {
        $uid = Auth::userId();
        try {
            ShoppingList::archiveOpen($uid);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/app/lista');
        }
        Session::flash('success', 'Lista archiviata.');
        Response::redirect('/app/lista/archivio');
    }

    public function archiveIndex(Request $request): void
    {
        View::render('app.shopping-archive', [
            'title' => 'Liste spesa completate',
            'lists' => ShoppingList::archivedFor(Auth::userId()),
        ], 'app');
    }

    public function showArchived(Request $request): void
    {
        $uid = Auth::userId();
        $list = ShoppingList::findManageable((int) $request->param('id'), $uid, null);
        if (($list['archived_at'] ?? null) === null) {
            Response::redirect('/app/lista');
        }
        View::render('app.shopping', [
            'title' => (string) $list['title'],
            'list' => $list,
            'items' => ShoppingList::items((int) $list['id']),
            'editingId' => $request->int('voce'),
            'archived' => true,
        ], 'app');
    }

    public function destroyList(Request $request): void
    {
        ShoppingList::deleteList((int) $request->param('id'), Auth::userId());
        Session::flash('success', 'Lista eliminata.');
        Response::redirect('/app/lista/archivio');
    }

    private function label(Request $request): string
    {
        $errors = Validator::validate($request->all(), [
            'label' => 'required|max:120',
        ]);
        if ($errors !== []) {
            Validator::fail($request, $errors);
        }

        return $request->string('label');
    }

    /** @param array<string, mixed> $row */
    private function back(array $row): string
    {
        if (($row['archived_at'] ?? null) !== null && ($row['archived_at'] ?? '') !== '') {
            $id = (int) ($row['list_id'] ?? $row['id']);

            return '/app/lista/archivio/' . $id;
        }

        return '/app/lista';
    }
}
