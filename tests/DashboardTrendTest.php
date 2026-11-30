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
            'occurred_on' => date('Y-m-d', strtotime('first day of this month') ?: time()),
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
        $series = [
            ['key' => '2026-10-20', 'label' => '20/10', 'income' => 2800.0, 'expense' => 0.0],
            ['key' => '2026-10-21', 'label' => '21/10', 'income' => 0.0, 'expense' => 40.0],
            ['key' => '2026-10-22', 'label' => '22/10', 'income' => 0.0, 'expense' => 20.0],
        ];
        $grain = 'day';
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

        $this->assertStringContainsString('Nuova scadenza', $html);
        $this->assertStringContainsString('/app/scadenze/nuova', $html);
        $this->assertStringContainsString('Nuovo movimento', $html);
        $this->assertStringContainsString('Entrate e uscite · ultimi 12 mesi', $html);
        $this->assertStringContainsString('Andamento giornaliero', $html);
        $this->assertStringContainsString('trend-line-in', $html);
        $this->assertStringContainsString('trend-line-out', $html);
        $this->assertStringContainsString('trend-dot-in', $html);
        $this->assertStringContainsString('trend-dot-out', $html);
        $this->assertStringContainsString('trend-y-scale', $html);
        $this->assertStringNotContainsString('class="trend-y"', $html);
        $this->assertStringNotContainsString('class="bars"', $html);
        $this->assertStringContainsString('viewBox="0 0 640 140"', $html);
        $this->assertStringContainsString('preserveAspectRatio="xMidYMid meet"', $html);
        $this->assertStringContainsString('Incassi', $html);
        $this->assertStringContainsString('Spese', $html);
        // Scala Y aderente al picco (~2,8k → 3k, non 5k).
        $this->assertMatchesRegularExpression(
            '/Andamento giornaliero[\s\S]*?<div class="trend-y-scale"[^>]*>\s*<span>3k €<\/span>/u',
            $html
        );
        $this->assertDoesNotMatchRegularExpression(
            '/Andamento giornaliero[\s\S]*?<div class="trend-y-scale"[^>]*>\s*<span>5k €<\/span>/u',
            $html
        );
    }
}
