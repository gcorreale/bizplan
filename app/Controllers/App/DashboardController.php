<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Request;
use App\Core\View;
use App\Models\Account;
use App\Models\Budget;
use App\Models\Event;
use App\Models\Household;
use App\Models\Transaction;

final class DashboardController
{
    public function index(Request $request): void
    {
        $uid = Auth::userId();
        $ids = Household::memberIds($uid);
        $from = date('Y-m-01');
        $to = date('Y-m-t');
        $accounts = Account::forUser($uid);
        $balances = [];
        $total = 0.0;
        foreach ($accounts as $account) {
            if ((int) $account['is_archived'] === 1) {
                continue;
            }
            $bal = Account::balance((int) $account['id'], $uid);
            $balances[] = ['account' => $account, 'balance' => $bal];
            $total += $bal;
        }
        $budgets = Budget::forUser($uid);
        $budgetRows = [];
        foreach ($budgets as $budget) {
            if ((int) $budget['year'] !== (int) date('Y')) {
                continue;
            }
            if ($budget['period'] === 'monthly' && (int) $budget['month'] !== (int) date('n')) {
                continue;
            }
            $spent = Transaction::spentInCategory($uid, (int) $budget['category_id'], $from, $to);
            $budgetRows[] = [
                'budget' => $budget,
                'spent' => $spent,
                'pct' => (float) $budget['amount'] > 0 ? min(100, round($spent / (float) $budget['amount'] * 100)) : 0,
            ];
        }
        $income = Transaction::sumForUsers($ids, 'income', $from, $to);
        $expense = Transaction::sumForUsers($ids, 'expense', $from, $to);
        View::render('app.dashboard', [
            'title' => 'Panoramica',
            'balances' => $balances,
            'total' => $total,
            'income' => $income,
            'expense' => $expense,
            'balanceMonth' => $income - $expense,
            'events' => Event::upcoming($uid, 5),
            'recent' => Transaction::recentForUsers($ids, 8),
            'shared' => Household::members($uid),
            'memberStats' => Transaction::byMember($ids, $from, $to),
            'monthly' => Transaction::monthly($ids, 6),
            'expenseCats' => Transaction::byCategory($ids, 'expense', $from, $to),
            'budgetRows' => $budgetRows,
        ], 'app');
    }
}
