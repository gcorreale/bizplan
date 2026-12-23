<?php
$kind = (string) ($kind ?? 'quote');
$doc = is_array($doc ?? null) ? $doc : [];
$lines = is_array($lines ?? null) ? $lines : [];
$totals = \App\Models\CommercialDoc::totals($lines);
$currency = (string) ($doc['currency'] ?? 'EUR');
$number = trim((string) ($doc['number'] ?? '')) !== '' ? (string) $doc['number'] : ('#' . (int) ($doc['id'] ?? 0));
$typeLabel = \App\Models\CommercialDoc::invoiceTypeLabel($doc + ['kind' => $kind]);
$kindLabel = \App\Models\CommercialDoc::KINDS[$kind] ?? 'Documento';
$printHeading = $kindLabel . ' ' . $number;
$printMeta = trim(($typeLabel !== '' ? $typeLabel . ' · ' : '') . date('d/m/Y', strtotime((string) ($doc['doc_date'] ?? '')) ?: time()));
require dirname(__DIR__) . '/partials/print-document-start.php';
?>
<section class="print-section">
  <h2>Cliente</h2>
  <div class="print-kv">
    <div><span>Nome</span><strong><?= e((string) ($doc['customer_name'] ?: '—')) ?></strong></div>
    <div><span>P. IVA / CF</span><strong><?= e((string) ($doc['customer_vat'] ?: '—')) ?></strong></div>
    <div><span>Indirizzo</span><strong><?= e((string) ($doc['customer_address'] ?: '—')) ?></strong></div>
    <div><span>Stato</span><strong><?= e((string) ($doc['status'] ?: '—')) ?></strong></div>
  </div>
</section>
<section class="print-section">
  <h2>Righe</h2>
  <table class="print-table">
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
</section>
<section class="print-section">
  <h2>Totali</h2>
  <div class="print-kv">
    <div><span>Totale</span><strong><?= e(money($totals['net'], $currency)) ?></strong></div>
    <div><span>IVA</span><strong><?= e(money($totals['vat'], $currency)) ?></strong></div>
    <div><span>Totale ivato</span><strong><?= e(money($totals['gross'], $currency)) ?></strong></div>
  </div>
</section>
<?php
$notesText = trim((string) ($doc['notes'] ?? ''));
$showNotes = $notesText !== '' && ($kind !== 'invoice' || \App\Models\CommercialDoc::notesVisibleInPrint($doc));
?>
<?php if ($showNotes): ?>
<section class="print-section">
  <h2>Note</h2>
  <p class="print-notes"><?= e((string) $doc['notes']) ?></p>
</section>
<?php endif; ?>
<?php require dirname(__DIR__) . '/partials/print-document-end.php'; ?>
