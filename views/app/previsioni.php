<?php
$tab = (string) ($tab ?? 'cassa');
$snap = is_array($snap ?? null) ? $snap : [];
$settings = is_array($snap['settings'] ?? null) ? $snap['settings'] : [];
$accounts = is_array($accounts ?? null) ? $accounts : [];
$scenarios = is_array($scenarios ?? null) ? $scenarios : [];
$scenarioItems = is_array($scenarioItems ?? null) ? $scenarioItems : [];
$hourlyRates = is_array($hourlyRates ?? null) ? $hourlyRates : [];
$series = is_array($snap['scenario_series'] ?? null) ? $snap['scenario_series'] : (is_array($snap['series'] ?? null) ? $snap['series'] : []);
$baseSeries = is_array($snap['series'] ?? null) ? $snap['series'] : [];
$tabs = [
    'cassa' => 'Cassa',
    'incassi' => 'Incassi',
    'preventivi' => 'Preventivi',
    'tasse' => 'Tasse',
    'scenari' => 'Scenari',
    'commesse' => 'Margini',
    'impostazioni' => 'Impostazioni',
];
$fmt = static fn (string $v): string => money((float) $v);
$horizon = (int) ($snap['horizon'] ?? 30);
$viewMode = (string) ($snap['collection_view'] ?? 'due');
$scenarioId = (int) ($snap['scenario_id'] ?? 0);
$qBase = '/app/previsioni?tab=' . rawurlencode($tab) . '&giorni=' . $horizon . '&vista=' . rawurlencode($viewMode);
if ($scenarioId > 0) {
    $qBase .= '&scenario=' . $scenarioId;
}
?>
<section class="card">
  <div class="section-head">
    <div>
      <p class="eyebrow">Finanze</p>
      <h2>Previsioni</h2>
      <p class="muted">Stime sui dati già registrati. Le previsioni non modificano conti, fatture, scadenze o rapportini.</p>
    </div>
  </div>
  <nav class="data-io-tabs" aria-label="Sezioni previsioni">
    <?php foreach ($tabs as $key => $label): ?>
      <a class="data-io-tab<?= $tab === $key ? ' is-active' : '' ?>" href="/app/previsioni?tab=<?= e($key) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <?php foreach (($snap['history'] ?? []) as $note): ?>
    <p class="flash flash-warn"><?= e((string) $note) ?></p>
  <?php endforeach; ?>
</section>

<?php if ($tab === 'cassa'): ?>
<section class="card forecast-card">
  <form class="inline" method="get" action="/app/previsioni">
    <input type="hidden" name="tab" value="cassa">
    <div class="field">
      <label for="giorni">Orizzonte</label>
      <select id="giorni" name="giorni">
        <?php foreach ([30, 60, 90] as $days): ?>
          <option value="<?= $days ?>" <?= $horizon === $days ? 'selected' : '' ?>><?= $days ?> giorni</option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="vista">Incassi</label>
      <select id="vista" name="vista">
        <option value="due" <?= $viewMode === 'due' ? 'selected' : '' ?>>Da scadenza</option>
        <option value="realistic" <?= $viewMode === 'realistic' ? 'selected' : '' ?>>Realistica</option>
      </select>
    </div>
    <button class="btn btn-ghost" type="submit"><?= icon('sliders', 'btn-icon') ?> Aggiorna</button>
  </form>
  <div class="forecast-kpis">
    <p><span class="muted">Saldo attuale</span><strong><?= e($fmt((string) ($snap['opening'] ?? '0'))) ?></strong></p>
    <p><span class="muted">A 30 giorni</span><strong><?= e($fmt((string) ($snap['horizon_balances'][30] ?? '0'))) ?></strong></p>
    <p><span class="muted">A 60 giorni</span><strong><?= e($fmt((string) ($snap['horizon_balances'][60] ?? '0'))) ?></strong></p>
    <p><span class="muted">A 90 giorni</span><strong><?= e($fmt((string) ($snap['horizon_balances'][90] ?? '0'))) ?></strong></p>
    <p><span class="muted">Saldo minimo</span><strong><?= e($fmt((string) ($snap['min_balance'] ?? '0'))) ?></strong> <span class="muted"><?= e((string) ($snap['min_date'] ?? '')) ?></span></p>
  </div>
  <?php if (!empty($snap['alert'])): ?>
    <p class="flash flash-warn">Il saldo previsto scende sotto la soglia di <?= e($fmt((string) ($snap['alert_threshold'] ?? '0'))) ?>.</p>
  <?php endif; ?>
  <?php
    $chartSeries = $series;
    $compare = $scenarioId > 0 ? $baseSeries : [];
    require __DIR__ . '/../partials/forecast-chart.php';
  ?>
  <?php if (($snap['day'] ?? '') !== ''): ?>
    <h3>Voci del <?= e((string) $snap['day']) ?></h3>
    <?php if (($snap['day_items'] ?? []) === []): ?>
      <p class="muted">Nessuna voce in questo giorno. Il saldo resta quello del giorno precedente.</p>
    <?php else: ?>
      <ul class="feature-list">
        <?php foreach ($snap['day_items'] as $item): ?>
          <li><?= e((string) $item['title']) ?> · <?= ($item['direction'] ?? '') === 'in' ? 'entrata' : 'uscita' ?> <?= e($fmt((string) $item['amount'])) ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  <?php else: ?>
    <p class="muted">Clicca un punto del grafico per vedere le voci di quel giorno.</p>
  <?php endif; ?>
