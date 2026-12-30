<?php
$items = is_array($items ?? null) ? $items : [];
$payments = is_array($payments ?? null) ? $payments : [];
$tipo = (string) ($tipo ?? '');
$canEdit = !empty($canEdit);
$labels = [
    'da_incassare' => 'Da incassare',
    'parziale' => 'Parziale',
    'pagata' => 'Pagata',
    'scaduta' => 'Scaduta',
];
$payLabels = \App\Services\SupplierInvoiceArchive::STATUSES;
$collectDue = '0.00';
$collectDone = '0.00';
foreach ($items as $row) {
    $collectDue = \App\Services\DecimalMoney::add($collectDue, (string) ($row['amount_remaining'] ?? '0'), 2);
    $collectDone = \App\Services\DecimalMoney::add($collectDone, (string) ($row['amount_collected'] ?? '0'), 2);
}
$payDue = '0.00';
$payDone = '0.00';
foreach ($payments as $row) {
    $payDue = \App\Services\DecimalMoney::add($payDue, (string) ($row['amount_remaining'] ?? '0'), 2);
    $payDone = \App\Services\DecimalMoney::add($payDone, (string) ($row['amount_paid'] ?? '0'), 2);
}
$showCollect = $tipo === '' || $tipo === 'incassi';
$showPay = $tipo === '' || $tipo === 'pagamenti';
?>
<section class="card">
  <div class="section-head">
    <div>
      <p class="eyebrow">Fatture</p>
      <h2>Scadenzario</h2>
      <p class="muted">Incassi delle fatture emesse e pagamenti delle fatture fornitori, con totali separati.</p>
    </div>
    <a class="btn btn-ghost" href="/app/fatture">Fatture</a>
  </div>
  <form class="filters" method="get" action="/app/fatture/scadenzario">
    <div class="field">
      <label for="scad-tipo">Tipo</label>
      <select id="scad-tipo" name="tipo">
        <option value="">Tutti</option>
        <option value="incassi" <?= $tipo === 'incassi' ? 'selected' : '' ?>>Incassi</option>
        <option value="pagamenti" <?= $tipo === 'pagamenti' ? 'selected' : '' ?>>Pagamenti</option>
      </select>
    </div>
    <button class="btn btn-primary" type="submit">Filtra</button>
  </form>
  <p>Da incassare: <strong><?= e($collectDue) ?></strong> · Incassato: <strong><?= e($collectDone) ?></strong></p>
  <p>Da pagare: <strong><?= e($payDue) ?></strong> · Pagato: <strong><?= e($payDone) ?></strong></p>
</section>
<?php if ($showCollect): ?>
<section class="card">
  <h2>Incassi</h2>
  <?php if ($items === []): ?>
    <p class="muted">Nessuna fattura emessa da incassare.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Numero</th><th>Cliente</th><th>Data</th><th>Scadenza</th><th>Dovuto</th><th>Incassato</th><th>Residuo</th><th>Stato</th><th></th>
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
<?php endif; ?>
<?php if ($showPay): ?>
<section class="card">
  <h2>Pagamenti</h2>
  <?php if ($payments === []): ?>
    <p class="muted">Nessuna fattura fornitore da pagare.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Numero</th><th>Fornitore</th><th>Data</th><th>Scadenza</th><th>Dovuto</th><th>Pagato</th><th>Residuo</th><th>Stato</th><th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($payments as $row): ?>
            <?php $st = (string) ($row['payment_status'] ?? 'da_pagare'); ?>
            <tr>
              <td><?= e((string) ($row['invoice_number'] ?? '')) ?></td>
              <td><?= e((string) ($row['supplier_name'] ?? '')) ?></td>
              <td><?= e((string) ($row['invoice_date'] ?? '')) ?></td>
              <td><?= e((string) ($row['due_on'] ?? '')) ?></td>
              <td><?= e((string) ($row['amount_due'] ?? '')) ?></td>
              <td><?= e((string) ($row['amount_paid'] ?? '')) ?></td>
              <td><?= e((string) ($row['amount_remaining'] ?? '')) ?></td>
              <td><?= e($payLabels[$st] ?? $st) ?></td>
              <td><a href="/app/fatture-fornitori/<?= (int) $row['id'] ?>">Apri</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
<?php endif; ?>
