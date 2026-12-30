<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Account;
use App\Models\CommercialDoc;
use App\Models\Household;
use App\Models\HouseholdAccess;
use App\Models\User;
use DateInterval;
use DateTimeImmutable;

/**
 * Calcoli deterministici delle previsioni.
 * Legge conti, movimenti, scadenze, fatture, incassi, preventivi e rapportini.
 * Non modifica quei dati.
 */
final class CashForecast
{
    public static function canSeeFinances(int $userId, ?array $user = null): bool
    {
        if ($userId < 1) {
            return false;
        }
        $user ??= User::find($userId);
        if ($user === null) {
            return false;
        }
        $sections = ['transactions', 'invoices', 'ledgers', 'deadlines'];
        $any = false;
        foreach ($sections as $section) {
            if (HouseholdAccess::can($userId, $section, HouseholdAccess::ACTION_VIEW)) {
                $any = true;
                break;
            }
        }

        return $any;
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public static function snapshot(int $userId, array $options = []): array
    {
        $user = User::find($userId) ?? ['id' => $userId];
        $hid = Household::ensure($userId);
        $settings = ForecastStore::settings($userId);
        $asOf = self::dateOr((string) ($options['as_of'] ?? ''), date('Y-m-d'));
        $horizon = (int) ($options['horizon'] ?? $settings['horizon_days']);
        if (!in_array($horizon, [30, 60, 90], true)) {
            $horizon = 30;
        }
        $view = (string) ($options['collection_view'] ?? $settings['collection_view']);
        if ($view !== 'realistic') {
            $view = 'due';
        }
        $accountIds = $options['account_ids'] ?? $settings['account_ids'];
        if (!is_array($accountIds) || $accountIds === []) {
            $accountIds = self::defaultAccountIds($userId);
        }
        $accountIds = self::ownedAccountIds($userId, $accountIds);
        $opening = self::openingBalance($userId, $accountIds, $asOf);
        $memberIds = Household::memberIds($userId);
        $delays = self::paymentDelays($hid, $memberIds);
        $quotes = self::quoteStats($hid, $memberIds, $asOf, (bool) ($options['include_open_quotes'] ?? $settings['include_open_quotes']));
        $items = self::baseItems($userId, $hid, $memberIds, $user, $accountIds, $asOf, $horizon, $view, $delays, $quotes);
        $scenarioId = (int) ($options['scenario_id'] ?? 0);
        $baseSeries = self::series($opening, $asOf, $horizon, $items);
        $scenarioSeries = null;
        $scenarioItems = $items;
        if ($scenarioId > 0) {
            $scenarioItems = self::applyScenario($items, ForecastStore::scenarioItems($userId, $scenarioId), $asOf, $horizon);
            $scenarioSeries = self::series($opening, $asOf, $horizon, $scenarioItems);
        }
        $active = $scenarioSeries ?? $baseSeries;
        $min = self::minimum($active);
        $threshold = (string) $settings['alert_threshold'];
        $alert = DecimalMoney::cmp($threshold, '0', 2) > 0
            && DecimalMoney::cmp((string) $min['balance'], $threshold, 2) < 0;
        $day = self::dateOr((string) ($options['day'] ?? ''), '');
        $dayItems = [];
        if ($day !== '') {
            foreach ($scenarioId > 0 ? $scenarioItems : $items as $item) {
                if ((string) $item['on'] === $day) {
                    $dayItems[] = $item;
                }
            }
        }
        $history = self::historyNotes($hid, $memberIds, $delays, $quotes);
        $tax = self::taxAccrual($userId, $hid, $asOf, $settings);
        $jobs = self::jobMargins($userId, $hid, $memberIds, $user, $settings);
        $free = DecimalMoney::sub((string) $min['balance'], (string) $tax['accrual'], 2);

        return [
            'as_of' => $asOf,
            'horizon' => $horizon,
            'collection_view' => $view,
            'account_ids' => $accountIds,
            'opening' => $opening,
            'items' => $items,
            'series' => $baseSeries,
            'scenario_series' => $scenarioSeries,
            'scenario_id' => $scenarioId,
            'min_balance' => $min['balance'],
            'min_date' => $min['date'],
            'alert' => $alert,
            'alert_threshold' => $threshold,
            'day' => $day,
            'day_items' => $dayItems,
            'overdue' => self::overdueInvoices($hid, $memberIds, $user, $asOf),
            'delays' => $delays,
            'quotes' => $quotes,
            'history' => $history,
            'recurring_suggestions' => self::suggestRecurring($userId, $hid, $asOf),
            'recurring' => ForecastStore::recurring($userId),
            'tax' => $tax,
            'free_liquidity' => $free,
            'jobs' => $jobs,
            'jobs_source' => self::jobsTable() !== null ? 'commesse' : 'rapportini',
            'settings' => $settings,
            'horizon_balances' => [
                30 => self::balanceOn($baseSeries, $asOf, 30),
                60 => self::balanceOn(self::series($opening, $asOf, 60, self::baseItems($userId, $hid, $memberIds, $user, $accountIds, $asOf, 60, $view, $delays, $quotes)), $asOf, 60),
                90 => self::balanceOn(self::series($opening, $asOf, 90, self::baseItems($userId, $hid, $memberIds, $user, $accountIds, $asOf, 90, $view, $delays, $quotes)), $asOf, 90),
            ],
        ];
    }

    /**
     * @param list<int> $memberIds
     * @return array{company_avg:float,company_count:int,customers:array<string, array{avg:float,count:int,source:string}>}
     */
    public static function paymentDelays(int $householdId, array $memberIds): array
    {
        $customers = [];
        $all = [];
        if ($memberIds === [] || !Database::tableExists('invoice_collections')) {
            return ['company_avg' => 0.0, 'company_count' => 0, 'customers' => []];
        }
        $in = implode(',', array_fill(0, count($memberIds), '?'));
        $rows = Database::fetchAll(
            "SELECT c.collected_on, c.amount, c.reversed_amount, d.payment_due_on, d.doc_date, d.customer_name, d.contact_id
             FROM invoice_collections c
             INNER JOIN commercial_docs d ON d.id = c.commercial_doc_id
             WHERE c.household_id = ? AND d.user_id IN ($in) AND COALESCE(c.reversed, 0) = 0",
            [$householdId, ...$memberIds]
        );
        foreach ($rows as $row) {
            $due = (string) ($row['payment_due_on'] ?? '');
            if ($due === '') {
                $due = (string) ($row['doc_date'] ?? '');
            }
            $paid = (string) ($row['collected_on'] ?? '');
            if ($due === '' || $paid === '') {
                continue;
            }
            $delay = self::dayDiff($due, $paid);
            $key = self::customerKey($row);
            $customers[$key]['delays'][] = $delay;
            $all[] = $delay;
        }
        $companyCount = count($all);
        $companyAvg = $companyCount > 0 ? array_sum($all) / $companyCount : 0.0;
        $out = [];
        foreach ($customers as $key => $pack) {
            $count = count($pack['delays']);
            if ($count >= 3) {
                $out[$key] = [
                    'avg' => round(array_sum($pack['delays']) / $count, 1),
                    'count' => $count,
                    'source' => 'cliente',
                ];
            } elseif ($companyCount > 0) {
                $out[$key] = [
                    'avg' => round($companyAvg, 1),
                    'count' => $count,
                    'source' => 'azienda',
                ];
            } else {
                $out[$key] = ['avg' => 0.0, 'count' => $count, 'source' => 'nessuno'];
            }
        }

        return [
            'company_avg' => round($companyAvg, 1),
            'company_count' => $companyCount,
            'customers' => $out,
        ];
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public static function taxAccrual(int $userId, int $householdId, string $asOf, array $settings): array
    {
        $profile = Household::fiscalProfile($userId);
        $regime = strtoupper(trim((string) ($profile['tax_regime'] ?? '')));
        $forfettario = $regime === 'RF19';
        $period = ((string) ($settings['vat_period'] ?? 'monthly')) === 'quarterly' ? 'quarterly' : 'monthly';
        [$from, $to, $periodKey] = self::periodBounds($asOf, $period);
        if ($forfettario) {
            $collected = self::collectionsBetween($householdId, $from, $to);
            $coeff = DecimalMoney::of((string) ($settings['tax_profit_coeff'] ?? '0'), 4);
            $taxRate = DecimalMoney::of((string) ($settings['tax_rate'] ?? '0'), 4);
            $contrib = DecimalMoney::of((string) ($settings['tax_contrib_rate'] ?? '0'), 4);
            $income = DecimalMoney::round2(DecimalMoney::mul($collected, $coeff, 8));
            $tax = DecimalMoney::round2(DecimalMoney::mul($income, $taxRate, 8));
            $contribAmt = DecimalMoney::round2(DecimalMoney::mul($income, $contrib, 8));
            $accrual = DecimalMoney::add($tax, $contribAmt, 2);

            return [
                'regime' => 'forfettario',
                'period' => $period,
                'period_key' => $periodKey,
                'from' => $from,
                'to' => $to,
                'collections' => $collected,
                'taxable_income' => $income,
                'tax' => $tax,
                'contributions' => $contribAmt,
                'vat_debit' => '0.00',
                'vat_credit' => '0.00',
                'accrual' => $accrual,
                'note' => 'Stima da verificare con il commercialista.',
            ];
        }
        $debit = self::vatDebit($householdId, $from, $to, $userId);
        $credit = ForecastStore::vatCredit($householdId, $periodKey);
        $accrual = DecimalMoney::sub($debit, $credit, 2);
        if (DecimalMoney::cmp($accrual, '0', 2) < 0) {
            $accrual = '0.00';
        }

        return [
            'regime' => 'ordinario',
            'period' => $period,
            'period_key' => $periodKey,
            'from' => $from,
            'to' => $to,
            'collections' => self::collectionsBetween($householdId, $from, $to),
            'taxable_income' => '0.00',
            'tax' => '0.00',
            'contributions' => '0.00',
            'vat_debit' => $debit,
            'vat_credit' => $credit,
            'accrual' => $accrual,
            'note' => 'Stima da verificare con il commercialista.',
        ];
    }

    /**
     * @param list<int> $memberIds
     * @param array<string, mixed> $user
     * @param array<string, mixed> $settings
     * @return list<array<string, mixed>>
     */
    public static function jobMargins(int $userId, int $householdId, array $memberIds, array $user, array $settings): array
    {
        $jobsTable = self::jobsTable();
        $rates = ForecastStore::hourlyRates($householdId);
        $materials = ForecastStore::materialCosts($householdId);
        $defaultRate = DecimalMoney::round2((string) ($settings['default_hourly_cost'] ?? '0'));
        $threshold = DecimalMoney::round2((string) ($settings['margin_threshold'] ?? '0'));
        $groups = [];
        $jobIdToKey = [];
        if ($jobsTable === 'jobs') {
            foreach (\App\Models\Job::listed($householdId, $userId) as $job) {
                $jobId = (int) ($job['id'] ?? 0);
                if ($jobId < 1) {
                    continue;
                }
                $key = 'job-' . $jobId;
                $label = trim((string) ($job['customer_name'] ?? ''));
                $site = trim((string) ($job['site_address'] ?? ''));
                if ($site !== '') {
                    $label .= ($label !== '' ? ' · ' : '') . $site;
                }
                $groups[$key] = [
                    'key' => $key,
                    'label' => $label !== '' ? $label : ('Commessa #' . $jobId),
                    'client' => trim((string) ($job['customer_name'] ?? '')),
                    'job_id' => $jobId,
                    'job_number' => '',
                    'reports' => [],
                ];
                $jobIdToKey[$jobId] = $key;
            }
        }
        if ($memberIds !== []) {
            $in = implode(',', array_fill(0, count($memberIds), '?'));
            $reports = Database::fetchAll(
                "SELECT * FROM work_reports WHERE user_id IN ($in)",
                $memberIds
            );
            foreach ($reports as $report) {
                $owner = (int) ($report['user_id'] ?? 0);
                $shared = (int) ($report['shared_with_family'] ?? 0) === 1;
                if (!HouseholdAccess::canViewRecord($userId, $owner, 'work_reports', $shared)
                    && !HouseholdAccess::isPrincipalOf($userId, $owner)
                ) {
                    continue;
                }
                $reportJobId = (int) ($report['job_id'] ?? 0);
                if ($reportJobId > 0) {
                    if (!isset($jobIdToKey[$reportJobId])) {
                        continue;
                    }
                    $key = $jobIdToKey[$reportJobId];
                    $groups[$key]['reports'][] = $report;
                    if ($groups[$key]['job_number'] === '') {
                        $groups[$key]['job_number'] = trim((string) ($report['job_number'] ?? ''));
                    }
                    continue;
                }
                $key = trim((string) ($report['job_number'] ?? ''));
                if ($key === '') {
                    continue;
                }
                if (!isset($groups[$key])) {
                    $groups[$key] = [
                        'key' => $key,
                        'label' => $key,
                        'client' => trim((string) ($report['client_name'] ?? '')),
                        'job_id' => 0,
                        'job_number' => $key,
                        'reports' => [],
                    ];
                }
                if ($groups[$key]['client'] === '') {
                    $groups[$key]['client'] = trim((string) ($report['client_name'] ?? ''));
                }
                $groups[$key]['reports'][] = $report;
            }
        }
        $out = [];
        foreach ($groups as $group) {
            $reports = $group['reports'] ?? [];
            $labor = '0.00';
            $materialCost = '0.00';
            $hours = '0.00';
            foreach ($reports as $report) {
                $lines = \App\Models\WorkReport::decodeLines($report);
                foreach ($lines['personnel'] as $row) {
                    $count = DecimalMoney::of((string) ($row['count'] ?? '1'), 4);
                    $hrs = DecimalMoney::of((string) ($row['hours'] ?? '0'), 4);
                    $qtyHours = DecimalMoney::mul($count, $hrs, 4);
                    $hours = DecimalMoney::add($hours, $qtyHours, 4);
                    $role = trim((string) ($row['role'] ?? ''));
                    $rate = $rates[$role] ?? $defaultRate;
                    $labor = DecimalMoney::add($labor, DecimalMoney::round2(DecimalMoney::mul($qtyHours, $rate, 8)), 2);
                }
                foreach ($lines['materials'] as $row) {
                    $desc = trim((string) ($row['description'] ?? ''));
                    $qty = DecimalMoney::of((string) ($row['quantity'] ?? '0'), 4);
                    $unit = self::materialUnitCost($householdId, $desc, $materials);
                    $materialCost = DecimalMoney::add(
                        $materialCost,
                        DecimalMoney::round2(DecimalMoney::mul($qty, $unit, 8)),
                        2
                    );
                }
            }
            $linked = self::linkedExpenses(
                $memberIds,
                (int) ($group['job_id'] ?? 0),
                (string) (($group['job_number'] ?? '') !== '' ? $group['job_number'] : $group['key']),
                $userId
            );
            $cost = DecimalMoney::add(DecimalMoney::add($labor, $materialCost, 2), $linked, 2);
            $revenue = self::jobRevenue(
                $householdId,
                $memberIds,
                (string) $group['client'],
                (string) (($group['job_number'] ?? '') !== '' ? $group['job_number'] : $group['key']),
                (int) $group['job_id']
            );
            $actualMargin = DecimalMoney::sub($revenue['actual'], $cost, 2);
            $expectedMargin = DecimalMoney::sub($revenue['expected'], $cost, 2);
            $warn = DecimalMoney::cmp($threshold, '0', 2) > 0
                && (DecimalMoney::cmp($actualMargin, $threshold, 2) < 0 || DecimalMoney::cmp($expectedMargin, $threshold, 2) < 0);
            if ($reports === []
                && DecimalMoney::cmp($cost, '0', 2) === 0
                && DecimalMoney::cmp($revenue['expected'], '0', 2) === 0
                && DecimalMoney::cmp($revenue['actual'], '0', 2) === 0
            ) {
                continue;
            }
            $out[] = [
                'key' => $group['key'],
                'label' => $group['label'],
                'client' => $group['client'],
                'hours' => $hours,
                'labor' => $labor,
                'materials' => $materialCost,
                'expenses' => $linked,
                'cost' => $cost,
                'expected_revenue' => $revenue['expected'],
                'actual_revenue' => $revenue['actual'],
                'expected_margin' => $expectedMargin,
                'actual_margin' => $actualMargin,
                'warn' => $warn,
                'source' => ((int) ($group['job_id'] ?? 0) > 0) ? 'commesse' : 'rapportini',
            ];
        }
        usort($out, static fn (array $a, array $b): int => strcmp((string) $a['label'], (string) $b['label']));

        return $out;
    }

    /** @return array<string, mixed> */
    public static function weeklyDigest(int $userId, ?string $asOf = null): array
    {
        $snap = self::snapshot($userId, ['as_of' => $asOf ?? date('Y-m-d'), 'horizon' => 30]);
        $late = [];
        foreach ($snap['overdue'] as $row) {
            if (!empty($row['excluded'])) {
                continue;
            }
            $late[] = $row;
        }
        $low = [];
        foreach ($snap['jobs'] as $job) {
            if (!empty($job['warn'])) {
                $low[] = $job;
            }
        }
        $inflows = '0.00';
        foreach ($snap['items'] as $item) {
            if (($item['direction'] ?? '') === 'in') {
                $inflows = DecimalMoney::add($inflows, (string) $item['amount'], 2);
            }
        }

        return [
            'balance_30' => $snap['horizon_balances'][30],
            'expected_collections' => $inflows,
            'late_customers' => $late,
            'alert' => $snap['alert'],
            'min_balance' => $snap['min_balance'],
            'min_date' => $snap['min_date'],
            'low_margin_jobs' => $low,
            'history' => $snap['history'],
        ];
    }

    /** @return list<int> */
    private static function defaultAccountIds(int $userId): array
    {
        $ids = [];
        foreach (Account::forUser($userId) as $account) {
            if ((int) ($account['is_archived'] ?? 0) === 1) {
                continue;
            }
            $ids[] = (int) $account['id'];
        }

        return $ids;
    }

    /**
     * @param list<int|string> $ids
     * @return list<int>
     */
    private static function ownedAccountIds(int $userId, array $ids): array
    {
        $owned = [];
        foreach (Account::forUser($userId) as $account) {
            $owned[(int) $account['id']] = true;
        }
        $out = [];
        foreach ($ids as $id) {
            $id = (int) $id;
            if (isset($owned[$id])) {
                $out[] = $id;
            }
        }

        return $out !== [] ? $out : self::defaultAccountIds($userId);
    }

    /** @param list<int> $accountIds */
    private static function openingBalance(int $userId, array $accountIds, string $asOf): string
    {
        $total = '0.00';
        foreach ($accountIds as $id) {
            $total = DecimalMoney::add($total, DecimalMoney::round2((string) Account::balance($id, $userId, $asOf, $userId)), 2);
        }

        return $total;
    }

    /**
     * @param list<int> $memberIds
     * @param array<string, mixed> $user
     * @param list<int> $accountIds
     * @param array<string, mixed> $delays
     * @param array<string, mixed> $quotes
     * @return list<array<string, mixed>>
     */
    private static function baseItems(
        int $userId,
        int $hid,
        array $memberIds,
        array $user,
        array $accountIds,
        string $asOf,
        int $horizon,
        string $view,
        array $delays,
        array $quotes
    ): array {
        $end = self::addDays($asOf, $horizon);
        $items = [];
        $seenDocs = [];
        foreach (self::openInvoices($hid, $memberIds, $user) as $invoice) {
            $docId = (int) $invoice['id'];
            $seenDocs[$docId] = true;
            $override = ForecastStore::invoiceOverrides($hid)[$docId] ?? null;
            if ($override !== null && (int) ($override['excluded'] ?? 0) === 1) {
                continue;
            }
            $remaining = (string) $invoice['amount_remaining'];
            if (DecimalMoney::cmp($remaining, '0', 2) <= 0) {
                continue;
            }
            $due = (string) ($invoice['payment_due_on'] ?? '');
            if ($due === '') {
                $due = (string) ($invoice['doc_date'] ?? $asOf);
            }
            $overdue = $due < $asOf;
            $expected = $due;
            if ($override !== null && trim((string) ($override['expected_on'] ?? '')) !== '') {
                $expected = (string) $override['expected_on'];
            } elseif ($view === 'realistic') {
                $key = self::customerKey($invoice);
                $avg = (float) ($delays['customers'][$key]['avg'] ?? $delays['company_avg'] ?? 0);
                if (($delays['customers'][$key]['count'] ?? 0) < 3 && (int) ($delays['company_count'] ?? 0) === 0) {
                    $avg = 0;
                }
                $expected = self::addDays($due, (int) round($avg));
            }
            if ($overdue && ($override === null || trim((string) ($override['expected_on'] ?? '')) === '')) {
                continue;
            }
            if ($expected < $asOf || $expected > $end) {
                continue;
            }
            $items[] = self::item(
                'invoice:' . $docId,
                'in',
                $remaining,
                $expected,
                'Incasso fattura ' . (string) ($invoice['number'] ?? $docId),
                'invoice'
            );
        }

        $overrides = ForecastStore::invoiceOverrides($hid);
        unset($overrides);

        if ($memberIds !== []) {
            $in = implode(',', array_fill(0, count($memberIds), '?'));
            $deadlines = Database::fetchAll(
                "SELECT * FROM deadlines
                 WHERE user_id IN ($in) AND COALESCE(is_completed, 0) = 0 AND COALESCE(is_active, 1) = 1
                   AND COALESCE(is_archived, 0) = 0 AND amount IS NOT NULL AND amount > 0",
                $memberIds
            );
            foreach ($deadlines as $deadline) {
                $owner = (int) ($deadline['user_id'] ?? 0);
                $shared = (int) ($deadline['shared_with_family'] ?? 0) === 1;
                if ($owner !== $userId && !$shared && !HouseholdAccess::isPrincipalOf($userId, $owner)) {
                    continue;
                }
                if ($owner !== $userId && $shared && !HouseholdAccess::can($userId, 'deadlines', 'view')) {
                    continue;
                }
                $docId = (int) ($deadline['commercial_doc_id'] ?? 0);
                if ($docId > 0 && isset($seenDocs[$docId])) {
                    continue;
                }
                $due = (string) ($deadline['due_on'] ?? '');
                if ($due === '' || $due < $asOf || $due > $end) {
                    continue;
                }
                $type = strtolower(trim((string) ($deadline['recipient_type'] ?? '')));
                $direction = $type === 'cliente' ? 'in' : 'out';
                $items[] = self::item(
                    'deadline:' . (int) $deadline['id'],
                    $direction,
                    DecimalMoney::round2((string) $deadline['amount']),
                    $due,
                    (string) ($deadline['title'] ?? 'Scadenza'),
                    $docId > 0 ? 'invoice-deadline' : 'deadline'
                );
            }
        }

        if ($accountIds !== []) {
            $inAcc = implode(',', array_fill(0, count($accountIds), '?'));
            $future = Database::fetchAll(
                "SELECT * FROM transactions
                 WHERE user_id = ? AND account_id IN ($inAcc) AND occurred_on > ? AND occurred_on <= ?
                   AND type IN ('income', 'expense')",
                [$userId, ...$accountIds, $asOf, $end]
            );
            foreach ($future as $tx) {
                if ((int) ($tx['commercial_doc_id'] ?? 0) > 0) {
                    continue;
                }
                $direction = ((string) $tx['type'] === 'income') ? 'in' : 'out';
                $items[] = self::item(
                    'tx:' . (int) $tx['id'],
                    $direction,
                    DecimalMoney::round2((string) $tx['amount']),
                    (string) $tx['occurred_on'],
                    (string) (($tx['description'] ?? '') !== '' ? $tx['description'] : 'Movimento previsto'),
                    'transaction'
                );
            }
        }

        foreach (ForecastStore::recurring($userId) as $rec) {
            if ((int) ($rec['confirmed'] ?? 0) !== 1) {
                continue;
            }
            foreach (self::recurringDates($rec, $asOf, $end) as $on) {
                if (self::overlapsExisting($items, $rec, $on)) {
                    continue;
                }
                $items[] = self::item(
                    'recurring:' . (int) $rec['id'] . ':' . $on,
                    ((string) $rec['direction'] === 'in') ? 'in' : 'out',
                    DecimalMoney::round2((string) $rec['amount']),
                    $on,
                    (string) $rec['title'],
                    'recurring'
                );
            }
        }

        if (!empty($quotes['include_open'])) {
            foreach ($quotes['open'] as $quote) {
                $weighted = (string) $quote['weighted'];
                if (DecimalMoney::cmp($weighted, '0', 2) <= 0) {
                    continue;
                }
                $on = self::addDays((string) ($quote['doc_date'] ?? $asOf), 30);
                if ($on < $asOf) {
                    $on = $asOf;
                }
                if ($on > $end) {
                    continue;
                }
                if (self::quoteAlreadyOrdered($hid, $quote)) {
                    continue;
                }
                $items[] = self::item(
                    'quote:' . (int) $quote['id'],
                    'in',
                    $weighted,
                    $on,
                    'Preventivo pesato ' . (string) ($quote['number'] ?? $quote['id']),
                    'quote'
                );
            }
        }

        return $items;
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return list<array{date:string,balance:string,in:string,out:string}>
     */
    private static function series(string $opening, string $asOf, int $horizon, array $items): array
    {
        $byDay = [];
        foreach ($items as $item) {
            $on = (string) $item['on'];
            $byDay[$on][] = $item;
        }
        $balance = $opening;
        $out = [];
        for ($i = 0; $i <= $horizon; $i++) {
            $date = self::addDays($asOf, $i);
            $in = '0.00';
            $exp = '0.00';
            foreach ($byDay[$date] ?? [] as $item) {
                if (($item['direction'] ?? '') === 'in') {
                    $in = DecimalMoney::add($in, (string) $item['amount'], 2);
                    $balance = DecimalMoney::add($balance, (string) $item['amount'], 2);
                } else {
                    $exp = DecimalMoney::add($exp, (string) $item['amount'], 2);
                    $balance = DecimalMoney::sub($balance, (string) $item['amount'], 2);
                }
            }
            $out[] = ['date' => $date, 'balance' => $balance, 'in' => $in, 'out' => $exp];
        }

        return $out;
    }

    /**
     * @param list<array{date:string,balance:string}> $series
     * @return array{balance:string,date:string}
     */
    private static function minimum(array $series): array
    {
        $min = $series[0]['balance'] ?? '0.00';
        $date = $series[0]['date'] ?? date('Y-m-d');
        foreach ($series as $row) {
            if (DecimalMoney::cmp((string) $row['balance'], $min, 2) < 0) {
                $min = (string) $row['balance'];
                $date = (string) $row['date'];
            }
        }

        return ['balance' => $min, 'date' => $date];
    }

    /**
     * @param list<array{date:string,balance:string}> $series
     */
    private static function balanceOn(array $series, string $asOf, int $days): string
    {
        $target = self::addDays($asOf, $days);
        $last = $series[0]['balance'] ?? '0.00';
        foreach ($series as $row) {
            $last = (string) $row['balance'];
            if ((string) $row['date'] === $target) {
                return $last;
            }
        }

        return $last;
    }

    /**
     * @param list<array<string, mixed>> $items
     * @param list<array<string, mixed>> $scenario
     * @return list<array<string, mixed>>
     */
    private static function applyScenario(array $items, array $scenario, string $asOf, int $horizon): array
    {
        $end = self::addDays($asOf, $horizon);
        $exclude = [];
        $moves = [];
        foreach ($scenario as $row) {
            $kind = (string) ($row['kind'] ?? '');
            $key = (string) ($row['source_key'] ?? '');
            if ($kind === 'exclude' && $key !== '') {
                $exclude[$key] = true;
            }
            if ($kind === 'move' && $key !== '') {
                $moves[$key] = (string) ($row['on_date'] ?? '');
            }
        }
        $out = [];
        foreach ($items as $item) {
            $key = (string) $item['key'];
            if (isset($exclude[$key])) {
                continue;
            }
            if (isset($moves[$key]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $moves[$key]) === 1) {
                $item['on'] = $moves[$key];
            }
            if ((string) $item['on'] < $asOf || (string) $item['on'] > $end) {
                continue;
            }
            $out[] = $item;
        }
        foreach ($scenario as $row) {
            $kind = (string) ($row['kind'] ?? '');
            if ($kind !== 'add_in' && $kind !== 'add_out') {
                continue;
            }
            $start = (string) ($row['on_date'] ?? '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) !== 1) {
                continue;
            }
            $cadence = (string) ($row['cadence'] ?? 'once');
            $dates = $cadence === 'once' ? [$start] : self::cadenceDates($start, $cadence, $asOf, $end);
            foreach ($dates as $on) {
                if ($on < $asOf || $on > $end) {
                    continue;
                }
                $out[] = self::item(
                    'scenario:' . (int) $row['id'] . ':' . $on,
                    $kind === 'add_in' ? 'in' : 'out',
                    DecimalMoney::round2((string) $row['amount']),
                    $on,
                    (string) (($row['title'] ?? '') !== '' ? $row['title'] : 'Voce scenario'),
                    'scenario'
                );
            }
        }

        return $out;
    }

    /**
     * @param list<int> $memberIds
     * @param array<string, mixed> $user
     * @return list<array<string, mixed>>
     */
    private static function openInvoices(int $hid, array $memberIds, array $user): array
    {
        if ($memberIds === [] || !HouseholdAccess::can((int) $user['id'], 'invoices', 'view')) {
            if ($memberIds === []) {
                return [];
            }
        }
        $visible = HouseholdAccess::visibleMemberIds((int) $user['id'], 'invoices');
        $ids = array_values(array_intersect($memberIds, $visible !== [] ? $visible : $memberIds));
        if ($ids === []) {
            $ids = [(int) $user['id']];
        }
        $rows = InvoiceCollections::ledger($ids, $hid);
        $out = [];
        foreach ($rows as $row) {
            if (CommercialDoc::normalizeDocumentType((string) ($row['document_type'] ?? 'TD01')) === 'TD04') {
                continue;
            }
            if (DecimalMoney::cmp((string) ($row['amount_remaining'] ?? '0'), '0', 2) <= 0) {
                continue;
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * @param list<int> $memberIds
     * @param array<string, mixed> $user
     * @return list<array<string, mixed>>
     */
    private static function overdueInvoices(int $hid, array $memberIds, array $user, string $asOf): array
    {
        $overrides = ForecastStore::invoiceOverrides($hid);
        $out = [];
        foreach (self::openInvoices($hid, $memberIds, $user) as $invoice) {
            $due = (string) ($invoice['payment_due_on'] ?? '');
            if ($due === '') {
                $due = (string) ($invoice['doc_date'] ?? '');
            }
            if ($due === '' || $due >= $asOf) {
                continue;
            }
            $ov = $overrides[(int) $invoice['id']] ?? null;
            $out[] = [
                'id' => (int) $invoice['id'],
                'number' => (string) ($invoice['number'] ?? ''),
                'customer' => (string) ($invoice['customer_name'] ?? ''),
                'due_on' => $due,
                'remaining' => (string) $invoice['amount_remaining'],
                'expected_on' => (string) ($ov['expected_on'] ?? ''),
                'excluded' => (int) ($ov['excluded'] ?? 0) === 1,
            ];
        }

        return $out;
    }

    /**
     * @param list<int> $memberIds
     * @return array<string, mixed>
     */
    private static function quoteStats(int $hid, array $memberIds, string $asOf, bool $includeOpen): array
    {
        $from = self::addDays($asOf, -365);
        $closed = 0;
        $accepted = 0;
        $open = [];
        if ($memberIds !== []) {
            $in = implode(',', array_fill(0, count($memberIds), '?'));
            $rows = Database::fetchAll(
                "SELECT * FROM commercial_docs WHERE household_id = ? AND kind = 'quote' AND user_id IN ($in) AND doc_date >= ?",
                [$hid, ...$memberIds, $from]
            );
            foreach ($rows as $row) {
                $status = (string) ($row['status'] ?? '');
                if (in_array($status, ['confermato', 'pagato', 'annullato'], true)) {
                    $closed++;
                    if (in_array($status, ['confermato', 'pagato'], true)) {
                        $accepted++;
                    }
                } elseif (in_array($status, ['bozza', 'inviato'], true)) {
                    $open[] = $row;
                }
            }
        }
        $rate = $closed > 0 ? $accepted / $closed : 0.0;
        $openOut = [];
        foreach ($open as $row) {
            $total = DecimalMoney::round2((string) ($row['total_amount'] ?? '0'));
            $weighted = DecimalMoney::round2(DecimalMoney::mul($total, DecimalMoney::of((string) $rate, 4), 8));
            $openOut[] = [
                'id' => (int) $row['id'],
                'number' => (string) ($row['number'] ?? ''),
                'customer' => (string) ($row['customer_name'] ?? ''),
                'doc_date' => (string) ($row['doc_date'] ?? ''),
                'total' => $total,
                'weighted' => $weighted,
                'status' => (string) ($row['status'] ?? ''),
            ];
        }

        return [
            'closed' => $closed,
            'accepted' => $accepted,
            'rate' => round($rate, 4),
            'include_open' => $includeOpen,
            'open' => $openOut,
            'sparse' => $closed < 3,
        ];
    }

    /**
     * @param array<string, mixed> $delays
     * @param array<string, mixed> $quotes
     * @return list<string>
     */
    private static function historyNotes(int $hid, array $memberIds, array $delays, array $quotes): array
    {
        $notes = [];
        if ((int) ($delays['company_count'] ?? 0) < 3) {
            $notes[] = 'Storico incassi scarso: i ritardi medi sono poco affidabili.';
        }
        if (!empty($quotes['sparse'])) {
            $notes[] = 'Storico preventivi scarso: il tasso di accettazione è poco affidabile.';
        }
        $tx = 0;
        if ($memberIds !== []) {
            $in = implode(',', array_fill(0, count($memberIds), '?'));
            $row = Database::fetch(
                "SELECT COUNT(*) AS c FROM transactions WHERE user_id IN ($in)",
                $memberIds
            );
            $tx = (int) ($row['c'] ?? 0);
        }
        if ($tx < 6) {
            $notes[] = 'Storico movimenti scarso: le spese ricorrenti suggerite vanno confermate con attenzione.';
        }
        unset($hid);

        return $notes;
    }

    /** @return list<array<string, mixed>> */
    private static function suggestRecurring(int $userId, int $hid, string $asOf): array
    {
        $from = self::addDays($asOf, -370);
        $rows = Database::fetchAll(
            "SELECT description, amount, occurred_on, type FROM transactions
             WHERE user_id = ? AND occurred_on >= ? AND occurred_on <= ? AND type IN ('income', 'expense')
             ORDER BY occurred_on ASC",
            [$userId, $from, $asOf]
        );
        $groups = [];
        foreach ($rows as $row) {
            $title = self::normalizeTitle((string) ($row['description'] ?? ''));
            if ($title === '') {
                continue;
            }
            $amount = DecimalMoney::round2((string) $row['amount']);
            $dir = ((string) $row['type'] === 'income') ? 'in' : 'out';
            $key = $dir . '|' . $title . '|' . $amount;
            $groups[$key][] = $row;
        }
        $confirmed = [];
        foreach (ForecastStore::recurring($userId) as $rec) {
            $confirmed[(string) ($rec['source_key'] ?? '')] = true;
        }
        $out = [];
        foreach ($groups as $key => $list) {
            if (count($list) < 3 || isset($confirmed[$key])) {
                continue;
            }
            $gaps = [];
            for ($i = 1, $n = count($list); $i < $n; $i++) {
                $gaps[] = self::dayDiff((string) $list[$i - 1]['occurred_on'], (string) $list[$i]['occurred_on']);
            }
            $avgGap = array_sum($gaps) / max(1, count($gaps));
            $cadence = null;
            if ($avgGap >= 25 && $avgGap <= 35) {
                $cadence = 'monthly';
            } elseif ($avgGap >= 80 && $avgGap <= 100) {
                $cadence = 'quarterly';
            } elseif ($avgGap >= 350 && $avgGap <= 380) {
                $cadence = 'yearly';
            }
            if ($cadence === null) {
                continue;
            }
            $last = $list[count($list) - 1];
            $next = self::addCadence((string) $last['occurred_on'], $cadence);
            [$dir, $title, $amount] = explode('|', $key, 3);
            $out[] = [
                'source_key' => $key,
                'title' => (string) ($last['description'] ?? $title),
                'amount' => $amount,
                'direction' => $dir,
                'cadence' => $cadence,
                'next_on' => $next < $asOf ? $asOf : $next,
                'occurrences' => count($list),
            ];
        }
        unset($hid);

        return $out;
    }

    private static function vatDebit(int $householdId, string $from, string $to, int $userId): string
    {
        $vat = '0.00';
        $rows = Database::fetchAll(
            "SELECT * FROM commercial_docs
             WHERE household_id = ? AND kind = 'invoice'
               AND COALESCE(NULLIF(invoice_type, ''), 'fiscale') = 'fiscale'
               AND issued_at <> '' AND doc_date >= ? AND doc_date <= ?",
            [$householdId, $from, $to]
        );
        $profile = Household::fiscalProfile($userId);
        foreach ($rows as $row) {
            $calc = InvoiceCalculator::compute($row, $profile);
            $sign = CommercialDoc::normalizeDocumentType((string) ($row['document_type'] ?? '')) === 'TD04' ? '-1' : '1';
            $piece = DecimalMoney::round2((string) $calc['vat']);
            if ($sign === '-1') {
                $vat = DecimalMoney::sub($vat, $piece, 2);
            } else {
                $vat = DecimalMoney::add($vat, $piece, 2);
            }
        }

        return $vat;
    }

    private static function collectionsBetween(int $householdId, string $from, string $to): string
    {
        if (!Database::tableExists('invoice_collections')) {
            return '0.00';
        }
        $row = Database::fetch(
            'SELECT COALESCE(SUM(amount - COALESCE(reversed_amount, 0)), 0) AS total
             FROM invoice_collections
             WHERE household_id = ? AND collected_on >= ? AND collected_on <= ?',
            [$householdId, $from, $to]
        );

        return DecimalMoney::round2((string) ($row['total'] ?? '0'));
    }

    /** @return array{0:string,1:string,2:string} */
    private static function periodBounds(string $asOf, string $period): array
    {
        $dt = new DateTimeImmutable($asOf);
        if ($period === 'quarterly') {
            $q = (int) ceil(((int) $dt->format('n')) / 3);
            $startMonth = ($q - 1) * 3 + 1;
            $from = $dt->setDate((int) $dt->format('Y'), $startMonth, 1)->format('Y-m-d');
            $to = (new DateTimeImmutable($from))->add(new DateInterval('P3M'))->sub(new DateInterval('P1D'))->format('Y-m-d');

            return [$from, $to, $dt->format('Y') . '-Q' . $q];
        }
        $from = $dt->format('Y-m-01');
        $to = $dt->format('Y-m-t');

        return [$from, $to, $dt->format('Y-m')];
    }

    /** @param array<string, mixed> $row */
    private static function customerKey(array $row): string
    {
        $contact = (int) ($row['contact_id'] ?? 0);
        if ($contact > 0) {
            return 'c:' . $contact;
        }

        return 'n:' . mb_strtolower(trim((string) ($row['customer_name'] ?? '')));
    }

    /**
     * @return array{key:string,direction:string,amount:string,on:string,title:string,source:string}
     */
    private static function item(string $key, string $direction, string $amount, string $on, string $title, string $source): array
    {
        return [
            'key' => $key,
            'direction' => $direction,
            'amount' => DecimalMoney::round2($amount),
            'on' => $on,
            'title' => $title,
            'source' => $source,
        ];
    }

    /**
     * @param array<string, mixed> $rec
     * @return list<string>
     */
    private static function recurringDates(array $rec, string $asOf, string $end): array
    {
        $start = (string) ($rec['next_on'] ?? $asOf);
        $cadence = (string) ($rec['cadence'] ?? 'monthly');

        return self::cadenceDates($start, $cadence, $asOf, $end);
    }

    /** @return list<string> */
    private static function cadenceDates(string $start, string $cadence, string $asOf, string $end): array
    {
        $dates = [];
        $cursor = $start;
        $guard = 0;
        while ($cursor < $asOf && $guard < 48) {
            $cursor = self::addCadence($cursor, $cadence);
            $guard++;
        }
        while ($cursor <= $end && $guard < 80) {
            $dates[] = $cursor;
            $cursor = self::addCadence($cursor, $cadence);
            $guard++;
        }

        return $dates;
    }

    /**
     * @param list<array<string, mixed>> $items
     * @param array<string, mixed> $rec
     */
    private static function overlapsExisting(array $items, array $rec, string $on): bool
    {
        $title = self::normalizeTitle((string) ($rec['title'] ?? ''));
        $amount = DecimalMoney::round2((string) ($rec['amount'] ?? '0'));
        $month = substr($on, 0, 7);
        foreach ($items as $item) {
            if (substr((string) $item['on'], 0, 7) !== $month) {
                continue;
            }
            if (DecimalMoney::cmp((string) $item['amount'], $amount, 2) !== 0) {
                continue;
            }
            if (self::normalizeTitle((string) $item['title']) === $title) {
                return true;
            }
            if (($item['source'] ?? '') === 'deadline' || ($item['source'] ?? '') === 'transaction') {
                similar_text($title, self::normalizeTitle((string) $item['title']), $pct);
                if ($pct >= 70) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @param array<string, mixed> $quote */
    private static function quoteAlreadyOrdered(int $hid, array $quote): bool
    {
        $number = trim((string) ($quote['number'] ?? ''));
        $customer = trim((string) ($quote['customer'] ?? ''));
        if ($customer === '') {
            return false;
        }
        $row = Database::fetch(
            "SELECT id FROM commercial_docs
             WHERE household_id = ? AND kind IN ('order', 'invoice') AND customer_name = ?
               AND (notes LIKE ? OR ? = '')
             LIMIT 1",
            [$hid, $customer, $number !== '' ? '%' . $number . '%' : '%', $number]
        );

        return $row !== null && $number !== '';
    }

    /** @param array<string, string> $overrides */
    private static function materialUnitCost(int $householdId, string $description, array $overrides): string
    {
        $key = mb_strtolower($description);
        if ($key !== '' && isset($overrides[$key])) {
            return $overrides[$key];
        }
        if ($description !== '' && Database::tableExists('warehouse_products')) {
            $row = Database::fetch(
                'SELECT unit_cost FROM warehouse_products WHERE household_id = ? AND lower(name) = ? LIMIT 1',
                [$householdId, $key]
            );
            if ($row !== null) {
                return DecimalMoney::round2((string) $row['unit_cost']);
            }
        }

        return '0.00';
    }

    /** @param list<int> $memberIds */
    private static function linkedExpenses(array $memberIds, int $jobId, string $jobKey, int $viewerId): string
    {
        if ($memberIds === []) {
            return '0.00';
        }
        $in = implode(',', array_fill(0, count($memberIds), '?'));
        $hasJobCol = Database::columnExists('transactions', 'job_id');
        $rows = Database::fetchAll(
            "SELECT * FROM transactions WHERE user_id IN ($in) AND type = 'expense'",
            $memberIds
        );
        $total = '0.00';
        $needle = mb_strtolower(trim($jobKey));
        foreach ($rows as $row) {
            $owner = (int) ($row['user_id'] ?? 0);
            if ($owner !== $viewerId && (int) ($row['hide_from_family'] ?? 0) === 1
                && !HouseholdAccess::isPrincipalOf($viewerId, $owner)
            ) {
                continue;
            }
            if ((int) ($row['commercial_doc_id'] ?? 0) > 0) {
                continue;
            }
            $rowJobId = $hasJobCol ? (int) ($row['job_id'] ?? 0) : 0;
            $linked = false;
            if ($jobId > 0 && $rowJobId === $jobId) {
                $linked = true;
            } elseif ($rowJobId === 0 && $needle !== '' && !str_starts_with($needle, 'job-')) {
                $linked = str_contains(mb_strtolower((string) ($row['description'] ?? '')), $needle);
            }
            if (!$linked) {
                continue;
            }
            $total = DecimalMoney::add($total, DecimalMoney::round2((string) $row['amount']), 2);
        }

        return $total;
    }

    /**
     * @param list<int> $memberIds
     * @return array{expected:string,actual:string}
     */
    private static function jobRevenue(int $hid, array $memberIds, string $client, string $jobKey, int $jobId): array
    {
        $expected = '0.00';
        $actual = '0.00';
        if ($memberIds === []) {
            return ['expected' => $expected, 'actual' => $actual];
        }
        $in = implode(',', array_fill(0, count($memberIds), '?'));
        $docs = Database::fetchAll(
            "SELECT * FROM commercial_docs WHERE household_id = ? AND user_id IN ($in) AND kind IN ('quote', 'invoice')",
            [$hid, ...$memberIds]
        );
        $jobsTable = self::jobsTable();
        foreach ($docs as $doc) {
            $linked = false;
            $docJobId = ($jobsTable !== null && Database::columnExists('commercial_docs', 'job_id'))
                ? (int) ($doc['job_id'] ?? 0)
                : 0;
            if ($jobId > 0) {
                $linked = $docJobId === $jobId;
            }
            $notes = (string) ($doc['notes'] ?? '') . ' ' . (string) ($doc['number'] ?? '');
            $customer = trim((string) ($doc['customer_name'] ?? ''));
            if (!$linked && $jobId < 1 && $docJobId === 0 && $jobKey !== '' && str_contains(mb_strtolower($notes), mb_strtolower($jobKey))) {
                $linked = true;
            }
            if (!$linked && $jobId < 1 && $docJobId === 0 && $client !== '' && strcasecmp($customer, $client) === 0) {
                $linked = true;
            }
            if (!$linked) {
                continue;
            }
            $total = DecimalMoney::round2((string) ($doc['total_amount'] ?? '0'));
            if ((string) ($doc['kind'] ?? '') === 'quote' && in_array((string) ($doc['status'] ?? ''), ['confermato', 'pagato', 'inviato'], true)) {
                $expected = DecimalMoney::add($expected, $total, 2);
            }
            if ((string) ($doc['kind'] ?? '') === 'invoice' && CommercialDoc::isIssued($doc)) {
                $actual = DecimalMoney::add($actual, (string) (InvoiceCollections::collectedAmount((int) $doc['id'])), 2);
                if (DecimalMoney::cmp($expected, '0', 2) === 0) {
                    $expected = DecimalMoney::add($expected, $total, 2);
                }
            }
        }

        return ['expected' => $expected, 'actual' => $actual];
    }

    private static function jobsTable(): ?string
    {
        foreach (['jobs', 'commesse'] as $table) {
            if (Database::tableExists($table)) {
                return $table;
            }
        }

        return null;
    }

    private static function normalizeTitle(string $title): string
    {
        $title = mb_strtolower(trim($title));
        $title = preg_replace('/\s+/', ' ', $title) ?? $title;

        return $title;
    }

    private static function dateOr(string $value, string $fallback): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : $fallback;
    }

    private static function addDays(string $date, int $days): string
    {
        return (new DateTimeImmutable($date))->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
    }

    private static function addCadence(string $date, string $cadence): string
    {
        $dt = new DateTimeImmutable($date);

        return match ($cadence) {
            'quarterly' => $dt->add(new DateInterval('P3M'))->format('Y-m-d'),
            'yearly' => $dt->add(new DateInterval('P1Y'))->format('Y-m-d'),
            default => $dt->add(new DateInterval('P1M'))->format('Y-m-d'),
        };
    }

    private static function dayDiff(string $from, string $to): int
    {
        $a = new DateTimeImmutable($from);
        $b = new DateTimeImmutable($to);

        return (int) $a->diff($b)->format('%r%a');
    }
}