</section>
<section class="card forecast-card">
  <h3>Conti usati</h3>
  <form method="post" action="/app/previsioni/impostazioni">
    <?= csrf_field() ?>
    <input type="hidden" name="tab" value="cassa">
    <?php foreach ($accounts as $account): ?>
      <label class="check-row">
        <input type="checkbox" name="account_ids[]" value="<?= (int) $account['id'] ?>" <?= in_array((int) $account['id'], $snap['account_ids'] ?? [], true) ? 'checked' : '' ?>>
        <?= e((string) $account['name']) ?>
      </label>
    <?php endforeach; ?>
    <input type="hidden" name="alert_threshold" value="<?= e((string) ($settings['alert_threshold'] ?? '0')) ?>">
    <input type="hidden" name="collection_view" value="<?= e($viewMode) ?>">
    <input type="hidden" name="horizon_days" value="<?= $horizon ?>">
    <input type="hidden" name="vat_period" value="<?= e((string) ($settings['vat_period'] ?? 'monthly')) ?>">
    <input type="hidden" name="tax_profit_coeff" value="<?= e((string) ($settings['tax_profit_coeff'] ?? '0')) ?>">
    <input type="hidden" name="tax_rate" value="<?= e((string) ($settings['tax_rate'] ?? '0')) ?>">
    <input type="hidden" name="tax_contrib_rate" value="<?= e((string) ($settings['tax_contrib_rate'] ?? '0')) ?>">
    <input type="hidden" name="margin_threshold" value="<?= e((string) ($settings['margin_threshold'] ?? '0')) ?>">
    <input type="hidden" name="default_hourly_cost" value="<?= e((string) ($settings['default_hourly_cost'] ?? '0')) ?>">
    <?php if (!empty($settings['include_open_quotes'])): ?><input type="hidden" name="include_open_quotes" value="1"><?php endif; ?>
    <?php if (!empty($settings['weekly_email'])): ?><input type="hidden" name="weekly_email" value="1"><?php endif; ?>
    <button class="btn btn-primary" type="submit">Salva conti</button>
  </form>
