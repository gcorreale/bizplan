<?php
$months = $monthly ?? [];
$maxBar = 1;
foreach ($months as $month) {
    $maxBar = max($maxBar, (float) $month['income'], (float) $month['expense']);
}
$cats = $expenseCats ?? [];
$catTotal = 0.0;
foreach ($cats as $cat) {
    $catTotal += (float) $cat['total'];
}
$circumference = 2 * M_PI * 42;
$offset = 0.0;
?>
<div class="grid-3">
  <article class="card stat stat-income">
    <span class="stat-icon"><?= icon('wallet') ?></span>
    <span class="muted">Incassi del mese</span>
    <b><?= e(money($income ?? 0)) ?></b>
    <small class="muted">di tutta la famiglia condivisa</small>
  </article>
  <article class="card stat stat-expense">
    <span class="stat-icon"><?= icon('tags') ?></span>
    <span class="muted">Spese del mese</span>
    <b><?= e(money($expense ?? 0)) ?></b>
    <small class="muted">somma di tutti i componenti</small>
  </article>
  <article class="card stat">
    <span class="stat-icon"><?= icon('budget') ?></span>
    <span class="muted">Saldo del mese</span>
    <b><?= e(money($balanceMonth ?? 0)) ?></b>
    <small class="muted">Conti personali <?= e(money($total ?? 0)) ?></small>
  </article>
</div>

<section class="card" style="margin-top:18px">
  <div class="section-head">
    <h2>Componenti</h2>
    <a class="btn btn-ghost btn-sm" href="/app/profilo">Aggiungi utente</a>
  </div>
  <div class="people">
    <?php foreach ($memberStats as $person):
      $parts = preg_split('/\s+/', (string) $person['name']) ?: [''];
      $initials = strtoupper(mb_substr((string) $parts[0], 0, 1) . mb_substr((string) ($parts[1] ?? ''), 0, 1));
    ?>
      <article class="person">
        <span class="avatar"><?= e($initials) ?></span>
        <div>
          <strong><?= e($person['name']) ?></strong>
          <p class="muted">+<?= e(money((float) $person['income'])) ?> · −<?= e(money((float) $person['expense'])) ?></p>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
</section>

<div class="grid-2" style="margin-top:18px">
  <section class="card">
    <h2>Andamento 6 mesi</h2>
    <div class="bars" role="img" aria-label="Incassi e spese degli ultimi sei mesi">
      <?php foreach ($months as $month): ?>
        <div class="bar-col">
          <div class="bar-pair">
            <span class="bar bar-in" style="height: <?= max(4, round(((float) $month['income'] / $maxBar) * 120)) ?>px" title="Incassi <?= e(money((float) $month['income'])) ?>"></span>
            <span class="bar bar-out" style="height: <?= max(4, round(((float) $month['expense'] / $maxBar) * 120)) ?>px" title="Spese <?= e(money((float) $month['expense'])) ?>"></span>
          </div>
          <small><?= e($month['label']) ?></small>
        </div>
      <?php endforeach; ?>
    </div>
    <p class="legend"><span class="dot dot-in"></span> Incassi <span class="dot dot-out"></span> Spese</p>
  </section>
  <section class="card">
    <h2>Spese per categoria</h2>
    <?php if ($catTotal <= 0): ?>
      <p class="muted">Nessuna spesa questo mese.</p>
    <?php else: ?>
      <div class="donut-wrap">
        <svg class="donut" viewBox="0 0 120 120" aria-hidden="true">
          <circle cx="60" cy="60" r="42" class="donut-track"></circle>
          <?php foreach ($cats as $cat):
            $len = ((float) $cat['total'] / $catTotal) * $circumference;
          ?>
            <circle cx="60" cy="60" r="42" fill="none" stroke="<?= e($cat['color']) ?>" stroke-width="14"
              stroke-dasharray="<?= e(number_format($len, 2, '.', '')) ?> <?= e(number_format($circumference, 2, '.', '')) ?>"
              stroke-dashoffset="<?= e(number_format(-$offset, 2, '.', '')) ?>"></circle>
          <?php $offset += $len; endforeach; ?>
        </svg>
        <ul class="legend-list">
          <?php foreach ($cats as $cat): ?>
            <li><i style="background: <?= e($cat['color']) ?>"></i><?= e($cat['name']) ?> <span><?= e(money((float) $cat['total'])) ?></span></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>
  </section>
</div>

<div class="grid-2" style="margin-top:18px">
  <section class="card">
    <h2>Ultimi movimenti condivisi</h2>
    <?php if (empty($recent)): ?>
      <p class="muted">Nessun movimento. <a href="/app/movimenti">Registra il primo</a>.</p>
    <?php else: ?>
      <table class="table">
        <tbody>
        <?php foreach ($recent as $tx): ?>
          <tr>
            <td><?= e($tx['occurred_on']) ?></td>
            <td><?= e($tx['description'] ?: $tx['category_name'] ?: $tx['type']) ?><br><span class="muted"><?= e($tx['owner_name'] ?? '') ?></span></td>
            <td class="<?= $tx['type'] === 'income' ? 'amt-in' : 'amt-out' ?>"><?= $tx['type'] === 'income' ? '+' : '−' ?><?= e(money((float) $tx['amount'])) ?></td>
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
      <p><strong><?= e($event['title']) ?></strong><br><span class="muted"><?= e($event['start_at']) ?></span></p>
    <?php endforeach; endif; ?>
    <h2 style="margin-top:18px">Budget del mese</h2>
    <?php if (empty($budgetRows)): ?>
      <p class="muted">Nessun budget impostato.</p>
    <?php else: foreach ($budgetRows as $row): ?>
      <p class="muted"><?= e(money($row['spent'])) ?> / <?= e(money((float) $row['budget']['amount'])) ?></p>
      <div class="progress <?= $row['pct'] > 90 ? 'warn' : '' ?>"><span style="width: <?= (int) $row['pct'] ?>%"></span></div>
    <?php endforeach; endif; ?>
  </section>
</div>
