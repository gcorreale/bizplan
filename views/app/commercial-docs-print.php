<?php
$kind = (string) ($kind ?? 'quote');
$items = is_array($items ?? null) ? $items : [];
$q = trim((string) ($q ?? ''));
$statusFilter = (string) ($statusFilter ?? '');
$invoiceTypeFilter = (string) ($invoiceTypeFilter ?? '');
$from = (string) ($from ?? '');
$to = (string) ($to ?? '');
$kindLabel = \App\Models\CommercialDoc::KINDS[$kind] ?? 'Documenti';
$printHeading = $kindLabel . ' filtrati';
$bits = [];
if ($q !== '') {
    $bits[] = 'Cerca: ' . $q;
}
if ($invoiceTypeFilter !== '' && isset(\App\Models\CommercialDoc::INVOICE_TYPES[$invoiceTypeFilter])) {
    $bits[] = 'Tipo: ' . \App\Models\CommercialDoc::INVOICE_TYPES[$invoiceTypeFilter];
}
if ($statusFilter !== '') {
    $bits[] = 'Stato: ' . $statusFilter;
}
if ($from !== '') {
    $bits[] = 'Dal ' . date('d/m/Y', strtotime($from) ?: time());
}
if ($to !== '') {
    $bits[] = 'Al ' . date('d/m/Y', strtotime($to) ?: time());
}
$printMeta = $bits !== [] ? implode(' · ', $bits) : 'Tutti i documenti';
$statuses = ['bozza' => 'Bozza', 'inviato' => 'Inviato', 'confermato' => 'Confermato', 'pagato' => 'Pagato', 'annullato' => 'Annullato'];
require dirname(__DIR__) . '/partials/print-document-start.php';
?>
<section class="print-section">
  <h2>Elenco (<?= count($items) ?>)</h2>
  <table class="print-table">
    <thead>
      <tr>
        <th>Numero</th>
        <th>Data</th>
        <th>Cliente</th>
        <th>Stato</th>
        <th>Totale ivato</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($items === []): ?>
        <tr><td colspan="5">Nessun documento.</td></tr>
      <?php else: ?>
        <?php foreach ($items as $row): ?>
          <?php
            $lines = \App\Models\CommercialDoc::decodeLines($row['lines_json'] ?? '[]');
            $totals = \App\Models\CommercialDoc::totals($lines);
            $number = trim((string) ($row['number'] ?? '')) !== '' ? (string) $row['number'] : ('#' . (int) $row['id']);
          ?>
          <tr>
            <td><?= e($number) ?><?php if ($kind === 'invoice'): ?> (<?= e(\App\Models\CommercialDoc::invoiceTypeLabel($row + ['kind' => 'invoice'])) ?>)<?php endif; ?></td>
            <td><?= e(date('d/m/Y', strtotime((string) $row['doc_date']) ?: time())) ?></td>
            <td><?= e((string) ($row['customer_name'] ?: '—')) ?></td>
            <td><?= e($statuses[(string) ($row['status'] ?? '')] ?? (string) ($row['status'] ?? '')) ?></td>
            <td><?= e(money($totals['gross'], (string) ($row['currency'] ?? 'EUR'))) ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>
</section>
<?php require dirname(__DIR__) . '/partials/print-document-end.php'; ?>
