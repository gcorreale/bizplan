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
    <?php if (empty($byDay)): ?>
      <p class="muted">Ancora nessuna visita registrata.</p>
    <?php else:
      $max = 1;
      foreach ($byDay as $row) {
          $max = max($max, (int) $row['total']);
      }
      $months = [1 => 'gen', 2 => 'feb', 3 => 'mar', 4 => 'apr', 5 => 'mag', 6 => 'giu', 7 => 'lug', 8 => 'ago', 9 => 'set', 10 => 'ott', 11 => 'nov', 12 => 'dic'];
    ?>
      <ul class="visit-rows">
        <?php foreach ($byDay as $row):
          $total = (int) $row['total'];
          $pct = max(4, (int) round(($total / $max) * 100));
          $stamp = strtotime((string) $row['day']) ?: time();
          $label = date('j', $stamp) . ' ' . ($months[(int) date('n', $stamp)] ?? '');
        ?>
          <li>
            <span class="visit-day"><?= e($label) ?></span>
            <span class="visit-track" role="img" aria-label="<?= e($label) ?>: <?= $total ?> visite"><span class="<?= $total === $max ? 'is-peak' : '' ?>" style="width: <?= $pct ?>%"></span></span>
            <b><?= $total ?></b>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
  <section class="card">
    <h2>Pagine più viste</h2>
    <?php if (empty($topPages)): ?>
      <p class="muted">Nessuna pagina registrata.</p>
    <?php else:
      $pageMax = 1;
      foreach ($topPages as $row) {
          $pageMax = max($pageMax, (int) $row['total']);
      }
    ?>
      <ol class="page-rank">
        <?php foreach ($topPages as $row):
          $total = (int) $row['total'];
          $pct = max(4, (int) round(($total / $pageMax) * 100));
        ?>
          <li>
            <span class="page-path" title="<?= e($row['path']) ?>"><?= e($row['path']) ?></span>
            <span class="visit-track"><span style="width: <?= $pct ?>%"></span></span>
            <b><?= $total ?></b>
          </li>
        <?php endforeach; ?>
      </ol>
    <?php endif; ?>
    <p class="visit-note">IP unici, 7 giorni <b><?= (int) $uniqueWeek ?></b> · Pagine CMS <b><?= (int) $pages ?></b></p>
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