</section>
<section class="card forecast-card">
  <h3>Spese ricorrenti suggerite</h3>
  <p class="muted">Riconosciute dallo storico. Confermalle le inserisce solo nella previsione.</p>
  <?php if (($snap['recurring_suggestions'] ?? []) === []): ?>
    <p class="muted">Nessun suggerimento con lo storico attuale.</p>
  <?php else: ?>
    <?php foreach ($snap['recurring_suggestions'] as $sug): ?>
      <form class="inline forecast-inline" method="post" action="/app/previsioni/ricorrenti">
        <?= csrf_field() ?>
        <input type="hidden" name="title" value="<?= e((string) $sug['title']) ?>">
        <input type="hidden" name="amount" value="<?= e((string) $sug['amount']) ?>">
        <input type="hidden" name="direction" value="<?= e((string) $sug['direction']) ?>">
        <input type="hidden" name="cadence" value="<?= e((string) $sug['cadence']) ?>">
        <input type="hidden" name="next_on" value="<?= e((string) $sug['next_on']) ?>">
        <input type="hidden" name="source_key" value="<?= e((string) $sug['source_key']) ?>">
        <span><?= e((string) $sug['title']) ?> · <?= e($fmt((string) $sug['amount'])) ?> · <?= e((string) $sug['cadence']) ?></span>
        <button class="btn btn-primary btn-sm" type="submit">Conferma</button>
      </form>
    <?php endforeach; ?>
  <?php endif; ?>
  <h3>Aggiungi a mano</h3>
  <form class="form" method="post" action="/app/previsioni/ricorrenti">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field"><label>Descrizione</label><input name="title" required maxlength="180"></div>
      <div class="field"><label>Importo</label><input name="amount" required></div>
      <div class="field"><label>Verso</label><select name="direction"><option value="out">Uscita</option><option value="in">Entrata</option></select></div>
      <div class="field"><label>Cadenza</label><select name="cadence"><option value="monthly">Mensile</option><option value="quarterly">Trimestrale</option><option value="yearly">Annuale</option></select></div>
      <div class="field"><label>Prossima data</label><input type="date" name="next_on" value="<?= e(date('Y-m-d')) ?>"></div>
    </div>
    <button class="btn btn-primary" type="submit">Aggiungi</button>
  </form>
  <?php foreach (($snap['recurring'] ?? []) as $rec): ?>
    <form class="inline forecast-inline" method="post" action="/app/previsioni/ricorrenti/<?= (int) $rec['id'] ?>/elimina">
      <?= csrf_field() ?>
      <span><?= e((string) $rec['title']) ?> · <?= e($fmt((string) $rec['amount'])) ?></span>
      <button class="btn btn-ghost btn-sm" type="submit">Togli</button>
    </form>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<?php if ($tab === 'incassi'): ?>
<section class="card forecast-card">
  <p>
    <a class="btn <?= $viewMode === 'due' ? 'btn-primary' : 'btn-ghost' ?>" href="/app/previsioni?tab=incassi&vista=due&giorni=<?= $horizon ?>">Da scadenza</a>
    <a class="btn <?= $viewMode === 'realistic' ? 'btn-primary' : 'btn-ghost' ?>" href="/app/previsioni?tab=incassi&vista=realistic&giorni=<?= $horizon ?>">Realistica</a>
  </p>
  <p class="muted">Ritardo medio azienda: <?= e((string) ($snap['delays']['company_avg'] ?? 0)) ?> giorni su <?= (int) ($snap['delays']['company_count'] ?? 0) ?> incassi. Con meno di 3 incassi del cliente si usa la media aziendale; senza storico il ritardo è zero.</p>
  <ul class="feature-list">
    <?php foreach (($snap['items'] ?? []) as $item): ?>
      <?php if (($item['source'] ?? '') !== 'invoice') { continue; } ?>
      <li><?= e((string) $item['title']) ?> · <?= e((string) $item['on']) ?> · <?= e($fmt((string) $item['amount'])) ?></li>
    <?php endforeach; ?>
  </ul>
  <h3>Fatture già scadute</h3>
  <?php if (($snap['overdue'] ?? []) === []): ?>
    <p class="muted">Nessuna fattura scaduta ancora da incassare.</p>
  <?php else: ?>
    <?php foreach ($snap['overdue'] as $row): ?>
      <form class="form forecast-overdue" method="post" action="/app/previsioni/scadute">
        <?= csrf_field() ?>
        <input type="hidden" name="doc_id" value="<?= (int) $row['id'] ?>">
        <p><strong><?= e((string) $row['number']) ?></strong> · <?= e((string) $row['customer']) ?> · scadenza <?= e((string) $row['due_on']) ?> · residuo <?= e($fmt((string) $row['remaining'])) ?></p>
        <div class="field"><label>Data attesa</label><input type="date" name="expected_on" value="<?= e((string) $row['expected_on']) ?>"></div>
        <label class="check-row"><input type="checkbox" name="excluded" value="1" <?= !empty($row['excluded']) ? 'checked' : '' ?>> Escludi dalla previsione</label>
        <button class="btn btn-primary btn-sm" type="submit">Salva solo in previsione</button>
      </form>
    <?php endforeach; ?>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($tab === 'preventivi'): ?>
