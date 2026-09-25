<?php
$filters = $filters ?? ['periodo' => 'mese', 'from' => '', 'to' => '', 'tipo' => '', 'categorie' => []];
$catalog = $catalog ?? [];
$chosen = $filters['categorie'] ?? [];
$totals = $totals ?? ['income' => 0, 'expense' => 0, 'income_count' => 0, 'expense_count' => 0];
$series = $series ?? [];
$income = (float) $totals['income'];
$expense = (float) $totals['expense'];
$periods = [
    'settimana' => 'Questa settimana',
    'mese' => 'Questo mese',
    'scorso' => 'Mese scorso',
    'trimestre' => 'Ultimi 3 mesi',
    'anno' => 'Quest’anno',
    'tutto' => 'Tutto',
    'custom' => 'Intervallo',
];
$grainLabel = match ($grain ?? 'month') {
    'day' => 'Andamento giornaliero',
    'year' => 'Andamento annuale',
    default => 'Andamento mensile',
};
$showExpense = ($filters['tipo'] ?? '') !== 'income';
$showIncome = ($filters['tipo'] ?? '') !== 'expense';
$maxBar = 1.0;
foreach ($series as $point) {
    $maxBar = max($maxBar, (float) $point['income'], (float) $point['expense']);
}
$donut = static function (array $rows): void {
    $total = 0.0;
    foreach ($rows as $row) {
        $total += (float) $row['total'];
    }
    if ($total <= 0) {
        echo '<p class="muted">Nessun importo in questo periodo.</p>';
        return;
    }
    $circumference = 2 * M_PI * 42;
    $offset = 0.0;
    echo '<div class="donut-wrap"><svg class="donut" viewBox="0 0 120 120" aria-hidden="true"><circle cx="60" cy="60" r="42" class="donut-track"></circle>';
    foreach ($rows as $row) {
        $len = ((float) $row['total'] / $total) * $circumference;
        echo '<circle cx="60" cy="60" r="42" fill="none" stroke="' . e((string) $row['color']) . '" stroke-width="14" stroke-dasharray="'
            . e(number_format($len, 2, '.', '')) . ' ' . e(number_format($circumference, 2, '.', '')) . '" stroke-dashoffset="'
            . e(number_format(-$offset, 2, '.', '')) . '"></circle>';
        $offset += $len;
    }
    echo '</svg><ul class="legend-list">';
    foreach ($rows as $row) {
        $pct = (int) round(((float) $row['total'] / $total) * 100);
        echo '<li><i style="background: ' . e((string) $row['color']) . '"></i>' . e((string) $row['name']) . ' <span>' . $pct . '%</span></li>';
    }
    echo '</ul></div>';
};
?>
<section class="card">
  <h2>Periodo</h2>
  <p class="muted">Totali di tutti gli utenti. I grafici non riportano nomi né importi delle singole persone.</p>
  <form class="filters" method="get" action="/admin/statistiche" style="margin-top:14px">
    <div class="pills">
      <?php foreach ($periods as $value => $label): ?>
        <label class="pill <?= ($filters['periodo'] ?? '') === $value ? 'is-on' : '' ?>">
          <input type="radio" name="periodo" value="<?= e($value) ?>" <?= ($filters['periodo'] ?? '') === $value ? 'checked' : '' ?>>
          <?= e($label) ?>
        </label>
      <?php endforeach; ?>
    </div>
    <div class="pills">
      <?php foreach (['' => 'Spese e incassi', 'expense' => 'Solo spese', 'income' => 'Solo incassi'] as $value => $label): ?>
        <label class="pill <?= ($filters['tipo'] ?? '') === $value ? 'is-on' : '' ?>">
          <input type="radio" name="tipo" value="<?= e($value) ?>" <?= ($filters['tipo'] ?? '') === $value ? 'checked' : '' ?>>
          <?= e($label) ?>
        </label>
      <?php endforeach; ?>
    </div>
    <div class="grid-2">
      <div class="field"><label for="stats-from">Dal</label><input id="stats-from" type="date" name="from" value="<?= e($filters['from']) ?>"></div>
      <div class="field"><label for="stats-to">Al</label><input id="stats-to" type="date" name="to" value="<?= e($filters['to']) ?>"></div>
      <div class="field" data-cat-picker>
        <label for="stats-cat">Categorie</label>
        <select id="stats-cat" name="categorie[]" data-cat-add>
          <option value="">Aggiungi una categoria</option>
          <?php foreach ($catalog as $name): ?>
            <option value="<?= e($name) ?>" <?= in_array($name, $chosen, true) ? 'hidden disabled' : '' ?>><?= e($name) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="pills cat-pills" data-cat-pills>
          <?php foreach ($chosen as $name): ?>
            <span class="pill is-on cat-pill">
              <?= e($name) ?>
              <button type="button" data-cat-remove aria-label="Rimuovi <?= e($name) ?>">×</button>
              <input type="hidden" name="categorie[]" value="<?= e($name) ?>">
            </span>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
    <p class="muted">Questa settimana è il lunedì–domenica che contiene oggi. Le date si applicano quando scegli Intervallo. Puoi aggiungere più categorie: restano in pillole sotto il menu.</p>
    <div class="row-actions">
      <button class="btn btn-primary btn-sm" type="submit">Applica filtri</button>
      <a class="btn btn-ghost btn-sm" href="/admin/statistiche">Azzera</a>
    </div>
  </form>
