<?php
$filters = $filters ?? ['periodo' => 'settimana', 'from' => '', 'to' => '', 'chi' => 'io', 'categoria' => ''];
$categoryNames = $categoryNames ?? [];
$series = $series ?? [];
$periods = [
    'settimana' => 'Questa settimana',
    'mese' => 'Questo mese',
    'scorso' => 'Mese scorso',
    'trimestre' => 'Ultimi 3 mesi',
    'semestre' => 'Ultimi 6 mesi',
    'anno' => 'Quest’anno',
    'custom' => 'Intervallo',
];
$grainLabel = match ($grain ?? 'day') {
    'month' => 'Andamento mensile',
    'year' => 'Andamento annuale',
    default => 'Andamento giornaliero',
};
$maxBar = 1.0;
foreach ($series as $point) {
    $maxBar = max($maxBar, (float) $point['income'], (float) $point['expense']);
}
$cats = $expenseCats ?? [];
$catTotal = 0.0;
foreach ($cats as $cat) {
    $catTotal += (float) $cat['total'];
}
$expenseAverage = $expenseAverage ?? [];
$averageTotal = 0.0;
foreach ($expenseAverage as $averageAmount) {
    $averageTotal += (float) $averageAmount;
}
$incomeCats = $incomeCats ?? [];
$incomeTotal = 0.0;
foreach ($incomeCats as $cat) {
    $incomeTotal += (float) $cat['total'];
}
$circumference = 2 * M_PI * 42;
$offset = 0.0;
$incomeOffset = 0.0;
$scopeLabel = $scopeLabel ?? 'Solo i tuoi movimenti';
$periodLabel = $periods[$filters['periodo'] ?? 'settimana'] ?? 'Periodo';
$filterSummary = $periodLabel . ' · ' . $scopeLabel;
if (($filters['categoria'] ?? '') !== '') {
    $filterSummary .= ' · ' . $filters['categoria'];
}
$showBalance = (int) ($authUser['show_balance'] ?? 1) === 1;
$balanceVisible = $balanceVisible ?? true;
$balanceLabel = $balanceLabel ?? 'I tuoi conti, aggiornato a oggi';
$balanceNote = $balanceNote ?? '';
$selectedId = (int) ($selectedId ?? 0);
$currentUserId = (int) ($currentUserId ?? 0);
$showOwner = in_array(($filters['chi'] ?? ''), ['famiglia', 'altri'], true);
$hub = is_array($hub ?? null) ? $hub : [];
$hour = (int) date('G');
$hello = $hour < 12 ? 'Buongiorno' : ($hour < 18 ? 'Buon pomeriggio' : 'Buonasera');
$userName = (string) ($authUser['name'] ?? '');
$appointmentsToday = (int) ($hub['appointmentsToday'] ?? 0);
$activeJobs = (int) ($hub['activeJobs'] ?? 0);
$openDeadlines = (int) ($hub['openDeadlines'] ?? 0);
$monthRevenue = (float) ($hub['monthRevenue'] ?? 0);
$nextAppointment = $hub['nextAppointment'] ?? null;
$recentReports = is_array($hub['recentReports'] ?? null) ? $hub['recentReports'] : [];
?>
<section class="biz-hero">
  <div class="biz-hero-meta" data-biz-hero-meta>
    <div class="biz-hero-meta-locale" data-biz-locale>
      <span class="biz-hero-meta-place is-loading" data-biz-place>Posizione…</span>
      <span class="biz-hero-meta-weather is-empty" data-biz-weather aria-hidden="true">
        <button
          type="button"
          class="biz-hero-meta-weather-btn"
          data-biz-weather-toggle
          aria-expanded="false"
          aria-controls="biz-weather-forecast"
          aria-haspopup="dialog"
          aria-label="Mostra previsioni meteo"
          disabled
        >
          <span class="biz-hero-meta-weather-ico" data-biz-weather-icon aria-hidden="true"><?= icon('sun', 'btn-icon') ?></span>
        </button>
        <span class="biz-hero-meta-weather-temp" data-biz-weather-temp>—°</span>
        <div
          id="biz-weather-forecast"
          class="biz-weather-panel"
          data-biz-weather-panel
          role="dialog"
          aria-modal="false"
          aria-label="Previsioni meteo"
          hidden
        >
          <div class="biz-weather-panel-inner" data-biz-weather-panel-body>
            <p class="biz-weather-panel-status muted">Caricamento previsioni…</p>
          </div>
        </div>
      </span>
    </div>
    <div class="biz-hero-meta-time">
      <time class="biz-hero-meta-clock" data-biz-clock datetime="">--:--:--</time>
      <span class="biz-hero-meta-date" data-biz-date></span>
    </div>
  </div>
  <div class="biz-hero-main">
    <div class="biz-hero-copy">
      <p class="eyebrow">BizPlan</p>
      <h2><?= e($hello) ?><?= $userName !== '' ? ' ' . e($userName) : '' ?></h2>
      <p class="lede">Oggi hai <?= (int) $appointmentsToday ?> appuntament<?= $appointmentsToday === 1 ? 'o' : 'i' ?> e <?= (int) $activeJobs ?> rapportin<?= $activeJobs === 1 ? 'o' : 'i' ?> questo mese.</p>
    </div>
    <div class="biz-hero-actions" role="group" aria-label="Azioni rapide">
      <div class="biz-everything is-hero-cta" data-everything-search>
        <button
          type="button"
          class="biz-hero-cta is-search"
          data-everything-toggle
          aria-expanded="false"
          aria-controls="biz-everything-panel"
          aria-haspopup="dialog"
          aria-label="Everything: cerca in tutto il sistema"
        >
          <span class="biz-hero-cta-ico" aria-hidden="true"><?= icon('search', 'btn-icon') ?></span>
          <span class="biz-hero-cta-copy">
            <strong>Everything</strong>
            <small>Cerca in tutto il sistema</small>
          </span>
        </button>
        <div
          id="biz-everything-panel"
          class="biz-everything-panel"
          data-everything-panel
          role="dialog"
          aria-modal="false"
          aria-label="Cerca in tutto"
          hidden
        >
          <form class="biz-everything-form" method="get" action="/app/cerca" role="search" data-everything-form>
            <label class="sr-only" for="biz-everything-q">Cerca qualsiasi cosa</label>
            <input
              id="biz-everything-q"
              class="biz-everything-input"
              type="search"
              name="q"
              placeholder="Contatti, documenti, scadenze…"
              maxlength="200"
              autocomplete="off"
              enterkeyhint="search"
              data-everything-input
            >
            <button class="btn btn-accent biz-everything-submit" type="submit">
              <?= icon('search', 'btn-icon') ?>
              <span>Cerca</span>
            </button>
          </form>
          <p class="biz-everything-hint muted">Invio per cercare · Esc per chiudere · scorciatoia <kbd>/</kbd></p>
        </div>
      </div>
      <?php if (module_enabled($authUser ?? null, 'work_reports')): ?>
        <a class="biz-hero-cta is-report" href="/app/rapportini/nuovo">
          <span class="biz-hero-cta-ico" aria-hidden="true"><?= icon('clipboard', 'btn-icon') ?></span>
          <span class="biz-hero-cta-copy">
            <strong>Nuovo rapportino</strong>
            <small>Registra un intervento</small>
          </span>
        </a>
      <?php endif; ?>
      <?php if (module_enabled($authUser ?? null, 'deadlines')): ?>
        <a class="biz-hero-cta is-deadline" href="/app/scadenze/nuova">
          <span class="biz-hero-cta-ico" aria-hidden="true"><?= icon('bell', 'btn-icon') ?></span>
          <span class="biz-hero-cta-copy">
            <strong>Nuova scadenza</strong>
            <small>Pagamenti e promemoria</small>
          </span>
        </a>
      <?php endif; ?>
      <?php if (module_enabled($authUser ?? null, 'events')): ?>
        <a class="biz-hero-cta is-event" href="/app/avvenimenti?nuovo=1">
          <span class="biz-hero-cta-ico" aria-hidden="true"><?= icon('calendar', 'btn-icon') ?></span>
          <span class="biz-hero-cta-copy">
            <strong>Nuovo appuntamento</strong>
            <small>Aggiungi al calendario</small>
          </span>
        </a>
      <?php endif; ?>
      <?php if (module_enabled($authUser ?? null, 'transactions')): ?>
        <a class="biz-hero-cta is-tx" href="/app/movimenti/nuovo">
          <span class="biz-hero-cta-ico" aria-hidden="true"><?= icon('wallet', 'btn-icon') ?></span>
          <span class="biz-hero-cta-copy">
            <strong>Nuovo movimento</strong>
            <small>Entrate e uscite</small>
          </span>
        </a>
      <?php endif; ?>
      <?php if (company_can('board', 'edit')): ?>
        <a class="biz-hero-cta is-board" href="/app/bacheca/nuovo">
          <span class="biz-hero-cta-ico" aria-hidden="true"><?= icon('sticky', 'btn-icon') ?></span>
          <span class="biz-hero-cta-copy">
            <strong>Nuovo Post-it</strong>
            <small>Aggiungi in bacheca</small>
          </span>
        </a>
      <?php endif; ?>
    </div>
  </div>
