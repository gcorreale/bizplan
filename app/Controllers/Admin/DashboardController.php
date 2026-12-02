<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Settings;
use App\Core\View;
use App\Models\AiUsage;
use App\Models\Page;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Visit;

final class DashboardController
{
    public function index(Request $request): void
    {
        $today = date('Y-m-d 00:00:00');
        $week = date('Y-m-d 00:00:00', strtotime('-7 days') ?: time());
        $from = date('Y-m-01');
        $to = date('Y-m-t');
        $income = Transaction::globalSum('income', $from, $to);
        $expense = Transaction::globalSum('expense', $from, $to);
        View::render('admin.dashboard', [
            'title' => 'Dashboard',
            'users' => User::count(),
            'pages' => Page::count(),
            'visitsToday' => Visit::countSince($today),
            'visitsWeek' => Visit::countSince($week),
            'uniqueWeek' => Visit::uniqueIps($week),
            'byDay' => Visit::byDay(14),
            'topPages' => Visit::topPages(8),
            'income' => $income,
            'expense' => $expense,
            'expenseCats' => Transaction::globalByCategory('expense', $from, $to),
            'aiUsage' => AiUsage::adminStats(),
            'aiKeyConfigured' => trim(Settings::get('ai_api_key', '')) !== '',
            'aiDailyLimit' => max(1, (int) Settings::get('ai_daily_limit', '40')),
            'aiEnabled' => Settings::get('ai_enabled', '0') === '1',
            'aiModel' => Settings::get('ai_model', 'gpt-4o-mini'),
        ], 'admin');
    }
}