<section class="card forecast-card">
  <?php $quotes = is_array($snap['quotes'] ?? null) ? $snap['quotes'] : []; ?>
  <p>Tasso di accettazione sugli ultimi 12 mesi di preventivi chiusi: <strong><?= e(number_format(((float) ($quotes['rate'] ?? 0)) * 100, 1, ',', '.')) ?>%</strong>
    (<?= (int) ($quotes['accepted'] ?? 0) ?> accettati su <?= (int) ($quotes['closed'] ?? 0) ?> chiusi).</p>
  <?php if (!empty($quotes['sparse'])): ?>
    <p class="flash flash-warn">Storico preventivi scarso: il tasso è poco affidabile.</p>
  <?php endif; ?>
  <form method="post" action="/app/previsioni/impostazioni">
    <?= csrf_field() ?>
    <input type="hidden" name="tab" value="preventivi">
    <input type="hidden" name="alert_threshold" value="<?= e((string) ($settings['alert_threshold'] ?? '0')) ?>">
    <input type="hidden" name="collection_view" value="<?= e((string) ($settings['collection_view'] ?? 'due')) ?>">
    <input type="hidden" name="horizon_days" value="<?= (int) ($settings['horizon_days'] ?? 30) ?>">
    <input type="hidden" name="vat_period" value="<?= e((string) ($settings['vat_period'] ?? 'monthly')) ?>">
    <input type="hidden" name="tax_profit_coeff" value="<?= e((string) ($settings['tax_profit_coeff'] ?? '0')) ?>">
    <input type="hidden" name="tax_rate" value="<?= e((string) ($settings['tax_rate'] ?? '0')) ?>">
    <input type="hidden" name="tax_contrib_rate" value="<?= e((string) ($settings['tax_contrib_rate'] ?? '0')) ?>">
    <input type="hidden" name="margin_threshold" value="<?= e((string) ($settings['margin_threshold'] ?? '0')) ?>">
    <input type="hidden" name="default_hourly_cost" value="<?= e((string) ($settings['default_hourly_cost'] ?? '0')) ?>">
    <?php foreach (($snap['account_ids'] ?? []) as $aid): ?>
      <input type="hidden" name="account_ids[]" value="<?= (int) $aid ?>">
    <?php endforeach; ?>
    <?php if (!empty($settings['weekly_email'])): ?><input type="hidden" name="weekly_email" value="1"><?php endif; ?>
    <label class="check-row"><input type="checkbox" name="include_open_quotes" value="1" <?= !empty($settings['include_open_quotes']) ? 'checked' : '' ?>> Includi i preventivi aperti pesati con questo tasso (spento di default)</label>
    <button class="btn btn-primary" type="submit">Salva opzione</button>
  </form>
  <ul class="feature-list">
    <?php foreach (($quotes['open'] ?? []) as $quote): ?>
      <li><?= e((string) $quote['number']) ?> · <?= e((string) $quote['customer']) ?> · <?= e($fmt((string) $quote['total'])) ?> · pesato <?= e($fmt((string) $quote['weighted'])) ?></li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<?php if ($tab === 'tasse'): ?>
