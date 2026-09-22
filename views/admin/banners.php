<?php
$ctr = static function (int $clicks, int $impressions): string {
    if ($impressions === 0) {
        return '—';
    }
    return number_format($clicks / $impressions * 100, 1, ',', '') . '%';
};
$totals = ['impressions' => 0, 'clicks' => 0];
foreach ($positions as $row) {
    $totals['impressions'] += $row['impressions'];
    $totals['clicks'] += $row['clicks'];
}
?>
<section class="stack">
  <div class="grid-3">
    <article class="card stat"><span class="muted">Visioni</span><b><?= (int) $totals['impressions'] ?></b></article>
    <article class="card stat"><span class="muted">Click</span><b><?= (int) $totals['clicks'] ?></b></article>
    <article class="card stat"><span class="muted">CTR</span><b><?= e($ctr($totals['clicks'], $totals['impressions'])) ?></b></article>
  </div>

  <section class="card">
    <h2>Posizioni</h2>
    <p class="muted">Ogni posizione è uno spazio fisso. Se ci sono più banner attivi, ne viene mostrato uno a rotazione.</p>
    <table class="table">
      <thead><tr><th>Posizione</th><th>Attivi</th><th>Visioni</th><th>Click</th><th>CTR</th></tr></thead>
      <tbody>
      <?php foreach ($positions as $key => $row): ?>
        <tr>
          <td><a href="/admin/banner?posizione=<?= e($key) ?>"><?= e($row['label']) ?></a></td>
          <td><?= (int) $row['active'] ?></td>
          <td><?= (int) $row['impressions'] ?></td>
          <td><?= (int) $row['clicks'] ?></td>
          <td><?= e($ctr((int) $row['clicks'], (int) $row['impressions'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </section>

  <section class="card">
    <div class="section-head">
      <h2>Banner<?= $filter !== '' ? ' · ' . e($positions[$filter]['label'] ?? '') : '' ?></h2>
      <a class="btn btn-primary" href="/admin/banner/nuovo">Nuovo banner</a>
    </div>
    <table class="table">
      <thead><tr><th>Nome</th><th>Posizione</th><th>Stato</th><th>Visioni</th><th>Click</th><th>CTR</th><th></th></tr></thead>
      <tbody>
      <?php if ($banners === []): ?>
        <tr><td colspan="7" class="muted">Nessun banner<?= $filter !== '' ? ' in questa posizione' : '' ?>.</td></tr>
      <?php endif; ?>
      <?php foreach ($banners as $banner): ?>
        <tr>
          <td><?= e($banner['name']) ?></td>
          <td><?= e($positions[$banner['position']]['label'] ?? $banner['position']) ?></td>
          <td><?= (int) $banner['is_active'] ? 'attivo' : 'in pausa' ?></td>
          <td><?= (int) $banner['impressions'] ?></td>
          <td><?= (int) $banner['clicks'] ?></td>
          <td><?= e($ctr((int) $banner['clicks'], (int) $banner['impressions'])) ?></td>
          <td class="row-actions">
            <a class="icon-action" href="/admin/banner/<?= (int) $banner['id'] ?>" aria-label="Modifica" title="Modifica"><?= icon('pencil', 'nav-icon') ?></a>
            <form method="post" action="/admin/banner/<?= (int) $banner['id'] ?>/elimina" data-confirm="Eliminare il banner?"><?= csrf_field() ?>
              <button class="icon-action icon-action-danger" type="submit" aria-label="Elimina" title="Elimina"><?= icon('trash', 'nav-icon') ?></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </section>
</section>
