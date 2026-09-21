<div class="grid-3">
  <article class="card stat"><span class="muted">Saldo complessivo</span><b><?= e(money($total ?? 0)) ?></b></article>
  <article class="card stat"><span class="muted">Entrate del mese</span><b><?= e(money($income ?? 0)) ?></b></article>
  <article class="card stat"><span class="muted">Spese del mese</span><b><?= e(money($expense ?? 0)) ?></b></article>
</div>

<div class="grid-2" style="margin-top:18px">
  <section class="card">
    <h2>Conti</h2>
    <?php if (empty($balances)): ?>
      <p class="muted">Nessun conto. <a href="/app/conti">Creane uno</a>.</p>
    <?php else: foreach ($balances as $row): ?>
      <p><strong><?= e($row['account']['name']) ?></strong> <span class="muted"><?= e(money($row['balance'], $row['account']['currency'])) ?></span></p>
    <?php endforeach; endif; ?>
  </section>
  <section class="card">
    <h2>Prossimi avvenimenti</h2>
    <?php if (empty($events)): ?>
      <p class="muted">Nessun evento in programma.</p>
    <?php else: foreach ($events as $event): ?>
      <p><strong><?= e($event['title']) ?></strong><br><span class="muted"><?= e($event['start_at']) ?></span></p>
    <?php endforeach; endif; ?>
  </section>
</div>

<div class="grid-2" style="margin-top:18px">
  <section class="card">
    <h2>Budget del mese</h2>
    <?php if (empty($budgetRows)): ?>
      <p class="muted">Nessun budget impostato.</p>
    <?php else: foreach ($budgetRows as $row): ?>
      <p class="muted"><?= e(money($row['spent'])) ?> / <?= e(money((float) $row['budget']['amount'])) ?></p>
      <div class="progress <?= $row['pct'] > 90 ? 'warn' : '' ?>"><span style="width: <?= (int) $row['pct'] ?>%"></span></div>
    <?php endforeach; endif; ?>
  </section>
  <section class="card">
    <h2>Ultimi movimenti</h2>
    <?php if (empty($recent)): ?>
      <p class="muted">Nessun movimento.</p>
    <?php else: ?>
      <table class="table">
        <tbody>
        <?php foreach ($recent as $tx): ?>
          <tr>
            <td><?= e($tx['occurred_on']) ?></td>
            <td><?= e($tx['description'] ?: $tx['category_name'] ?: $tx['type']) ?></td>
            <td><?= $tx['type'] === 'income' ? '+' : '-' ?><?= e(money((float) $tx['amount'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </section>
</div>
