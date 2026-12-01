<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\TrashItem;
use App\Services\Trash;
use RuntimeException;

final class TrashController
{
    public function index(Request $request): void
    {
        $uid = Auth::userId();
        View::render('app.trash', [
            'title' => 'Cestino',
            'items' => TrashItem::forUser($uid),
        ], 'app');
    }

    public function restore(Request $request): void
    {
        $uid = Auth::userId();
        try {
            Trash::restore((int) $request->param('id'), $uid);
            Session::flash('success', 'Elemento ripristinato.');
        } catch (RuntimeException $e) {
            Session::flash('error', $e->getMessage());
        }
        Response::redirect('/app/cestino');
    }

    public function destroy(Request $request): void
    {
        $uid = Auth::userId();
        try {
            Trash::purge((int) $request->param('id'), $uid);
            Session::flash('success', 'Elemento eliminato definitivamente.');
        } catch (RuntimeException $e) {
            Session::flash('error', $e->getMessage());
        }
        Response::redirect('/app/cestino');
    }

    public function empty(Request $request): void
    {
        $uid = Auth::userId();
        $n = Trash::emptyForUser($uid);
        Session::flash(
            'success',
            $n === 0 ? 'Il cestino è già vuoto.' : ('Cestino svuotato: ' . $n . ' element' . ($n === 1 ? 'o' : 'i') . '.')
        );
        Response::redirect('/app/cestino');
    }
}
