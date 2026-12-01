<?php
$kind = (string) ($kind ?? 'quote');
$basePath = (string) ($basePath ?? '/app/preventivi');
$doc = is_array($doc ?? null) ? $doc : [];
$lines = is_array($lines ?? null) ? $lines : [];
$canEdit = !empty($canEdit);
$isOwner = !empty($isOwner);
$totals = \App\Models\CommercialDoc::totals($lines);
$currency = (string) ($doc['currency'] ?? 'EUR');
$number = trim((string) ($doc['number'] ?? '')) !== '' ? (string) $doc['number'] : ('#' . (int) ($doc['id'] ?? 0));
$typeLabel = \App\Models\CommercialDoc::invoiceTypeLabel($doc + ['kind' => $kind]);
$statuses = ['bozza' => 'Bozza', 'inviato' => 'Inviato', 'confermato' => 'Confermato', 'pagato' => 'Pagato', 'annullato' => 'Annullato'];
$status = $statuses[(string) ($doc['status'] ?? '')] ?? (string) ($doc['status'] ?? '');
?>
<section class="card">
  <p><a href="<?= e($basePath) ?>">← Torna all’elenco</a></p>
  <div class="section-head">
    <div>
      <p class="eyebrow"><?= e(\App\Models\CommercialDoc::KINDS[$kind] ?? 'Documento') ?></p>
      <h2><?= e($number) ?></h2>
      <p class="muted">
        <?php if ($typeLabel !== ''): ?><?= e($typeLabel) ?> · <?php endif; ?>
        <?= e(date('d/m/Y', strtotime((string) ($doc['doc_date'] ?? '')) ?: time())) ?>
        · <?= e($status) ?>
      </p>
    </div>
    <div class="row-actions">
      <a class="btn btn-ghost" href="<?= e($basePath . '/' . (int) $doc['id'] . '?stampa=1') ?>" data-print-sheet><?= icon('print', 'btn-icon') ?> Stampa</a>
      <button class="btn btn-ghost" type="button" data-email-doc data-email-action="<?= e($basePath . '/' . (int) $doc['id'] . '/email') ?>"><?= icon('mail', 'btn-icon') ?> Email</button>
      <?php if ($canEdit): ?>
        <a class="btn btn-primary" href="<?= e($basePath . '/' . (int) $doc['id'] . '/modifica') ?>"><?= icon('pencil', 'btn-icon') ?> Modifica</a>
      <?php endif; ?>
    </div>
  </div>

  <div class="grid-2" style="margin-top:12px">
    <div>
      <p class="muted" style="margin:0 0 4px">Cliente</p>
      <strong><?= e((string) ($doc['customer_name'] ?: '—')) ?></strong>
      <?php if (trim((string) ($doc['customer_vat'] ?? '')) !== ''): ?>
        <p class="muted" style="margin:4px 0 0"><?= e((string) $doc['customer_vat']) ?></p>
      <?php endif; ?>
      <?php if (trim((string) ($doc['customer_address'] ?? '')) !== ''): ?>
        <p style="margin:4px 0 0"><?= e((string) $doc['customer_address']) ?></p>
      <?php endif; ?>
    </div>
    <div class="commercial-totals">
      <div><span>Totale</span><strong><?= e(money($totals['net'], $currency)) ?></strong></div>
      <div><span>IVA</span><strong><?= e(money($totals['vat'], $currency)) ?></strong></div>
      <div><span>Totale ivato</span><strong><?= e(money($totals['gross'], $currency)) ?></strong></div>
    </div>
  </div>

  <div class="table-wrap" style="margin-top:18px">
    <table class="table">
      <thead>
        <tr>
          <th>Descrizione</th>
          <th>U.M.</th>
          <th>Q.tà</th>
          <th>Prezzo</th>
          <th>IVA %</th>
          <th>Totale</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($lines as $row): ?>
          <tr>
            <td><?= e((string) ($row['description'] ?? '')) ?></td>
            <td><?= e(\App\Models\CommercialDoc::normalizeUnit((string) ($row['unit'] ?? 'Pz'))) ?></td>
            <td><?= e(format_amount_it((float) ($row['qty'] ?? 0))) ?></td>
            <td><?= e(money((float) ($row['price'] ?? 0), $currency)) ?></td>
            <td><?= e(format_amount_it((float) ($row['vat'] ?? 0))) ?></td>
            <td><?= e(money(\App\Models\CommercialDoc::lineNet($row), $currency)) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?php if (trim((string) ($doc['notes'] ?? '')) !== ''): ?>
    <div style="margin-top:16px">
      <p class="muted" style="margin:0 0 4px">Note</p>
      <p style="margin:0; white-space:pre-wrap"><?= e((string) $doc['notes']) ?></p>
    </div>
  <?php endif; ?>
</section>
<template id="tpl-email-doc-csrf"><?= csrf_field() ?></template>
