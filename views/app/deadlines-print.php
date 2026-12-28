<?php
$items = is_array($items ?? null) ? $items : [];
$today = $today ?? date('Y-m-d');
$currentUserId = (int) ($currentUserId ?? 0);
$showMonthTotal = !empty($showMonthTotal);
$month = (string) ($month ?? date('Y-m'));
$statusFilter = (string) ($statusFilter ?? 'aperte');
$scopeLabel = (string) ($scopeLabel ?? 'Tutta l\'azienda');
$shared = is_array($shared ?? null) ? $shared : [];
$titleFilter = (string) ($titleFilter ?? '');
$dateFrom = (string) ($dateFrom ?? '');
$dateTo = (string) ($dateTo ?? '');
$recipientFilter = (string) ($recipientFilter ?? '');
$recipientTypeFilter = (string) ($recipientTypeFilter ?? '');
$costCenterFilter = $costCenterFilter ?? [];
$costCenterFilter = array_values(array_filter(
    array_map(static fn ($name): string => trim((string) $name), is_array($costCenterFilter) ? $costCenterFilter : [$costCenterFilter]),
    static fn (string $name): bool => $name !== ''
));
$payerFilter = (string) ($payerFilter ?? '');
$amountFilter = (string) ($amountFilter ?? '');
$statusLabels = [
    'aperte' => 'Da fare',
    'completate' => 'Completate',
    'disattivate' => 'Disattivate',
    'tutte' => 'Tutte',
];
$monthNames = month_names_it();
[$my, $mm] = array_map('intval', explode('-', $month . '-01'));
$monthLabel = ($monthNames[$mm] ?? $month) . ' ' . $my;
$sum = 0.0;
$withAmount = 0;
foreach ($items as $row) {
    if ($row['amount'] !== null && $row['amount'] !== '') {
        $sum += (float) $row['amount'];
        $withAmount++;
    }
}
$printHeading = 'Riepilogo scadenze';
$metaBits = [
    e($scopeLabel),
    'Stato: ' . e($statusLabels[$statusFilter] ?? $statusFilter),
];
if ($showMonthTotal) {
    $metaBits[] = 'Mese: ' . e($monthLabel);
}
if ($dateFrom !== '' || $dateTo !== '') {
    $fromLabel = $dateFrom !== '' ? date('d/m/Y', strtotime($dateFrom) ?: time()) : '…';
    $toLabel = $dateTo !== '' ? date('d/m/Y', strtotime($dateTo) ?: time()) : '…';
    $metaBits[] = 'Dal ' . e($fromLabel) . ' al ' . e($toLabel);
}
if ($titleFilter !== '') {
    $metaBits[] = 'Titolo: ' . e($titleFilter);
}
if ($recipientFilter !== '') {
    $metaBits[] = 'Destinatario: ' . e($recipientFilter);
}
$recipientTypeLabel = deadline_recipient_type_label($recipientTypeFilter);
if ($recipientTypeLabel !== '') {
    $metaBits[] = 'Tipo destinatario: ' . e($recipientTypeLabel);
}
if ($costCenterFilter !== []) {
    $metaBits[] = (count($costCenterFilter) === 1 ? 'Centro di costo: ' : 'Centri di costo: ') . e(implode(', ', $costCenterFilter));
}
if ($payerFilter !== '') {
    $metaBits[] = 'Chi paga: ' . e($payerFilter);
}
if ($amountFilter !== '') {
    $metaBits[] = 'Importo: ' . e($amountFilter);
}
$metaBits[] = count($items) . ' risultat' . (count($items) === 1 ? 'o' : 'i');
$metaBits[] = 'Stampato il ' . e(date('d/m/Y H:i'));
$printMeta = implode(' · ', $metaBits);
require dirname(__DIR__) . '/partials/print-document-start.php';
?>
  <?php if ($items === []): ?>
    <p class="empty">Nessuna scadenza con i filtri scelti.</p>
  <?php else: ?>
    <table>
      <thead>
        <tr>
          <th>Data</th>
          <th>Titolo</th>
          <th>Destinatario</th>
          <th>Centro di costo</th>
          <th>Chi paga</th>
          <th class="num">Importo</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($items as $row):
          $amountVal = ($row['amount'] !== null && $row['amount'] !== '') ? (float) $row['amount'] : null;
          $payerLabel = deadline_payer_label($row, $currentUserId, $shared);
        ?>
          <tr>
            <td><?= e(date('d/m/Y', strtotime((string) $row['due_on']) ?: time())) ?></td>
            <td>
              <?= e((string) $row['title']) ?>
              <?php if ((int) ($row['is_completed'] ?? 0) === 1): ?> <em>(completata)</em><?php endif; ?>
            </td>
            <td><?= e(trim((string) ($row['recipient'] ?? '')) !== '' ? (string) $row['recipient'] : '—') ?></td>
            <td><?= e(trim((string) ($row['cost_center'] ?? '')) !== '' ? (string) $row['cost_center'] : '—') ?></td>
            <td><?= e($payerLabel !== '' ? $payerLabel : '—') ?></td>
            <td class="num"><?= $amountVal !== null ? e(money($amountVal)) : '—' ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr>
          <td colspan="5">Totale<?= $withAmount !== count($items) ? ' (' . $withAmount . ' con importo su ' . count($items) . ')' : '' ?></td>
          <td class="num"><?= e(money($sum)) ?></td>
        </tr>
      </tfoot>
    </table>
  <?php endif; ?>
<?php require dirname(__DIR__) . '/partials/print-document-end.php'; ?>
