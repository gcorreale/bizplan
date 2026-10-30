<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Household;
use App\Models\Transaction;
use App\Models\User;

final class DashboardTrendTest extends DatabaseTestCase
{
    public function testSeriesCoversTwelveMonthsForTheLineChart(): void
    {
        $uid = User::create([
            'name' => 'Ada',
            'email' => 'ada-trend@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        Household::ensure($uid);
        $account = \App\Models\Account::create([
            'user_id' => $uid,
            'name' => 'Corrente',
            'type' => 'checking',
            'opening_balance' => 0,
        ]);
        Transaction::create([
            'user_id' => $uid,
            'account_id' => $account,
            'type' => 'income',
            'amount' => 1000,
            'description' => 'Stipendio',
            'occurred_on' => date('Y-m-15'),
        ]);
        Transaction::create([
            'user_id' => $uid,
            'account_id' => $account,
            'type' => 'expense',
            'amount' => 200,
            'description' => 'Spesa',
            'occurred_on' => date('Y-m-d', strtotime('first day of -2 months +10 days') ?: time()),
        ]);

        $from = date('Y-m-01', strtotime('first day of -11 months') ?: time());
        $to = date('Y-m-d');
        $series = Transaction::seriesForUsers([$uid], $from, $to, 'month', $uid);

        $this->assertCount(12, $series);
        $this->assertSame(1000.0, $series[11]['income']);
        $this->assertGreaterThan(0.0, array_sum(array_column($series, 'expense')));
    }

    public function testTrendCardRendersTwoColoredLines(): void
    {
        $trend12 = [
            ['key' => '2025-11', 'label' => 'Nov 25', 'income' => 100.0, 'expense' => 40.0],
            ['key' => '2025-12', 'label' => 'Dic 25', 'income' => 120.0, 'expense' => 50.0],
            ['key' => '2026-01', 'label' => 'Gen 26', 'income' => 0.0, 'expense' => 10.0],
        ];
        $filters = ['periodo' => 'trimestre', 'from' => '', 'to' => '', 'chi' => 'io', 'categoria' => ''];
        $scopeLabel = 'Solo i tuoi movimenti';
        $series = [];
        $grain = 'month';
        $expenseCats = [];
        $incomeCats = [];
        $expenseAverage = [];
        $income = 0;
        $expense = 0;
        $total = 0;
        $showBalance = false;
        $periodOpen = false;
        $authUser = ['id' => 1, 'show_balance' => 0];
        $shared = [];
        $categoryNames = [];
        $memberStats = [];
        $recent = [];
        $events = [];
        $budgetRows = [];
        $forecast = ['months' => [], 'planned_expense' => 0, 'planned_income' => 0, 'extra' => 0, 'average' => 0, 'upcoming' => [], 'until' => ''];
        ob_start();
        require dirname(__DIR__) . '/views/app/dashboard.php';
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('Entrate e uscite · ultimi 12 mesi', $html);
        $this->assertStringContainsString('trend-line-in', $html);
        $this->assertStringContainsString('trend-line-out', $html);
        $this->assertStringContainsString('trend-dot-in', $html);
        $this->assertStringContainsString('trend-dot-out', $html);
        $this->assertStringContainsString('class="trend-y"', $html);
        $this->assertStringContainsString('€</text>', $html);
        $this->assertStringContainsString('viewBox="0 0 640 148"', $html);
        $this->assertStringContainsString('preserveAspectRatio="none"', $html);
        $this->assertStringContainsString('width="100%"', $html);
    }
}
