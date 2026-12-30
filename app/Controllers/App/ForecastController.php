<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\Account;
use App\Services\CashForecast;
use App\Services\ForecastStore;

final class ForecastController
{
    public function index(Request $request): void
    {
        $uid = $this->guard();
        $tab = $request->string('tab', 'cassa');
        $allowed = ['cassa', 'incassi', 'preventivi', 'tasse', 'scenari', 'commesse', 'impostazioni'];
        if (!in_array($tab, $allowed, true)) {
            $tab = 'cassa';
        }
        $settings = ForecastStore::settings($uid);
        $horizon = $request->int('giorni', (int) $settings['horizon_days']);
        $view = $request->string('vista', (string) $settings['collection_view']);
        $scenarioId = $request->int('scenario');
        $day = $request->string('giorno');
        $snap = CashForecast::snapshot($uid, [
            'horizon' => $horizon,
            'collection_view' => $view,
            'scenario_id' => $scenarioId,
            'day' => $day,
            'include_open_quotes' => $settings['include_open_quotes'],
        ]);
        $accounts = [];
        foreach (Account::forUser($uid) as $account) {
            if ((int) ($account['is_archived'] ?? 0) === 1) {
                continue;
            }
            $accounts[] = $account;
        }
        View::render('app.previsioni', [
            'title' => 'Previsioni',
            'tab' => $tab,
            'snap' => $snap,
            'accounts' => $accounts,
            'scenarios' => ForecastStore::scenarios($uid),
            'scenarioItems' => $scenarioId > 0 ? ForecastStore::scenarioItems($uid, $scenarioId) : [],
            'hourlyRates' => ForecastStore::hourlyRates((int) $settings['household_id']),
        ], 'app');
    }

    public function saveSettings(Request $request): void
    {
        $uid = $this->guard();
        $accounts = $request->input('account_ids', []);
        if (!is_array($accounts)) {
            $accounts = [];
        }
        ForecastStore::saveSettings($uid, [
            'account_ids' => $accounts,
            'alert_threshold' => $request->string('alert_threshold', '0'),
            'collection_view' => $request->string('collection_view', 'due'),
            'horizon_days' => $request->int('horizon_days', 30),
            'include_open_quotes' => $request->input('include_open_quotes') ? 1 : 0,
            'vat_period' => $request->string('vat_period', 'monthly'),
            'tax_profit_coeff' => $request->string('tax_profit_coeff', '0'),
            'tax_rate' => $request->string('tax_rate', '0'),
            'tax_contrib_rate' => $request->string('tax_contrib_rate', '0'),
            'margin_threshold' => $request->string('margin_threshold', '0'),
            'default_hourly_cost' => $request->string('default_hourly_cost', '0'),
            'weekly_email' => $request->input('weekly_email') ? 1 : 0,
        ]);
        Session::flash('success', 'Impostazioni previsionali salvate. I dati reali non sono stati modificati.');
        Response::redirect('/app/previsioni?tab=' . rawurlencode($request->string('tab', 'impostazioni')));
    }

    public function confirmRecurring(Request $request): void
    {
        $uid = $this->guard();
        ForecastStore::saveRecurring($uid, [
            'title' => $request->string('title'),
            'amount' => $request->string('amount'),
            'direction' => $request->string('direction', 'out'),
            'cadence' => $request->string('cadence', 'monthly'),
            'next_on' => $request->string('next_on'),
            'source_key' => $request->string('source_key'),
            'confirmed' => 1,
        ]);
        Session::flash('success', 'Spesa ricorrente confermata solo per le previsioni.');
        Response::redirect('/app/previsioni?tab=cassa');
    }

    public function deleteRecurring(Request $request): void
    {
        $uid = $this->guard();
        ForecastStore::deleteRecurring($uid, (int) $request->param('id'));
        Session::flash('success', 'Voce ricorrente tolta dalle previsioni.');
        Response::redirect('/app/previsioni?tab=cassa');
    }

