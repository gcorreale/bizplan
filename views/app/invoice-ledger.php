<?php
$items = is_array($items ?? null) ? $items : [];
$canEdit = !empty($canEdit);
$labels = [
    'da_incassare' => 'Da incassare',
    'parziale' => 'Parziale',
    'pagata' => 'Pagata',
    'scaduta' => 'Scaduta',
];
?>
<section class="card">
  <div class="section-head">
    <div>
      <p class="eyebrow">Fatture</p>
      <h2>Scadenzario clienti</h2>
      <p class="muted">Incassi collegati alle fatture emesse. Gli incassi generano un’entrata in prima nota.</p>
    </div>
    <a class="btn btn-ghost" href="/app/fatture">Fatture</a>
  </div>
  <?php if ($items === []): ?>
    <p class="muted">Nessuna fattura emessa da incassare.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Numero</th>
            <th>Cliente</th>
            <th>Data</th>
            <th>Scadenza</th>
            <th>Dovuto</th>
            <th>Incassato</th>
            <th>Residuo</th>
            <th>Stato</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($items as $row): ?>
            <?php $st = (string) ($row['collection_status'] ?? 'da_incassare'); ?>
            <tr>
              <td><?= e((string) ($row['number'] ?? '')) ?></td>
              <td><?= e((string) ($row['customer_name'] ?? '')) ?></td>
              <td><?= e((string) ($row['doc_date'] ?? '')) ?></td>
              <td><?= e((string) ($row['payment_due_on'] ?? '')) ?></td>
              <td><?= e((string) ($row['amount_due'] ?? '')) ?></td>
              <td><?= e((string) ($row['amount_collected'] ?? '')) ?></td>
              <td><?= e((string) ($row['amount_remaining'] ?? '')) ?></td>
              <td><?= e($labels[$st] ?? $st) ?></td>
              <td>
                <a href="/app/fatture/<?= (int) $row['id'] ?>">Apri</a>
                <?php if ($canEdit && $st !== 'pagata'): ?>
                  · <a href="/app/fatture/<?= (int) $row['id'] ?>/sollecito">Sollecito</a>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
