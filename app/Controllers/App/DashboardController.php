<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Request;
use App\Core\View;
use App\Models\Account;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Deadline;
use App\Models\Event;
use App\Models\Household;
use App\Models\Transaction;
use App\Models\WorkReport;

final class DashboardController
{
    public function index(Request $request): void
    {
        $uid = Auth::userId();
        $shared = Household::members($uid);
        $ids = array_map(static fn (array $member): int => (int) $member['id'], $shared);
        [$from, $to, $periodo] = $this->range($request);
        [$scopeIds, $scope, $scopeLabel] = $this->scope($request->string('chi'), $uid, $shared, $ids);
        $categoryNames = Category::namesForUsers($ids);
        $category = Category::pickName($categoryNames, $request->string('categoria'));
        $today = (new \DateTimeImmutable('today'))->format('Y-m-d');
        $actualTo = $to > $today ? $today : $to;
        [$total, $balanceVisible, $balanceLabel, $balanceNote, $balanceIds] = $this->availableBalance($scopeIds, $uid, $shared, $scope, $today);
        $budgets = Budget::forUser($uid);
        $budgetRows = [];
        foreach ($budgets as $budget) {
            if ((int) $budget['year'] !== (int) date('Y')) {
                continue;
            }
            if ($budget['period'] === 'monthly' && (int) $budget['month'] !== (int) date('n')) {
                continue;
            }
            [$budgetFrom, $budgetTo] = Budget::periodRange($budget, (int) date('Y'), (int) date('n'));
            $spent = Transaction::spentLikeCategory($ids, (int) $budget['category_id'], $budgetFrom, $budgetTo, $uid);
            $budgetRows[] = [
                'budget' => $budget,
                'spent' => $spent,
                'pct' => (float) $budget['amount'] > 0 ? min(100, round($spent / (float) $budget['amount'] * 100)) : 0,
            ];
        }
        $days = (int) (new \DateTimeImmutable($from))->diff(new \DateTimeImmutable($to))->days;
        $grain = $days <= 45 ? 'day' : ($days <= 800 ? 'month' : 'year');
        $income = Transaction::sumForUsers($scopeIds, 'income', $from, $actualTo, $uid, $category);
        $expense = Transaction::sumForUsers($scopeIds, 'expense', $from, $actualTo, $uid, $category);
        $trendStart = (new \DateTimeImmutable($today))->modify('first day of this month')->modify('-11 months')->format('Y-m-d');
        $trend12 = Transaction::seriesForUsers($scopeIds, $trendStart, $today, 'month', $uid, $category);
        // Tutta l'azienda mostra ogni categoria, anche le spese segnate come nascoste.
        $categoryViewer = $scope === 'famiglia' ? 0 : $uid;
        $monthFrom = (new \DateTimeImmutable($today))->modify('first day of this month')->format('Y-m-d');
        $monthTo = (new \DateTimeImmutable($today))->modify('last day of this month')->format('Y-m-d');
        $todayStart = $today . ' 00:00:00';
        $todayEnd = $today . ' 23:59:59';
        $appointmentsToday = Event::inRange($ids, $todayStart, $todayEnd, $uid);
        $monthIncome = Transaction::sumForUsers($scopeIds, 'income', $monthFrom, min($monthTo, $today), $uid, $category);
        $reportsMonth = WorkReport::countForUsers($ids, $uid, $monthFrom, $monthTo);
        View::render('app.dashboard', [
            'title' => 'Dashboard',
            'total' => $total,
            'balanceVisible' => $balanceVisible,
            'balanceLabel' => $balanceLabel,
            'balanceNote' => $balanceNote,
            'income' => $income,
            'expense' => $expense,
            'events' => Event::upcoming($ids, $uid, 5),
            'recent' => Transaction::filtered($scopeIds, ['from' => $from, 'to' => $actualTo, 'category' => $category], 8, $uid),
            'shared' => $shared,
            'memberStats' => Transaction::byMember($scopeIds, $from, $actualTo, $uid, $category),
            'series' => Transaction::seriesForUsers($scopeIds, $from, $actualTo, $grain, $uid, $category),
            'trend12' => $trend12,
            'grain' => $grain,
            'expenseCats' => Transaction::byCategory($scopeIds, 'expense', $from, $actualTo, $categoryViewer, $category),
            'expenseAverage' => Transaction::monthlyAverageByCategory($scopeIds, 'expense', $today, 3, $categoryViewer, $category),
            'incomeCats' => Transaction::byCategory($scopeIds, 'income', $from, $actualTo, $categoryViewer, $category),
            'forecast' => Transaction::forecast($scopeIds, $today, 6, 3, $uid, $category),
            'categoryNames' => $categoryNames,
            'periodOpen' => $to > $today,
            'budgetRows' => $budgetRows,
            'filters' => [
                'periodo' => $periodo,
                'from' => $from,
                'to' => $to,
                'chi' => $scope,
                'categoria' => $category,
            ],
            'scopeLabel' => $scopeLabel,
            'selectedId' => in_array($scope, ['famiglia', 'altri'], true) ? 0 : (int) ($scopeIds[0] ?? 0),
            'currentUserId' => $uid,
            'hub' => [
                'appointmentsToday' => count($appointmentsToday),
                'nextAppointment' => $appointmentsToday[0] ?? (Event::upcoming($ids, $uid, 1)[0] ?? null),
                'activeJobs' => $reportsMonth,
                'openDeadlines' => count(Deadline::alerting($ids, $uid, $today)),
                'monthRevenue' => $monthIncome,
                'clients' => Contact::countFor($uid),
                'recentReports' => WorkReport::recent($ids, $uid, 4),
            ],
        ], 'app');
    }

