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
        $query = mb_strtolower($request->string('q'));
        $days = (int) (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days;
        $grain = $days <= 45 ? 'day' : ($days <= 800 ? 'month' : 'year');
        $expenseCats = $this->matchName(Transaction::globalByCategory('expense', $from, $to), $query);
        $incomeCats = $this->matchName(Transaction::globalByCategory('income', $from, $to), $query);

        View::render('admin.stats', [
            'title' => 'Statistiche',
            'filters' => [
                'periodo' => $periodo,
                'from' => $from,
                'to' => $to,
                'tipo' => $focus,
                'q' => $request->string('q'),
            ],
            'grain' => $grain,
            'totals' => Transaction::globalTotals($from, $to),
            'series' => Transaction::globalSeries($from, $to, $grain),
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
        $allowed = ['mese', 'scorso', 'trimestre', 'anno', 'tutto', 'custom'];
        if (!in_array($periodo, $allowed, true)) {
            $periodo = ($request->string('from') !== '' || $request->string('to') !== '') ? 'custom' : 'mese';
        }
        $today = new DateTimeImmutable('today');
        if ($periodo === 'scorso') {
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
    private function matchName(array $rows, string $query): array
    {
        if ($query === '') {
            return $rows;
        }

        return array_values(array_filter(
            $rows,
            static fn (array $row): bool => str_contains(mb_strtolower((string) $row['name']), $query)
        ));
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