<section class="card forecast-card">
  <?php $tax = is_array($snap['tax'] ?? null) ? $snap['tax'] : []; ?>
  <p class="flash flash-warn"><?= e((string) ($tax['note'] ?? 'Stima da verificare con il commercialista.')) ?></p>
  <p>Regime usato: <strong><?= e((string) ($tax['regime'] ?? '')) ?></strong>. Periodo <?= e((string) ($tax['from'] ?? '')) ?> – <?= e((string) ($tax['to'] ?? '')) ?>.</p>
  <?php if (($tax['regime'] ?? '') === 'forfettario'): ?>
    <p>Incassi del periodo: <?= e($fmt((string) ($tax['collections'] ?? '0'))) ?></p>
    <p>Reddito stimato: <?= e($fmt((string) ($tax['taxable_income'] ?? '0'))) ?></p>
    <p>Imposta: <?= e($fmt((string) ($tax['tax'] ?? '0'))) ?> · Contributi: <?= e($fmt((string) ($tax['contributions'] ?? '0'))) ?></p>
  <?php else: ?>
    <p>IVA a debito dalle fatture emesse: <?= e($fmt((string) ($tax['vat_debit'] ?? '0'))) ?></p>
    <p>IVA a credito inserita: <?= e($fmt((string) ($tax['vat_credit'] ?? '0'))) ?></p>
    <form class="form" method="post" action="/app/previsioni/iva-credito">
      <?= csrf_field() ?>
      <input type="hidden" name="period_key" value="<?= e((string) ($tax['period_key'] ?? '')) ?>">
      <div class="field"><label>IVA a credito del periodo</label><input name="amount" value="<?= e((string) ($tax['vat_credit'] ?? '0')) ?>"></div>
      <button class="btn btn-primary" type="submit">Salva IVA a credito</button>
    </form>
  <?php endif; ?>
  <p>Quota da accantonare: <strong><?= e($fmt((string) ($tax['accrual'] ?? '0'))) ?></strong></p>
  <p>Liquidità libera al netto dell’accantonamento (sul saldo minimo previsto): <strong><?= e($fmt((string) ($snap['free_liquidity'] ?? '0'))) ?></strong></p>
  <form class="form" method="post" action="/app/previsioni/impostazioni">
    <?= csrf_field() ?>
    <input type="hidden" name="tab" value="tasse">
    <input type="hidden" name="alert_threshold" value="<?= e((string) ($settings['alert_threshold'] ?? '0')) ?>">
    <input type="hidden" name="collection_view" value="<?= e((string) ($settings['collection_view'] ?? 'due')) ?>">
    <input type="hidden" name="horizon_days" value="<?= (int) ($settings['horizon_days'] ?? 30) ?>">
    <input type="hidden" name="margin_threshold" value="<?= e((string) ($settings['margin_threshold'] ?? '0')) ?>">
    <input type="hidden" name="default_hourly_cost" value="<?= e((string) ($settings['default_hourly_cost'] ?? '0')) ?>">
    <?php foreach (($snap['account_ids'] ?? []) as $aid): ?>
      <input type="hidden" name="account_ids[]" value="<?= (int) $aid ?>">
    <?php endforeach; ?>
    <?php if (!empty($settings['include_open_quotes'])): ?><input type="hidden" name="include_open_quotes" value="1"><?php endif; ?>
    <?php if (!empty($settings['weekly_email'])): ?><input type="hidden" name="weekly_email" value="1"><?php endif; ?>
    <div class="field">
      <label>Periodicità IVA</label>
      <select name="vat_period">
        <option value="monthly" <?= (($settings['vat_period'] ?? '') !== 'quarterly') ? 'selected' : '' ?>>Mensile</option>
        <option value="quarterly" <?= (($settings['vat_period'] ?? '') === 'quarterly') ? 'selected' : '' ?>>Trimestrale</option>
      </select>
    </div>
    <div class="grid-2">
      <div class="field"><label>Coefficiente di redditività (forfettario, es. 0,67)</label><input name="tax_profit_coeff" value="<?= e((string) ($settings['tax_profit_coeff'] ?? '0')) ?>"></div>
      <div class="field"><label>Aliquota d’imposta (es. 0,15)</label><input name="tax_rate" value="<?= e((string) ($settings['tax_rate'] ?? '0')) ?>"></div>
      <div class="field"><label>Percentuale contributi (es. 0,26)</label><input name="tax_contrib_rate" value="<?= e((string) ($settings['tax_contrib_rate'] ?? '0')) ?>"></div>
    </div>
    <button class="btn btn-primary" type="submit">Salva parametri stima</button>
  </form>
</section>
<?php endif; ?>

