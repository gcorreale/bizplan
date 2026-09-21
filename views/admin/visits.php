<div class="grid-3">
  <article class="card stat"><span class="muted">Oggi</span><b><?= (int) $today ?></b></article>
  <article class="card stat"><span class="muted">7 giorni</span><b><?= (int) $week ?></b></article>
  <article class="card stat"><span class="muted">IP unici 30gg</span><b><?= (int) $unique ?></b></article>
</div>
<section class="card" style="margin-top:18px">
  <h2>Per giorno</h2>
  <?php foreach ($byDay as $row): ?>
    <p><?= e($row['day']) ?> — <?= (int) $row['total'] ?></p>
  <?php endforeach; ?>
</section>
<section class="card" style="margin-top:18px">
  <h2>Pagine</h2>
  <table class="table">
    <?php foreach ($topPages as $row): ?>
      <tr><td><?= e($row['path']) ?></td><td><?= (int) $row['total'] ?></td></tr>
    <?php endforeach; ?>
  </table>
</section>
<section class="card" style="margin-top:18px">
  <h2>Ultime visite</h2>
  <p class="muted">Gli IP sono conservati in forma hashata.</p>
  <table class="table">
    <thead><tr><th>Quando</th><th>Percorso</th><th>Metodo</th></tr></thead>
    <tbody>
    <?php foreach ($latest as $row): ?>
      <tr>
        <td><?= e($row['visited_at']) ?></td>
        <td><?= e($row['path']) ?></td>
        <td><?= e($row['method']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
