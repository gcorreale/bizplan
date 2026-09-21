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