</section>

<div class="grid-3" style="margin-top:18px">
  <article class="card stat stat-income">
    <span class="muted">Incassi</span>
    <b><?= e(money($income)) ?></b>
    <small class="muted"><?= (int) $totals['income_count'] === 1 ? '1 movimento' : (int) $totals['income_count'] . ' movimenti' ?></small>
  </article>
  <article class="card stat stat-expense">
    <span class="muted">Spese</span>
    <b><?= e(money($expense)) ?></b>
    <small class="muted"><?= (int) $totals['expense_count'] === 1 ? '1 movimento' : (int) $totals['expense_count'] . ' movimenti' ?></small>
  </article>
  <article class="card stat">
    <span class="muted">Saldo</span>
    <b><?= e(money($income - $expense)) ?></b>
    <small class="muted">incassi meno spese</small>
  </article>
</div>

<section class="card" style="margin-top:18px">
  <h2><?= e($grainLabel) ?></h2>
  <?php if ($series === [] || ($income <= 0 && $expense <= 0)): ?>
    <p class="muted">Nessun movimento in questo periodo.</p>
  <?php else: ?>
    <div class="bars" role="img" aria-label="<?= e($grainLabel) ?> globale">
      <?php foreach ($series as $point):
        $inH = (float) $point['income'] <= 0 ? 0 : max(8, round(((float) $point['income'] / $maxBar) * 120));
        $outH = (float) $point['expense'] <= 0 ? 0 : max(8, round(((float) $point['expense'] / $maxBar) * 120));
      ?>
        <div class="bar-col">
          <div class="bar-pair">
            <?php if ($showIncome): ?><span class="bar bar-in" style="height: <?= (int) $inH ?>px" title="Incassi <?= e(money((float) $point['income'])) ?>"></span><?php endif; ?>
            <?php if ($showExpense): ?><span class="bar bar-out" style="height: <?= (int) $outH ?>px" title="Spese <?= e(money((float) $point['expense'])) ?>"></span><?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <?php
    $axisLast = count($series) - 1;
    $axisStep = max(1, (int) ceil(count($series) / 6));
    ?>
    <div class="bar-axis">
      <?php foreach ($series as $index => $point):
        if ($index % $axisStep !== 0 && $index !== $axisLast) {
            continue;
        }
        $pos = $axisLast === 0 ? 0 : ($index / $axisLast) * 100;
        $edge = $index === 0 ? 'is-start' : ($index === $axisLast ? 'is-end' : '');
      ?>
        <span class="<?= e($edge) ?>" style="left: <?= e(number_format($pos, 2, '.', '')) ?>%"><?= e($point['label']) ?></span>
      <?php endforeach; ?>
    </div>
    <p class="legend"><span class="dot dot-in"></span> Incassi <span class="dot dot-out"></span> Spese</p>
  <?php endif; ?>
</section>

<div class="grid-2" style="margin-top:18px">
  <?php if ($showExpense): ?>
    <section class="card">
      <h2>Spese per categoria</h2>
      <?php $donut($expenseCats ?? []); ?>
    </section>
  <?php endif; ?>
  <?php if ($showIncome): ?>
    <section class="card">
      <h2>Incassi per categoria</h2>
      <?php $donut($incomeCats ?? []); ?>
    </section>
  <?php endif; ?>
</div>

<section class="card" style="margin-top:18px">
  <h2>Dettaglio categorie</h2>
  <?php
  $rows = [];
  if ($showExpense) {
      foreach ($expenseRows ?? [] as $row) {
          $rows[] = $row + ['kind' => 'Spesa'];
      }
  }
  if ($showIncome) {
      foreach ($incomeRows ?? [] as $row) {
          $rows[] = $row + ['kind' => 'Entrata'];
      }
  }
  usort($rows, static fn (array $a, array $b): int => ((float) $b['total']) <=> ((float) $a['total']));
  ?>
  <?php if ($rows === []): ?>
    <p class="muted">Nessuna categoria con questi filtri.</p>
  <?php else: ?>
    <table class="table">
      <thead><tr><th>Categoria</th><th>Tipo</th><th>Importo</th><th>Quota sul tipo</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $row):
        $base = $row['kind'] === 'Spesa' ? $expense : $income;
        $pct = $base > 0 ? (int) round(((float) $row['total'] / $base) * 100) : 0;
      ?>
        <tr>
          <td><?= e($row['name']) ?></td>
          <td><?= e($row['kind']) ?></td>
          <td><?= e(money((float) $row['total'])) ?></td>
          <td><?= $pct ?>%</td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</section>
