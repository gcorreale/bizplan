<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\Account;

final class AccountController
{
    public function index(Request $request): void
    {
        $uid = Auth::userId();
        $accounts = Account::forUser($uid);
        $rows = [];
        foreach ($accounts as $account) {
            $rows[] = ['account' => $account, 'balance' => Account::balance((int) $account['id'], $uid)];
        }
        View::render('app.accounts', ['title' => 'Conti', 'rows' => $rows], 'app');
    }

    public function create(Request $request): void
    {
        View::render('app.account-form', [
            'title' => 'Nuovo conto',
            'account' => null,
        ], 'app');
    }

    public function edit(Request $request): void
    {
        $uid = Auth::userId();
        $account = Account::findOwned((int) $request->param('id'), $uid);
        View::render('app.account-form', [
            'title' => 'Modifica conto',
            'account' => $account,
            'currentBalance' => Account::balance((int) $account['id'], $uid),
        ], 'app');
    }

    public function store(Request $request): void
    {
        $uid = Auth::userId();
        $errors = Validator::validate($request->all(), [
            'name' => 'required|max:80',
            'type' => 'required|in:checking,savings,cash,credit,other',
            'opening_balance' => 'numeric',
            'current_balance' => 'numeric',
        ]);
        if ($errors !== []) {
            Validator::fail($request, $errors);
        }
        $opening = self::amount($request->input('opening_balance', 0));
        $currentRaw = $request->input('current_balance', null);
        $current = ($currentRaw === null || $currentRaw === '') ? $opening : self::amount($currentRaw);
        $id = Account::create([
            'user_id' => $uid,
            'name' => $request->string('name'),
            'type' => $request->string('type'),
            'currency' => strtoupper($request->string('currency', 'EUR')) ?: 'EUR',
            'opening_balance' => $opening,
            'balance_adjustment' => 0,
            'color' => self::color($request->string('color')),
            'is_archived' => 0,
        ]);
        Account::syncBalances($id, $uid, $opening, $current);
        Session::flash('success', 'Conto creato.');
        Response::redirect('/app/conti');
    }

    public function update(Request $request): void
    {
        $uid = Auth::userId();
        $id = (int) $request->param('id');
        Account::findOwned($id, $uid);
        $errors = Validator::validate($request->all(), [
            'name' => 'required|max:80',
            'type' => 'required|in:checking,savings,cash,credit,other',
            'opening_balance' => 'numeric',
            'current_balance' => 'numeric',
        ]);
        if ($errors !== []) {
            Validator::fail($request, $errors);
        }
        $opening = self::amount($request->input('opening_balance', 0));
        Account::updateById($id, [
            'name' => $request->string('name'),
            'type' => $request->string('type'),
            'currency' => strtoupper($request->string('currency', 'EUR')) ?: 'EUR',
            'color' => self::color($request->string('color')),
            'is_archived' => $request->bool('is_archived') ? 1 : 0,
        ]);
        $currentRaw = $request->input('current_balance', null);
        if ($currentRaw === null || $currentRaw === '') {
            Account::updateById($id, ['opening_balance' => $opening]);
        } else {
            Account::syncBalances($id, $uid, $opening, self::amount($currentRaw));
        }
        Session::flash('success', 'Conto aggiornato.');
        Response::redirect('/app/conti');
    }

    public function destroy(Request $request): void
    {
        $uid = Auth::userId();
        $id = (int) $request->param('id');
        try {
            Account::deleteOwned($id, $uid);
        } catch (\RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect('/app/conti');
        }
        Session::flash('success', 'Conto eliminato.');
        Response::redirect('/app/conti');
    }

    private static function color(string $value): string
    {
        return preg_match('/^#[0-9A-Fa-f]{6}$/', $value) ? $value : '#1F5C45';
    }

    private static function amount(mixed $value): float
    {
        if (is_string($value)) {
            $value = str_replace(',', '.', trim($value));
        }

        return round((float) $value, 2);
    }
}