</section>

<div class="biz-tiles">
  <a class="biz-tile is-blue" href="/app/avvenimenti">
    <span class="biz-tile-icon"><?= icon('calendar') ?></span>
    <span class="muted">Appuntamenti oggi</span>
    <b><?= (int) $appointmentsToday ?></b>
  </a>
  <a class="biz-tile is-green" href="/app/rapportini">
    <span class="biz-tile-icon"><?= icon('clipboard') ?></span>
    <span class="muted">Rapportini mese</span>
    <b><?= (int) $activeJobs ?></b>
  </a>
  <a class="biz-tile is-orange" href="/app/scadenze">
    <span class="biz-tile-icon"><?= icon('bell') ?></span>
    <span class="muted">Scadenze aperte</span>
    <b><?= (int) $openDeadlines ?></b>
  </a>
  <a class="biz-tile is-purple" href="/app/movimenti">
    <span class="biz-tile-icon"><?= icon('wallet') ?></span>
    <span class="muted">Fatturato mese</span>
    <b><?= e(money($monthRevenue)) ?></b>
  </a>
</div>

<div class="biz-panels">
  <section class="card biz-panel">
    <div class="section-head">
      <h2>Prossimo appuntamento</h2>
      <a class="btn btn-ghost btn-sm" href="/app/avvenimenti">Vedi agenda</a>
    </div>
    <?php if ($nextAppointment === null): ?>
      <p class="muted">Nessun appuntamento in programma. <a href="/app/avvenimenti">Aggiungine uno</a>.</p>
    <?php else:
      $startAt = (string) ($nextAppointment['start_at'] ?? '');
      $timeLabel = $startAt;
      try {
          $start = new DateTimeImmutable($startAt);
          $timeLabel = $start->format('d/m/Y H:i');
          if (!empty($nextAppointment['end_at'])) {
              $end = new DateTimeImmutable((string) $nextAppointment['end_at']);
              $timeLabel = $start->format('d/m/Y') . ' · ' . $start->format('H:i') . ' – ' . $end->format('H:i');
          }
      } catch (Throwable) {
      }
    ?>
      <article class="biz-item">
        <span class="biz-item-icon is-blue"><?= icon('calendar') ?></span>
        <div>
          <strong><?= e((string) ($nextAppointment['title'] ?? 'Appuntamento')) ?></strong>
          <p class="muted"><?= e($timeLabel) ?></p>
          <?php if (($nextAppointment['location'] ?? '') !== ''): ?>
            <p class="muted"><?= e((string) $nextAppointment['location']) ?></p>
          <?php endif; ?>
        </div>
      </article>
    <?php endif; ?>
  </section>

  <section class="card biz-panel">
    <div class="section-head">
      <h2>Ultimi rapportini</h2>
      <a class="btn btn-ghost btn-sm" href="/app/rapportini">Tutti</a>
    </div>
    <?php if ($recentReports === []): ?>
      <p class="muted">Nessun rapportino ancora. <a href="/app/rapportini/nuovo">Crea il primo</a>.</p>
    <?php else: ?>
      <div class="report-list">
        <?php foreach ($recentReports as $row):
          $duration = \App\Models\WorkReport::formatDuration((int) ($row['duration_minutes'] ?? 0));
          $dateLabel = (string) ($row['report_date'] ?? '');
          try {
              $dateLabel = (new DateTimeImmutable((string) $row['report_date']))->format('d/m/Y');
          } catch (Throwable) {
          }
        ?>
          <a class="report-card" href="/app/rapportini/<?= (int) $row['id'] ?>">
            <span class="report-icon"><?= icon('clipboard') ?></span>
            <span class="report-main">
              <strong><?= e(($row['work_description'] !== '' ? mb_strimwidth((string) $row['work_description'], 0, 64, '…') : 'Rapportino ' . $dateLabel)) ?></strong>
              <span class="muted">
                <?= e($dateLabel) ?><?php if ($duration !== ''): ?> · <?= e($duration) ?><?php endif; ?>
                <?php if (($row['client_name'] ?? '') !== ''): ?> · <?= e((string) $row['client_name']) ?><?php endif; ?>
              </span>
            </span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</div>

