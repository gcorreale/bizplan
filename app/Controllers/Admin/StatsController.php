<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\View;
use App\Models\Transaction;
use DateTimeImmutable;

final class StatsController
{
    public function index(Request $request): void
    {
        [$from, $to, $periodo] = $this->range($request);
        $focus = $request->string('tipo');
        if (!in_array($focus, ['', 'income', 'expense'], true)) {
            $focus = '';
        }
        $catalog = Transaction::globalCategoryNames();
        $selected = $this->categories($request, $catalog);
        $days = (int) (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days;
        $grain = $days <= 45 ? 'day' : ($days <= 800 ? 'month' : 'year');
        $expenseCats = Transaction::globalByCategory('expense', $from, $to, $selected);
        $incomeCats = Transaction::globalByCategory('income', $from, $to, $selected);

        View::render('admin.stats', [
            'title' => 'Statistiche',
            'filters' => [
                'periodo' => $periodo,
                'from' => $from,
                'to' => $to,
                'tipo' => $focus,
                'categorie' => $selected,
            ],
            'catalog' => $catalog,
            'grain' => $grain,
            'totals' => Transaction::globalTotals($from, $to, $selected),
            'series' => Transaction::globalSeries($from, $to, $grain, $selected),
            'expenseCats' => $this->top($expenseCats),
            'incomeCats' => $this->top($incomeCats),
            'expenseRows' => $expenseCats,
            'incomeRows' => $incomeCats,
        ], 'admin');
    }

    /** @return array{0:string,1:string,2:string} */
    private function range(Request $request): array
    {
        $periodo = $request->string('periodo');
        $allowed = ['settimana', 'mese', 'scorso', 'trimestre', 'anno', 'tutto', 'custom'];
        if (!in_array($periodo, $allowed, true)) {
            $periodo = ($request->string('from') !== '' || $request->string('to') !== '') ? 'custom' : 'mese';
        }
        $today = new DateTimeImmutable('today');
        if ($periodo === 'settimana') {
            [$from, $to] = week_containing($today->format('Y-m-d'));
        } elseif ($periodo === 'scorso') {
            $from = $today->modify('first day of last month')->format('Y-m-d');
            $to = $today->modify('last day of last month')->format('Y-m-d');
        } elseif ($periodo === 'trimestre') {
            $from = $today->modify('first day of this month')->modify('-2 months')->format('Y-m-d');
            $to = $today->modify('last day of this month')->format('Y-m-d');
        } elseif ($periodo === 'anno') {
            $from = $today->format('Y-01-01');
            $to = $today->format('Y-12-31');
        } elseif ($periodo === 'tutto') {
            $bounds = Transaction::globalDateBounds();
            $from = $bounds[0] ?? $today->format('Y-m-d');
            $to = $bounds[1] ?? $today->format('Y-m-d');
        } elseif ($periodo === 'custom') {
            $from = $this->dateOr($request->string('from'), $today->modify('first day of this month')->format('Y-m-d'));
            $to = $this->dateOr($request->string('to'), $today->format('Y-m-d'));
        } else {
            $periodo = 'mese';
            $from = $today->format('Y-m-01');
            $to = $today->format('Y-m-t');
        }
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to, $periodo];
    }

    /**
     * @param list<string> $catalog
     * @return list<string>
     */
    private function categories(Request $request, array $catalog): array
    {
        $raw = $request->input('categorie', []);
        if (!is_array($raw)) {
            $raw = [$raw];
        }
        $allowed = array_fill_keys($catalog, true);
        $selected = [];
        foreach ($raw as $item) {
            if (!is_string($item)) {
                continue;
            }
            $name = trim($item);
            if ($name !== '' && isset($allowed[$name]) && !in_array($name, $selected, true)) {
                $selected[] = $name;
            }
        }

        return $selected;
    }

    private function dateOr(string $value, string $fallback): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false) {
            return $value;
        }

        return $fallback;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function top(array $rows, int $limit = 8): array
    {
        if (count($rows) <= $limit) {
            return $rows;
        }
        $head = array_slice($rows, 0, $limit);
        $rest = 0.0;
        foreach (array_slice($rows, $limit) as $row) {
            $rest += (float) $row['total'];
        }
        if ($rest > 0) {
            $head[] = ['name' => 'Altro', 'color' => '#8A8178', 'total' => $rest];
        }

        return $head;
    }
}
