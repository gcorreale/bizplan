<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\AppMenu;

final class MenuPrefController
{
    public function save(Request $request): void
    {
        $user = Auth::user();
        $order = $request->input('order', []);
        $hidden = $request->input('hidden', []);
        $groups = $request->input('groups', []);
        if (!is_array($order)) {
            $order = [];
        }
        if (!is_array($hidden)) {
            $hidden = [];
        }
        if (!is_array($groups)) {
            $groups = [];
        }
        $visible = $request->input('visible', []);
        if (is_array($visible) && $hidden === []) {
            $hidden = [];
            foreach (AppMenu::allowedItems($user) as $item) {
                $key = (string) $item['key'];
                if (!empty($item['locked'])) {
                    continue;
                }
                if (!array_key_exists($key, $visible)) {
                    $hidden[] = $key;
                }
            }
        }
        AppMenu::save($user, array_values($order), array_values($hidden), array_values($groups));
        Session::flash('success', 'Menu personalizzato salvato.');
        Response::redirect($this->back($request));
    }

    public function reset(Request $request): void
    {
        AppMenu::reset(Auth::user());
        Session::flash('success', 'Menu ripristinato.');
        Response::redirect($this->back($request));
    }

    private function back(Request $request): string
    {
        return safe_app_path($request->string('menu_return'), '/app');
    }
}
