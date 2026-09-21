<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Request;
use App\Core\View;
use App\Models\Account;
use App\Models\Budget;
use App\Models\Event;
use App\Models\FamilyMember;
use App\Models\Transaction;

final class DashboardController
{
    public function index(Request $request): void
    {
        $uid = Auth::userId();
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
        View::render('app.dashboard', [
            'title' => 'Panoramica',
            'balances' => $balances,
            'total' => $total,
            'income' => Transaction::sumForPeriod($uid, 'income', $from, $to),
            'expense' => Transaction::sumForPeriod($uid, 'expense', $from, $to),
            'events' => Event::upcoming($uid, 6),
            'recent' => Transaction::recent($uid, 8),
            'members' => FamilyMember::forUser($uid),
            'budgetRows' => $budgetRows,
        ], 'app');
    }
}