<section class="card">
  <h2>Filtra le statistiche</h2>
    <p class="muted">Incassi, spese, grafici, componenti e previsione seguono periodo, Chi e categoria. Il saldo disponibile segue Chi ed è aggiornato a oggi: il tuo è sempre visibile, quello degli altri solo se nel profilo hanno attivato la condivisione.</p>
  <form class="filters" method="get" action="/app" style="margin-top:14px">
    <div class="pills">
      <?php foreach ($periods as $value => $label): ?>
        <label class="pill <?= ($filters['periodo'] ?? '') === $value ? 'is-on' : '' ?>">
          <input type="radio" name="periodo" value="<?= e($value) ?>" <?= ($filters['periodo'] ?? '') === $value ? 'checked' : '' ?>>
          <?= e($label) ?>
        </label>
      <?php endforeach; ?>
    </div>
    <div class="grid-2">
      <div class="field">
        <label for="dash-chi">Chi</label>
        <select id="dash-chi" name="chi">
          <option value="io" <?= ($filters['chi'] ?? '') === 'io' ? 'selected' : '' ?>>Solo io</option>
          <option value="famiglia" <?= ($filters['chi'] ?? '') === 'famiglia' ? 'selected' : '' ?>>Tutta l'azienda</option>
          <option value="altri" <?= ($filters['chi'] ?? '') === 'altri' ? 'selected' : '' ?>>Tutti tranne me</option>
          <?php foreach ($shared as $person):
            if ((int) $person['id'] === $currentUserId) {
                continue;
            }
          ?>
            <option value="<?= (int) $person['id'] ?>" <?= ($filters['chi'] ?? '') === (string) $person['id'] ? 'selected' : '' ?>><?= e($person['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="dash-categoria">Categoria</label>
        <select id="dash-categoria" name="categoria">
          <option value="">Tutte le categorie</option>
          <?php foreach ($categoryNames as $name): ?>
            <option value="<?= e($name) ?>" <?= ($filters['categoria'] ?? '') === $name ? 'selected' : '' ?>><?= e($name) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label for="dash-from">Dal</label><input id="dash-from" type="date" name="from" value="<?= e($filters['from'] ?? '') ?>"></div>
      <div class="field"><label for="dash-to">Al</label><input id="dash-to" type="date" name="to" value="<?= e($filters['to'] ?? '') ?>"></div>
    </div>
    <p class="muted">Questa settimana è il lunedì–domenica che contiene oggi. Le date si applicano quando scegli Intervallo. La categoria include anche i componenti che usano lo stesso nome; i trasferimenti restano fuori.</p>
    <div class="row-actions">
      <button class="btn btn-primary btn-sm" type="submit"><?= icon('sliders', 'btn-icon') ?> Applica filtri</button>
      <a class="btn btn-ghost btn-sm" href="/app"><?= icon('undo', 'btn-icon') ?> Azzera</a>
    </div>
  </form>
</section>

<div class="<?= $showBalance ? 'grid-3' : 'grid-2' ?>" style="margin-top:18px">
  <article class="card stat stat-income">
    <span class="stat-icon"><?= icon('wallet') ?></span>
    <span class="muted">Entrate</span>
    <b><?= e(money($income ?? 0)) ?></b>
    <small class="muted"><?= e($filterSummary) ?></small>
  </article>
  <article class="card stat stat-expense">
    <span class="stat-icon"><?= icon('tags') ?></span>
    <span class="muted">Uscite</span>
    <b><?= e(money($expense ?? 0)) ?></b>
    <small class="muted"><?= e($filterSummary) ?></small>
  </article>
  <?php if ($showBalance): ?>
  <article class="card stat">
    <span class="stat-icon"><?= icon('budget') ?></span>
    <span class="muted">Saldo disponibile</span>
    <b><?= !empty($balanceVisible) ? e(money($total ?? 0)) : '—' ?></b>
    <small class="muted"><?= e($balanceLabel) ?></small>
  </article>
  <?php endif; ?>
</div>
<?php if ($showBalance && $balanceNote !== ''): ?>
  <p class="muted"><?= e($balanceNote) ?></p>
<?php endif; ?>
<?php if (!empty($periodOpen)): ?>
  <p class="muted">Incassi e spese di questo periodo arrivano fino a oggi. I movimenti con data successiva sono nella previsione.</p>
<?php endif; ?>
<?php
$trend12 = $trend12 ?? [];
$trendRawMax = 0.0;
foreach ($trend12 as $point) {
    $trendRawMax = max($trendRawMax, (float) $point['income'], (float) $point['expense']);
}
$trendNice = static function (float $value): float {
    if ($value <= 0) {
        return 1.0;
    }
    // Piccolo margine sopra il picco, poi arrotonda a un multiplo “bello”
    // più fine (1–2–2.5–3…), così 2,8k → 3k invece di 5k.
    $value *= 1.05;
    $exp = (int) floor(log10($value));
    $step = 10 ** $exp;
    $scaled = $value / $step;
    $candidates = [1.0, 1.2, 1.5, 2.0, 2.5, 3.0, 4.0, 5.0, 6.0, 8.0, 10.0];
    $nice = 10.0;
    foreach ($candidates as $candidate) {
        if ($scaled <= $candidate) {
            $nice = $candidate;
            break;
        }
    }

    return $nice * $step;
};
$trendMax = $trendNice($trendRawMax);
$trendScaleLabel = static function (float $value): string {
    if ($value >= 1000) {
        $thousands = $value / 1000;
        $decimals = fmod($thousands, 1.0) < 0.05 || fmod($thousands, 1.0) > 0.95 ? 0 : 1;

        return number_format($thousands, $decimals, ',', '.') . 'k €';
    }

    return number_format($value, $value >= 100 || fmod($value, 1.0) < 0.01 ? 0 : 2, ',', '.') . ' €';
};
$trendW = 640.0;
$trendH = 140.0;
$trendPadL = 4.0;
$trendPadR = 8.0;
$trendPadT = 8.0;
$trendPadB = 8.0;
$trendCount = count($trend12);
$trendSpanX = max(1.0, $trendCount - 1);
$trendInnerW = $trendW - $trendPadL - $trendPadR;
$trendInnerH = $trendH - $trendPadT - $trendPadB;
$trendIncomePts = [];
$trendExpensePts = [];
foreach ($trend12 as $index => $point) {
    $x = $trendPadL + ($index / $trendSpanX) * $trendInnerW;
    $yIn = $trendPadT + (1 - ((float) $point['income'] / $trendMax)) * $trendInnerH;
    $yOut = $trendPadT + (1 - ((float) $point['expense'] / $trendMax)) * $trendInnerH;
    $trendIncomePts[] = ['x' => $x, 'y' => $yIn, 'label' => (string) $point['label'], 'value' => (float) $point['income']];
    $trendExpensePts[] = ['x' => $x, 'y' => $yOut, 'label' => (string) $point['label'], 'value' => (float) $point['expense']];
}
$trendLine = static function (array $pts): string {
    if ($pts === []) {
        return '';
    }
    $parts = [];
    foreach ($pts as $i => $pt) {
        $parts[] = ($i === 0 ? 'M' : 'L')
            . number_format((float) $pt['x'], 2, '.', '')
            . ' '
            . number_format((float) $pt['y'], 2, '.', '');
    }

    return implode(' ', $parts);
};
$trendTicks = [];
for ($g = 0; $g <= 4; $g++) {
    $trendTicks[] = $trendScaleLabel($trendMax * (1 - $g / 4));
}
?>
<section class="card trend-card" style="margin-top:18px">
  <div class="section-head">
    <h2>Entrate e uscite · ultimi 12 mesi</h2>
    <p class="muted"><?= e($scopeLabel) ?><?php if (($filters['categoria'] ?? '') !== ''): ?> · <?= e($filters['categoria']) ?><?php endif; ?></p>
  </div>
  <?php if ($trend12 === []): ?>
    <p class="muted">Nessun movimento negli ultimi 12 mesi.</p>
  <?php else: ?>
    <div class="trend-chart" role="img" aria-label="Grafico a linee delle entrate e uscite negli ultimi 12 mesi">
      <div class="trend-top">
        <div class="trend-y-scale" aria-hidden="true">
          <?php foreach ($trendTicks as $tickLabel): ?>
            <span><?= e($tickLabel) ?></span>
          <?php endforeach; ?>
        </div>
        <svg class="trend-svg" viewBox="0 0 <?= (int) $trendW ?> <?= (int) $trendH ?>" preserveAspectRatio="xMidYMid meet">
          <?php for ($g = 0; $g <= 4; $g++):
            $gy = $trendPadT + ($g / 4) * $trendInnerH;
          ?>
            <line class="trend-grid" x1="<?= e(number_format($trendPadL, 2, '.', '')) ?>" y1="<?= e(number_format($gy, 2, '.', '')) ?>" x2="<?= e(number_format($trendW - $trendPadR, 2, '.', '')) ?>" y2="<?= e(number_format($gy, 2, '.', '')) ?>"></line>
          <?php endfor; ?>
          <path class="trend-line trend-line-in" d="<?= e($trendLine($trendIncomePts)) ?>" fill="none"></path>
          <path class="trend-line trend-line-out" d="<?= e($trendLine($trendExpensePts)) ?>" fill="none"></path>
          <?php foreach ($trendIncomePts as $pt): ?>
            <circle class="trend-dot trend-dot-in" cx="<?= e(number_format((float) $pt['x'], 2, '.', '')) ?>" cy="<?= e(number_format((float) $pt['y'], 2, '.', '')) ?>" r="3">
              <title><?= e($pt['label']) ?> · Entrate <?= e(money((float) $pt['value'])) ?></title>
            </circle>
          <?php endforeach; ?>
          <?php foreach ($trendExpensePts as $pt): ?>
            <circle class="trend-dot trend-dot-out" cx="<?= e(number_format((float) $pt['x'], 2, '.', '')) ?>" cy="<?= e(number_format((float) $pt['y'], 2, '.', '')) ?>" r="3">
              <title><?= e($pt['label']) ?> · Uscite <?= e(money((float) $pt['value'])) ?></title>
            </circle>
          <?php endforeach; ?>
        </svg>
        <div class="trend-axis">
          <?php foreach ($trend12 as $index => $point):
            if ($index % 2 !== 0 && $index !== $trendCount - 1) {
                continue;
            }
            $pos = $trendCount <= 1 ? 0 : ($index / ($trendCount - 1)) * 100;
            $edge = $index === 0 ? 'is-start' : ($index === $trendCount - 1 ? 'is-end' : '');
          ?>
            <span class="<?= e($edge) ?>" style="left: <?= e(number_format($pos, 2, '.', '')) ?>%"><?= e($point['label']) ?></span>
          <?php endforeach; ?>
        </div>
      </div>
      <p class="legend">
        <span><span class="dot dot-in"></span> Entrate</span>
        <span><span class="dot dot-out"></span> Uscite</span>
      </p>
    </div>
  <?php endif; ?>
</section>
<?php
$forecast = $forecast ?? [
    'average' => 0,
    'planned_expense' => 0,
    'planned_income' => 0,
    'extra' => 0,
    'months' => [],
    'upcoming' => [],
    'until' => '',
];
$forecastMonths = $forecast['months'] ?? [];
$plannedExpense = (float) ($forecast['planned_expense'] ?? 0);
$plannedIncome = (float) ($forecast['planned_income'] ?? 0);
$forecastExtra = (float) ($forecast['extra'] ?? 0);
$projected = (float) ($total ?? 0) - $plannedExpense + $plannedIncome;
$projectedHabit = $projected - $forecastExtra;
$maxForecast = 1.0;
foreach ($forecastMonths as $point) {
    $maxForecast = max($maxForecast, (float) $point['planned_expense'], (float) $point['estimate']);
}
?>
<?php
$seriesRawMax = 0.0;
foreach ($series as $point) {
    $seriesRawMax = max($seriesRawMax, (float) $point['income'], (float) $point['expense']);
}
$seriesMax = $trendNice($seriesRawMax);
$seriesCount = count($series);
$seriesSpanX = max(1.0, $seriesCount - 1);
$seriesInnerW = $trendW - $trendPadL - $trendPadR;
$seriesInnerH = $trendH - $trendPadT - $trendPadB;
$seriesIncomePts = [];
$seriesExpensePts = [];
foreach ($series as $index => $point) {
    $x = $trendPadL + ($index / $seriesSpanX) * $seriesInnerW;
    $yIn = $trendPadT + (1 - ((float) $point['income'] / $seriesMax)) * $seriesInnerH;
    $yOut = $trendPadT + (1 - ((float) $point['expense'] / $seriesMax)) * $seriesInnerH;
    $seriesIncomePts[] = ['x' => $x, 'y' => $yIn, 'label' => (string) $point['label'], 'value' => (float) $point['income']];
    $seriesExpensePts[] = ['x' => $x, 'y' => $yOut, 'label' => (string) $point['label'], 'value' => (float) $point['expense']];
}
$seriesTicks = [];
for ($g = 0; $g <= 4; $g++) {
    $seriesTicks[] = $trendScaleLabel($seriesMax * (1 - $g / 4));
}
$seriesAxisStep = max(1, (int) ceil(max(1, $seriesCount) / 6));
?>
<div class="grid-2" style="margin-top:18px">
  <section class="card">
    <h2><?= e($grainLabel) ?></h2>
    <p class="muted"><?= e($filterSummary) ?></p>
    <?php if ($series === []): ?>
      <p class="muted">Nessun movimento in questo periodo.</p>
    <?php else: ?>
      <div class="trend-chart" role="img" aria-label="<?= e($grainLabel) ?>: <?= e($scopeLabel) ?>">
        <div class="trend-top">
          <div class="trend-y-scale" aria-hidden="true">
            <?php foreach ($seriesTicks as $tickLabel): ?>
              <span><?= e($tickLabel) ?></span>
            <?php endforeach; ?>
          </div>
          <svg class="trend-svg" viewBox="0 0 <?= (int) $trendW ?> <?= (int) $trendH ?>" preserveAspectRatio="xMidYMid meet">
            <?php for ($g = 0; $g <= 4; $g++):
              $gy = $trendPadT + ($g / 4) * $seriesInnerH;
            ?>
              <line class="trend-grid" x1="<?= e(number_format($trendPadL, 2, '.', '')) ?>" y1="<?= e(number_format($gy, 2, '.', '')) ?>" x2="<?= e(number_format($trendW - $trendPadR, 2, '.', '')) ?>" y2="<?= e(number_format($gy, 2, '.', '')) ?>"></line>
            <?php endfor; ?>
            <path class="trend-line trend-line-in" d="<?= e($trendLine($seriesIncomePts)) ?>" fill="none"></path>
            <path class="trend-line trend-line-out" d="<?= e($trendLine($seriesExpensePts)) ?>" fill="none"></path>
            <?php foreach ($seriesIncomePts as $pt): ?>
              <circle class="trend-dot trend-dot-in" cx="<?= e(number_format((float) $pt['x'], 2, '.', '')) ?>" cy="<?= e(number_format((float) $pt['y'], 2, '.', '')) ?>" r="3">
                <title><?= e($pt['label']) ?> · Incassi <?= e(money((float) $pt['value'])) ?></title>
              </circle>
            <?php endforeach; ?>
            <?php foreach ($seriesExpensePts as $pt): ?>
              <circle class="trend-dot trend-dot-out" cx="<?= e(number_format((float) $pt['x'], 2, '.', '')) ?>" cy="<?= e(number_format((float) $pt['y'], 2, '.', '')) ?>" r="3">
                <title><?= e($pt['label']) ?> · Spese <?= e(money((float) $pt['value'])) ?></title>
              </circle>
            <?php endforeach; ?>
          </svg>
          <div class="trend-axis">
            <?php foreach ($series as $index => $point):
              if ($index % $seriesAxisStep !== 0 && $index !== $seriesCount - 1) {
                  continue;
              }
              $pos = $seriesCount <= 1 ? 0 : ($index / ($seriesCount - 1)) * 100;
              $edge = $index === 0 ? 'is-start' : ($index === $seriesCount - 1 ? 'is-end' : '');
            ?>
              <span class="<?= e($edge) ?>" style="left: <?= e(number_format($pos, 2, '.', '')) ?>%"><?= e($point['label']) ?></span>
            <?php endforeach; ?>
          </div>
        </div>
        <p class="legend">
          <span><span class="dot dot-in"></span> Incassi</span>
          <span><span class="dot dot-out"></span> Spese</span>
        </p>
      </div>
    <?php endif; ?>
  </section>
  <section class="card">
    <h2>Spese per categoria</h2>
    <p class="muted"><?= e($filterSummary) ?></p>
    <?php if (($filters['chi'] ?? '') === 'famiglia'): ?>
      <p class="muted">Ci sono tutte le categorie con un importo: quelle in comune e quelle di un solo componente, anche se il movimento è segnato come nascosto.</p>
    <?php endif; ?>
    <?php if ($catTotal <= 0): ?>
      <p class="muted">Nessuna spesa in questo periodo.</p>
    <?php else: ?>
      <div class="donut-wrap">
        <svg class="donut" viewBox="0 0 120 120" aria-hidden="true">
          <circle cx="60" cy="60" r="42" class="donut-track"></circle>
          <?php foreach ($cats as $index => $cat):
            $len = ((float) $cat['total'] / $catTotal) * $circumference;
          ?>
            <circle class="donut-slice" data-slice="<?= (int) $index ?>" cx="60" cy="60" r="42" fill="none" stroke="<?= e($cat['color']) ?>" stroke-width="14"
              stroke-dasharray="<?= e(number_format($len, 2, '.', '')) ?> <?= e(number_format($circumference, 2, '.', '')) ?>"
              stroke-dashoffset="<?= e(number_format(-$offset, 2, '.', '')) ?>"></circle>
          <?php $offset += $len; endforeach; ?>
        </svg>
        <ul class="legend-list">
          <?php foreach ($cats as $index => $cat): ?>
            <li>
              <button type="button" class="legend-pick" data-slice="<?= (int) $index ?>">
                <i style="background: <?= e($cat['color']) ?>"></i>
                <span class="legend-rows">
                  <span class="legend-row">
                    <span class="legend-name"><?= e($cat['name']) ?></span>
                    <span class="legend-amt"><?= e(money((float) $cat['total'])) ?></span>
                    <span class="legend-pct"><?= (int) round(((float) $cat['total'] / $catTotal) * 100) ?>%</span>
                  </span>
                  <?php
                    $avg = (float) ($expenseAverage[$cat['name']] ?? 0);
                    $avgPct = $averageTotal > 0 ? (int) round($avg / $averageTotal * 100) : 0;
                  ?>
                  <span class="legend-row legend-row-avg">
                    <span class="legend-avg-label">Media mensile</span>
                    <span class="legend-amt"><?= e(money($avg)) ?></span>
                    <span class="legend-pct"><?= $avgPct ?>%</span>
                  </span>
                </span>
              </button>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>
    <p class="cat-average">
      <span>Spesa media mensile</span>
      <strong><?= e(money($averageTotal)) ?></strong>
      <?php if ($averageTotal > 0 && $catTotal > 0): ?><span>questo periodo <?= (int) round($catTotal / $averageTotal * 100) ?>%</span><?php endif; ?>
    </p>
    <p class="muted">Media degli ultimi 3 mesi completi. La percentuale è la quota di quella media.</p>
    <h2 style="margin-top:18px">Incassi per categoria</h2>
    <?php if ($incomeTotal <= 0): ?>
      <p class="muted">Nessun incasso in questo periodo.</p>
    <?php else: ?>
      <div class="donut-wrap">
        <svg class="donut" viewBox="0 0 120 120" aria-hidden="true">
          <circle cx="60" cy="60" r="42" class="donut-track"></circle>
          <?php foreach ($incomeCats as $index => $cat):
            $len = ((float) $cat['total'] / $incomeTotal) * $circumference;
          ?>
            <circle class="donut-slice" data-slice="<?= (int) $index ?>" cx="60" cy="60" r="42" fill="none" stroke="<?= e($cat['color']) ?>" stroke-width="14"
              stroke-dasharray="<?= e(number_format($len, 2, '.', '')) ?> <?= e(number_format($circumference, 2, '.', '')) ?>"
              stroke-dashoffset="<?= e(number_format(-$incomeOffset, 2, '.', '')) ?>"></circle>
          <?php $incomeOffset += $len; endforeach; ?>
        </svg>
        <ul class="legend-list">
          <?php foreach ($incomeCats as $index => $cat): ?>
            <li>
              <button type="button" class="legend-pick" data-slice="<?= (int) $index ?>">
                <i style="background: <?= e($cat['color']) ?>"></i>
                <span class="legend-name"><?= e($cat['name']) ?></span>
                <span class="legend-figures">
                  <span class="legend-amt"><?= e(money((float) $cat['total'])) ?></span>
                  <span class="legend-pct"><?= (int) round(((float) $cat['total'] / $incomeTotal) * 100) ?>%</span>
                </span>
              </button>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>
  </section>
</div>

<section class="card" style="margin-top:18px">
  <div class="section-head">
    <h2>Componenti</h2>
    <p class="muted"><?= e($filterSummary) ?></p>
    <a class="btn btn-ghost btn-sm" href="/app/azienda/invita"><?= icon('plus', 'btn-icon') ?> Invita utente</a>
  </div>
  <div class="people">
    <?php foreach ($memberStats as $person):
      $parts = preg_split('/\s+/', (string) $person['name']) ?: [''];
      $initials = strtoupper(mb_substr((string) $parts[0], 0, 1) . mb_substr((string) ($parts[1] ?? ''), 0, 1));
      $personId = (int) $person['id'];
      $query = [
          'periodo' => $filters['periodo'] ?? 'mese',
          'chi' => $personId === $currentUserId ? 'io' : $personId,
      ];
      if (($filters['periodo'] ?? '') === 'custom') {
          $query['from'] = $filters['from'] ?? '';
          $query['to'] = $filters['to'] ?? '';
      }
      if (($filters['categoria'] ?? '') !== '') {
          $query['categoria'] = $filters['categoria'];
      }
      $picked = $selectedId === $personId;
    ?>
      <article class="person <?= $picked ? 'is-selected' : '' ?>">
        <span class="avatar"><?= e($initials) ?></span>
        <div>
          <a href="/app?<?= e(http_build_query($query)) ?>"><strong><?= e($person['name']) ?></strong></a>
          <p class="muted">Incassi <?= e(money((float) $person['income'])) ?> · Spese <?= e(money((float) $person['expense'])) ?></p>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
</section>

<div class="grid-2" style="margin-top:18px">
  <section class="card">
    <h2>Ultimi movimenti</h2>
    <?php if (empty($recent)): ?>
      <p class="muted">Nessun movimento in questo periodo. <a href="/app/movimenti">Registra il primo</a>.</p>
    <?php else: ?>
      <table class="table">
        <tbody>
        <?php foreach ($recent as $tx): ?>
          <tr>
            <td><?= e($tx['occurred_on']) ?></td>
            <td>
              <?= e($tx['description'] ?: $tx['category_name'] ?: movement_label((string) $tx['type'])) ?><?php if (in_array((string) $tx['type'], ['savings', 'withdrawal'], true)): ?> <span class="tx-badge"><?= e(movement_label((string) $tx['type'])) ?></span><?php endif; ?><?php if ((int) ($tx['hide_from_family'] ?? 0) === 1): ?> <span class="tx-badge">Nascosto</span><?php endif; ?>
              <?php if ($showOwner && !empty($tx['owner_name'])): ?><br><span class="muted"><?= e($tx['owner_name']) ?></span><?php endif; ?>
            </td>
            <?php $cashOut = (int) ($tx['to_cash'] ?? 0) === 1; ?>
            <td class="<?= e(movement_amount_class((string) $tx['type'], $cashOut)) ?>"><?= e(movement_amount_prefix((string) $tx['type'], $cashOut)) ?><?= e(money((float) $tx['amount'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </section>
  <section class="card">
    <h2>Prossimi in calendario</h2>
    <?php if (empty($events)): ?>
      <p class="muted">Nessun evento in programma.</p>
    <?php else: foreach ($events as $event): ?>
      <p><strong><?= e($event['title']) ?></strong><br><span class="muted"><?= e($event['start_at']) ?><?php if (!empty($event['owner_name'])): ?> · <?= e($event['owner_name']) ?><?php endif; ?><?php
        $interestedId = (int) ($event['interested_user_id'] ?? 0);
        if ($interestedId > 0 && $interestedId !== (int) $event['user_id']) {
            $interestedLabel = $interestedId === (int) ($currentUserId ?? 0) ? 'te' : (string) ($event['interested_name'] ?? '');
            if ($interestedLabel !== '') {
                echo ' · Per ' . e($interestedLabel);
            }
        }
      ?></span></p>
    <?php endforeach; endif; ?>
    <h2 style="margin-top:18px">Budget in corso</h2>
    <?php if (empty($budgetRows)): ?>
      <p class="muted">Nessun budget impostato.</p>
    <?php else: foreach ($budgetRows as $row): ?>
      <p class="muted"><?= e(money($row['spent'])) ?> / <?= e(money((float) $row['budget']['amount'])) ?></p>
      <div class="progress <?= $row['pct'] > 90 ? 'warn' : '' ?>"><span style="width: <?= (int) $row['pct'] ?>%"></span></div>
    <?php endforeach; endif; ?>
  </section>
</div>

<section class="card" id="previsione" style="margin-top:18px">
  <div class="section-head">
    <h2>Previsione</h2>
    <a class="btn btn-primary btn-sm" href="/app/movimenti/nuovo?prevista=1"><?= icon('clock', 'btn-icon') ?> Spesa futura</a>
  </div>
  <p class="muted"><?= e($scopeLabel) ?>. I prossimi 6 mesi, fino al <?= e($forecast['until'] ?? '') ?>. Una data successiva a oggi non cambia il saldo dei conti: la conti qui. La media delle spese degli ultimi 3 mesi completi è <?= e(money((float) ($forecast['average'] ?? 0))) ?>. Se in un mese hai già inserito delle spese, aggiungiamo solo la differenza. Nel mese in corso quella media vale solo per i giorni che restano. Il saldo previsto parte dal saldo disponibile di questa vista.</p>
  <div class="forecast-figures">
    <p><span class="muted">Spese già inserite</span><strong class="amt-out"><?= e(money($plannedExpense)) ?></strong></p>
    <p><span class="muted">Incassi già inseriti</span><strong class="amt-in"><?= e(money($plannedIncome)) ?></strong></p>
    <p><span class="muted">Stima ancora da inserire</span><strong><?= e(money($forecastExtra)) ?></strong></p>
    <?php if ($showBalance): ?>
    <p><span class="muted">Saldo fra 6 mesi</span><strong><?= !empty($balanceVisible) ? e(money($projected)) : '—' ?></strong><span class="muted">solo movimenti inseriti · <?= e($scopeLabel) ?></span></p>
    <p><span class="muted">Saldo con spese abituali</span><strong><?= !empty($balanceVisible) ? e(money($projectedHabit)) : '—' ?></strong><span class="muted">inseriti più stima · <?= e($scopeLabel) ?></span></p>
    <?php endif; ?>
  </div>
  <?php if ($forecastMonths !== []): ?>
    <div class="bars" role="img" aria-label="Previsione spese dei prossimi 6 mesi">
      <?php foreach ($forecastMonths as $point):
        $outH = (float) $point['planned_expense'] <= 0 ? 0 : max(8, round(((float) $point['planned_expense'] / $maxForecast) * 120));
        $estH = (float) $point['estimate'] <= 0 ? 0 : max(8, round(((float) $point['estimate'] / $maxForecast) * 120));
      ?>
        <div class="bar-col">
          <div class="bar-pair">
            <span class="bar bar-out" style="height: <?= (int) $outH ?>px" title="Inserite <?= e(money((float) $point['planned_expense'])) ?>"></span>
            <span class="bar bar-est" style="height: <?= (int) $estH ?>px" title="Stima <?= e(money((float) $point['estimate'])) ?>"></span>
          </div>
          <span class="bar-label"><?= e($point['label']) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
    <p class="legend"><span class="dot dot-out"></span> Spese inserite <span class="dot dot-est"></span> Stima in più<?php if ($plannedIncome > 0): ?> · incassi inseriti <?= e(money($plannedIncome)) ?><?php endif; ?></p>
  <?php endif; ?>
  <h3 style="margin-top:18px">Prossimi movimenti</h3>
  <?php if (empty($forecast['upcoming'])): ?>
    <p class="muted">Nessuna spesa o incasso futuro. <a href="/app/movimenti/nuovo?prevista=1">Inserisci una spesa futura</a> per vedere l’effetto sul saldo.</p>
  <?php else: ?>
    <table class="table">
      <tbody>
      <?php foreach ($forecast['upcoming'] as $tx): ?>
        <tr>
          <td><?= e($tx['occurred_on']) ?> <span class="tx-badge">Prevista</span></td>
          <td>
            <?= e($tx['description'] ?: $tx['category_name'] ?: movement_label((string) $tx['type'])) ?>
            <?php if ($showOwner && !empty($tx['owner_name'])): ?><br><span class="muted"><?= e($tx['owner_name']) ?></span><?php endif; ?>
          </td>
          <td class="<?= e(movement_amount_class((string) $tx['type'])) ?>"><?= e(movement_amount_prefix((string) $tx['type'])) ?><?= e(money((float) $tx['amount'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <p style="margin-top:12px"><a href="/app/movimenti?when=previsti">Vedi tutti i movimenti previsti</a></p>
  <?php endif; ?>
</section>