    public function saveOverdue(Request $request): void
    {
        $uid = $this->guard();
        ForecastStore::saveInvoiceOverride(
            $uid,
            $request->int('doc_id'),
            $request->string('expected_on'),
            (bool) $request->input('excluded')
        );
        Session::flash('success', 'Data attesa aggiornata solo nella previsione.');
        Response::redirect('/app/previsioni?tab=incassi');
    }

    public function saveVatCredit(Request $request): void
    {
        $uid = $this->guard();
        ForecastStore::saveVatCredit($uid, $request->string('period_key'), $request->string('amount', '0'));
        Session::flash('success', 'IVA a credito salvata per la stima.');
        Response::redirect('/app/previsioni?tab=tasse');
    }

    public function saveRates(Request $request): void
    {
        $uid = $this->guard();
        $keys = $request->input('person_key', []);
        $costs = $request->input('hourly_cost', []);
        if (is_array($keys) && is_array($costs)) {
            foreach ($keys as $i => $key) {
                ForecastStore::saveHourlyRate($uid, (string) $key, (string) ($costs[$i] ?? '0'));
            }
        }
        $descs = $request->input('material_description', []);
        $units = $request->input('material_cost', []);
        if (is_array($descs) && is_array($units)) {
            foreach ($descs as $i => $desc) {
                ForecastStore::saveMaterialCost($uid, (string) $desc, (string) ($units[$i] ?? '0'));
            }
        }
        Session::flash('success', 'Costi orari e materiali salvati per il margine.');
        Response::redirect('/app/previsioni?tab=commesse');
    }

    public function createScenario(Request $request): void
    {
        $uid = $this->guard();
        $id = ForecastStore::createScenario($uid, $request->string('name'));
        Session::flash('success', 'Scenario creato. La previsione base e i dati reali restano invariati.');
        Response::redirect('/app/previsioni?tab=scenari&scenario=' . $id);
    }

    public function deleteScenario(Request $request): void
    {
        $uid = $this->guard();
        ForecastStore::deleteScenario($uid, (int) $request->param('id'));
        Session::flash('success', 'Scenario eliminato.');
        Response::redirect('/app/previsioni?tab=scenari');
    }

    public function addScenarioItem(Request $request): void
    {
        $uid = $this->guard();
        $scenarioId = (int) $request->param('id');
        ForecastStore::addScenarioItem($uid, $scenarioId, [
            'kind' => $request->string('kind'),
            'source_key' => $request->string('source_key'),
            'title' => $request->string('title'),
            'amount' => $request->string('amount', '0'),
            'on_date' => $request->string('on_date'),
            'cadence' => $request->string('cadence', 'once'),
        ]);
        Session::flash('success', 'Voce aggiunta allo scenario.');
        Response::redirect('/app/previsioni?tab=scenari&scenario=' . $scenarioId);
    }

    public function deleteScenarioItem(Request $request): void
    {
        $uid = $this->guard();
        $scenarioId = (int) $request->param('id');
        ForecastStore::deleteScenarioItem($uid, $scenarioId, (int) $request->param('itemId'));
        Session::flash('success', 'Voce tolta dallo scenario.');
        Response::redirect('/app/previsioni?tab=scenari&scenario=' . $scenarioId);
    }

    public function unsubscribe(Request $request): void
    {
        $ok = ForecastStore::disableWeeklyByToken($request->string('token'));
        View::render('app.previsioni-disattiva', [
            'title' => 'Riepilogo previsioni',
            'ok' => $ok,
        ], 'public');
    }

    private function guard(): int
    {
        $uid = Auth::userId();
        $user = Auth::user();
        if (!CashForecast::canSeeFinances($uid, $user)) {
            Session::flash('error', 'Le previsioni sono visibili solo a chi vede le finanze.');
            Response::redirect('/app');
        }

        return $uid;
    }
}