<?php if ($tab === 'scenari'): ?>
<section class="card forecast-card">
  <form class="inline" method="post" action="/app/previsioni/scenari">
    <?= csrf_field() ?>
    <div class="field"><label>Nome scenario</label><input name="name" required maxlength="120"></div>
    <button class="btn btn-primary" type="submit">Crea scenario</button>
  </form>
  <ul class="feature-list">
    <?php foreach ($scenarios as $scenario): ?>
      <li>
        <a href="/app/previsioni?tab=scenari&scenario=<?= (int) $scenario['id'] ?>&giorni=<?= $horizon ?>"><?= e((string) $scenario['name']) ?></a>
        <form class="inline" method="post" action="/app/previsioni/scenari/<?= (int) $scenario['id'] ?>/elimina">
          <?= csrf_field() ?>
          <button class="btn btn-ghost btn-sm" type="submit">Elimina</button>
        </form>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php if ($scenarioId > 0): ?>
    <h3>Confronto con la previsione base</h3>
    <?php
      $chartSeries = is_array($snap['scenario_series'] ?? null) ? $snap['scenario_series'] : [];
      $compare = $baseSeries;
      require __DIR__ . '/../partials/forecast-chart.php';
    ?>
    <form class="form" method="post" action="/app/previsioni/scenari/<?= $scenarioId ?>/voci">
      <?= csrf_field() ?>
      <div class="grid-2">
        <div class="field">
          <label>Tipo</label>
          <select name="kind">
            <option value="add_in">Entrata ipotetica</option>
            <option value="add_out">Uscita ipotetica</option>
            <option value="move">Sposta voce esistente</option>
            <option value="exclude">Escludi voce esistente</option>
          </select>
        </div>
        <div class="field"><label>Titolo</label><input name="title" maxlength="180"></div>
        <div class="field"><label>Importo</label><input name="amount" value="0"></div>
        <div class="field"><label>Data</label><input type="date" name="on_date"></div>
        <div class="field"><label>Chiave voce</label><input name="source_key" maxlength="180" placeholder="es. invoice:12"></div>
        <div class="field">
          <label>Cadenza</label>
          <select name="cadence"><option value="once">Una tantum</option><option value="monthly">Mensile</option><option value="quarterly">Trimestrale</option><option value="yearly">Annuale</option></select>
        </div>
      </div>
      <button class="btn btn-primary" type="submit">Aggiungi allo scenario</button>
    </form>
    <p class="muted">Chiavi delle voci attuali:</p>
    <ul class="feature-list">
      <?php foreach (($snap['items'] ?? []) as $item): ?>
        <li><code><?= e((string) $item['key']) ?></code> · <?= e((string) $item['title']) ?> · <?= e((string) $item['on']) ?></li>
      <?php endforeach; ?>
    </ul>
    <?php foreach ($scenarioItems as $item): ?>
      <form class="inline forecast-inline" method="post" action="/app/previsioni/scenari/<?= $scenarioId ?>/voci/<?= (int) $item['id'] ?>/elimina">
        <?= csrf_field() ?>
        <span><?= e((string) $item['kind']) ?> · <?= e((string) $item['title']) ?> · <?= e((string) $item['source_key']) ?></span>
        <button class="btn btn-ghost btn-sm" type="submit">Togli</button>
      </form>
    <?php endforeach; ?>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($tab === 'commesse'): ?>
