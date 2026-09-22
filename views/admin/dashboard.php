<?php if (!empty($authAdmin['must_change_password'])): ?>
  <div class="warn-banner">Stai usando (o hai ancora) una password da cambiare. Vai su <a href="/admin/account">Account</a> e impostane una nuova, poi attiva la 2FA.</div>
<?php endif; ?>
<div class="grid-3">
  <article class="card stat"><span class="muted">Utenti</span><b><?= (int) $users ?></b></article>
  <article class="card stat"><span class="muted">Visite oggi</span><b><?= (int) $visitsToday ?></b></article>
  <article class="card stat"><span class="muted">Visite 7 giorni</span><b><?= (int) $visitsWeek ?></b></article>
</div>
<div class="grid-2" style="margin-top:18px">
  <section class="card">
    <h2>Andamento visite</h2>
    <?php
    $max = 1;
    foreach ($byDay as $row) { $max = max($max, (int) $row['total']); }
    foreach ($byDay as $row):
      $pct = round(((int) $row['total'] / $max) * 100);
    ?>
      <p class="muted"><?= e($row['day']) ?> · <?= (int) $row['total'] ?></p>
      <div class="progress"><span style="width: <?= $pct ?>%"></span></div>
    <?php endforeach; ?>
    <?php if (empty($byDay)): ?><p class="muted">Ancora nessuna visita registrata.</p><?php endif; ?>
  </section>
  <section class="card">
    <h2>Pagine più viste</h2>
    <table class="table">
      <?php foreach ($topPages as $row): ?>
        <tr><td><?= e($row['path']) ?></td><td><?= (int) $row['total'] ?></td></tr>
      <?php endforeach; ?>
    </table>
    <p class="muted">IP unici (7 giorni): <?= (int) $uniqueWeek ?> · Pagine CMS: <?= (int) $pages ?></p>
  </section>
</div>
<?php
$cats = $expenseCats ?? [];
$catTotal = 0.0;
foreach ($cats as $cat) {
    $catTotal += (float) $cat['total'];
}
?>
<section class="card" style="margin-top:18px">
  <h2>Spese del mese, per categoria</h2>
  <p class="muted">Totali di tutti gli utenti, senza nomi e senza movimenti singoli. Incassi <?= e(money($income ?? 0)) ?> · spese <?= e(money($expense ?? 0)) ?>.</p>
  <?php if ($catTotal <= 0): ?>
    <p class="muted">Nessuna spesa questo mese.</p>
  <?php else: ?>
    <table class="table">
      <thead><tr><th>Categoria</th><th>Importo</th><th>Quota</th></tr></thead>
      <tbody>
      <?php foreach ($cats as $cat):
        $pct = round(((float) $cat['total'] / $catTotal) * 100);
      ?>
        <tr>
          <td><?= e($cat['name']) ?></td>
          <td><?= e(money((float) $cat['total'])) ?></td>
          <td><?= (int) $pct ?>%</td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</section>
