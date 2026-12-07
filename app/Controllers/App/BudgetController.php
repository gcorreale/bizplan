<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Household;
use App\Models\Transaction;

final class BudgetController
{
    public function index(Request $request): void
    {
        $uid = Auth::userId();
        $year = $request->int('year', (int) date('Y'));
        $month = $request->int('month', (int) date('n'));
        $categories = Category::forUser($uid);
        $cats = [];
        foreach ($categories as $cat) {
            $cats[(int) $cat['id']] = $cat;
        }
        $ids = Household::memberIds($uid);
        $rows = [];
        foreach (Budget::forUser($uid) as $budget) {
            if ((int) $budget['year'] !== $year) {
                continue;
            }
            if ($budget['period'] === 'monthly' && (int) $budget['month'] !== $month) {
                continue;
            }
            [$rangeFrom, $rangeTo] = Budget::periodRange($budget, $year, $month);
            $spent = Transaction::spentLikeCategory($ids, (int) $budget['category_id'], $rangeFrom, $rangeTo, $uid);
            $rows[] = [
                'budget' => $budget,
                'category' => $cats[(int) $budget['category_id']] ?? null,
                'spent' => $spent,
                'pct' => (float) $budget['amount'] > 0 ? min(100, round($spent / (float) $budget['amount'] * 100)) : 0,
            ];
        }
        View::render('app.budgets', [
            'title' => 'Budget',
            'rows' => $rows,
            'categories' => array_values(array_filter($categories, static fn ($c) => $c['type'] === 'expense')),
            'year' => $year,
            'month' => $month,
        ], 'app');
    }

    public function store(Request $request): void
    {
        $uid = Auth::userId();
        $errors = Validator::validate($request->all(), [
            'category_id' => 'required|numeric',
            'amount' => 'required|numeric',
            'period' => 'required|in:monthly,yearly',
        ]);
        if ($errors !== []) {
            Validator::fail($request, $errors);
        }
        Category::findManageable($request->int('category_id'), $uid, null, 'Categoria non trovata.');
        Budget::create([
            'user_id' => $uid,
            'category_id' => $request->int('category_id'),
            'amount' => abs((float) $request->input('amount')),
            'period' => $request->string('period'),
            'year' => $request->int('year', (int) date('Y')),
            'month' => $request->string('period') === 'monthly' ? $request->int('month', (int) date('n')) : null,
        ]);
        Session::flash('success', 'Budget salvato.');
        Response::redirect('/app/budget');
    }

    public function destroy(Request $request): void
    {
        Budget::deleteOwned((int) $request->param('id'), Auth::userId());
        Session::flash('success', 'Budget eliminato.');
        Response::redirect('/app/budget');
    }
}