<section class="card forecast-card">
  <?php if (($snap['jobs_source'] ?? '') === 'commesse'): ?>
    <p class="muted">Il margine usa le commesse: rapportini, preventivi, fatture e spese collegate alla commessa. I rapportini senza commessa restano raggruppati per numero.</p>
  <?php else: ?>
    <p class="flash flash-warn">Il modulo Commesse non è ancora sui dati collegati: il margine è calcolato dai rapportini, raggruppati per numero commessa, e dalle spese la cui descrizione contiene quel numero.</p>
  <?php endif; ?>
  <form class="form" method="post" action="/app/previsioni/impostazioni">
    <?= csrf_field() ?>
    <input type="hidden" name="tab" value="commesse">
    <input type="hidden" name="alert_threshold" value="<?= e((string) ($settings['alert_threshold'] ?? '0')) ?>">
    <input type="hidden" name="collection_view" value="<?= e((string) ($settings['collection_view'] ?? 'due')) ?>">
    <input type="hidden" name="horizon_days" value="<?= (int) ($settings['horizon_days'] ?? 30) ?>">
    <input type="hidden" name="vat_period" value="<?= e((string) ($settings['vat_period'] ?? 'monthly')) ?>">
    <input type="hidden" name="tax_profit_coeff" value="<?= e((string) ($settings['tax_profit_coeff'] ?? '0')) ?>">
    <input type="hidden" name="tax_rate" value="<?= e((string) ($settings['tax_rate'] ?? '0')) ?>">
    <input type="hidden" name="tax_contrib_rate" value="<?= e((string) ($settings['tax_contrib_rate'] ?? '0')) ?>">
    <?php foreach (($snap['account_ids'] ?? []) as $aid): ?>
      <input type="hidden" name="account_ids[]" value="<?= (int) $aid ?>">
    <?php endforeach; ?>
    <?php if (!empty($settings['include_open_quotes'])): ?><input type="hidden" name="include_open_quotes" value="1"><?php endif; ?>
    <?php if (!empty($settings['weekly_email'])): ?><input type="hidden" name="weekly_email" value="1"><?php endif; ?>
    <div class="grid-2">
      <div class="field"><label>Costo orario predefinito</label><input name="default_hourly_cost" value="<?= e((string) ($settings['default_hourly_cost'] ?? '0')) ?>"></div>
      <div class="field"><label>Soglia di margine</label><input name="margin_threshold" value="<?= e((string) ($settings['margin_threshold'] ?? '0')) ?>"></div>
    </div>
    <button class="btn btn-primary" type="submit">Salva soglia</button>
  </form>
  <form class="form" method="post" action="/app/previsioni/costi">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field"><label>Persona o qualifica</label><input name="person_key[]" placeholder="Operaio comune"></div>
      <div class="field"><label>Costo orario</label><input name="hourly_cost[]"></div>
      <div class="field"><label>Materiale</label><input name="material_description[]" placeholder="Descrizione come nel rapportino"></div>
      <div class="field"><label>Costo unitario</label><input name="material_cost[]"></div>
    </div>
    <button class="btn btn-primary" type="submit">Salva costi</button>
  </form>
  <?php if ($hourlyRates !== []): ?>
    <p class="muted">Costi orari salvati:
      <?php foreach ($hourlyRates as $person => $cost): ?>
        <?= e((string) $person) ?> <?= e($fmt((string) $cost)) ?>.
      <?php endforeach; ?>
    </p>
  <?php endif; ?>
  <?php if (($snap['jobs'] ?? []) === []): ?>
    <p class="muted">Nessuna commessa o rapportino da mostrare.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Commessa</th><th>Cliente</th><th>Costi</th><th>Margine previsto</th><th>Margine attuale</th></tr></thead>
        <tbody>
        <?php foreach ($snap['jobs'] as $job): ?>
          <tr class="<?= !empty($job['warn']) ? 'forecast-warn-row' : '' ?>">
            <td><?= e((string) $job['label']) ?></td>
            <td><?= e((string) $job['client']) ?></td>
            <td><?= e($fmt((string) $job['cost'])) ?></td>
            <td><?= e($fmt((string) $job['expected_margin'])) ?></td>
            <td><?= e($fmt((string) $job['actual_margin'])) ?><?php if (!empty($job['warn'])): ?> · sotto soglia<?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($tab === 'impostazioni'): ?>
<section class="card forecast-card">
  <form class="form" method="post" action="/app/previsioni/impostazioni">
    <?= csrf_field() ?>
    <input type="hidden" name="tab" value="impostazioni">
    <input type="hidden" name="collection_view" value="<?= e((string) ($settings['collection_view'] ?? 'due')) ?>">
    <input type="hidden" name="horizon_days" value="<?= (int) ($settings['horizon_days'] ?? 30) ?>">
    <input type="hidden" name="vat_period" value="<?= e((string) ($settings['vat_period'] ?? 'monthly')) ?>">
    <input type="hidden" name="tax_profit_coeff" value="<?= e((string) ($settings['tax_profit_coeff'] ?? '0')) ?>">
    <input type="hidden" name="tax_rate" value="<?= e((string) ($settings['tax_rate'] ?? '0')) ?>">
    <input type="hidden" name="tax_contrib_rate" value="<?= e((string) ($settings['tax_contrib_rate'] ?? '0')) ?>">
    <input type="hidden" name="margin_threshold" value="<?= e((string) ($settings['margin_threshold'] ?? '0')) ?>">
    <input type="hidden" name="default_hourly_cost" value="<?= e((string) ($settings['default_hourly_cost'] ?? '0')) ?>">
    <?php foreach (($snap['account_ids'] ?? []) as $aid): ?>
      <input type="hidden" name="account_ids[]" value="<?= (int) $aid ?>">
    <?php endforeach; ?>
    <?php if (!empty($settings['include_open_quotes'])): ?><input type="hidden" name="include_open_quotes" value="1"><?php endif; ?>
    <div class="field"><label>Soglia di allarme sul saldo</label><input name="alert_threshold" value="<?= e((string) ($settings['alert_threshold'] ?? '0')) ?>"></div>
    <label class="check-row"><input type="checkbox" name="weekly_email" value="1" <?= !empty($settings['weekly_email']) ? 'checked' : '' ?>> Invia il riepilogo il lunedì (disattivato di default)</label>
    <button class="btn btn-primary" type="submit">Salva</button>
  </form>
</section>
<?php endif; ?>