    /** @return array{0:string,1:string,2:string} */
    private function range(Request $request): array
    {
        $periodo = $request->string('periodo');
        $allowed = ['settimana', 'mese', 'scorso', 'trimestre', 'semestre', 'anno', 'custom'];
        if (!in_array($periodo, $allowed, true)) {
            $periodo = ($request->string('from') !== '' || $request->string('to') !== '') ? 'custom' : 'settimana';
        }
        $today = new \DateTimeImmutable('today');
        if ($periodo === 'settimana') {
            [$from, $to] = week_containing($today->format('Y-m-d'));
        } elseif ($periodo === 'scorso') {
            $from = $today->modify('first day of last month')->format('Y-m-d');
            $to = $today->modify('last day of last month')->format('Y-m-d');
        } elseif ($periodo === 'trimestre') {
            $from = $today->modify('first day of this month')->modify('-2 months')->format('Y-m-d');
            $to = $today->modify('last day of this month')->format('Y-m-d');
        } elseif ($periodo === 'semestre') {
            $from = $today->modify('first day of this month')->modify('-5 months')->format('Y-m-d');
            $to = $today->modify('last day of this month')->format('Y-m-d');
        } elseif ($periodo === 'anno') {
            $from = $today->format('Y-01-01');
            $to = $today->format('Y-12-31');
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
     * @param list<array<string, mixed>> $shared
     * @param list<int> $ids
     * @return array{0:list<int>,1:string,2:string}
     */
    private function scope(string $chi, int $uid, array $shared, array $ids): array
    {
        if ($chi === '' || $chi === 'io') {
            return [[$uid], 'io', 'Solo i tuoi movimenti'];
        }
        if ($chi === 'famiglia') {
            return [$ids, 'famiglia', 'Tutta l\'azienda'];
        }
        if ($chi === 'altri') {
            $others = array_values(array_filter($ids, static fn (int $id): bool => $id !== $uid));

            return [$others, 'altri', 'Tutti tranne te'];
        }
        $picked = (int) $chi;
        if ($picked > 0 && in_array($picked, $ids, true) && $picked !== $uid) {
            $name = 'Questo collega';
            foreach ($shared as $member) {
                if ((int) $member['id'] === $picked) {
                    $name = (string) $member['name'];
                    break;
                }
            }

            return [[$picked], (string) $picked, 'Movimenti di ' . $name];
        }

        return [[$uid], 'io', 'Solo i tuoi movimenti'];
    }

    private function dateOr(string $value, string $fallback): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false) {
            return $value;
        }

        return $fallback;
    }

    /**
     * @param list<int> $scopeIds
     * @param list<array<string, mixed>> $shared
     * @return array{0:float,1:bool,2:string,3:string,4:list<int>}
     */
    private function availableBalance(array $scopeIds, int $uid, array $shared, string $scope, string $today): array
    {
        if ($scopeIds === []) {
            return [0.0, false, 'Non ci sono altri componenti', '', []];
        }
        $byId = [];
        foreach ($shared as $member) {
            $byId[(int) $member['id']] = $member;
        }
        $total = 0.0;
        $included = [];
        $hidden = [];
        $balanceIds = [];
        foreach ($scopeIds as $id) {
            $name = (string) ($byId[$id]['name'] ?? 'Componente');
            $shares = $id === $uid || (int) ($byId[$id]['share_balance'] ?? 0) === 1;
            if (!$shares) {
                $hidden[] = $name;
                continue;
            }
            $included[] = $name;
            $balanceIds[] = $id;
            $total += Account::availableTotal($id, $today, $uid);
        }
        $visible = $included !== [];
        if ($scope === 'io') {
            $label = 'I tuoi conti, aggiornato a oggi';
        } elseif (!$visible) {
            $label = count($hidden) === 1
                ? $hidden[0] . ' non condivide il saldo'
                : 'Nessun componente condivide il saldo';
        } elseif ($hidden === [] && $scope === 'famiglia') {
            $label = 'Conti dell\'azienda, aggiornato a oggi';
        } elseif ($hidden === [] && $scope === 'altri') {
            $label = 'Conti degli altri componenti, aggiornato a oggi';
        } elseif ($hidden === [] && count($included) === 1) {
            $label = 'Conti di ' . $included[0] . ', aggiornato a oggi';
        } else {
            $label = 'Conti di chi condivide il saldo, aggiornato a oggi';
        }
        $note = $hidden === [] ? '' : 'Non incluso: ' . implode(', ', $hidden) . '.';

        return [$total, $visible, $label, $note, $balanceIds];
    }
}
