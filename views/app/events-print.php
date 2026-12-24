<?php
$items = is_array($items ?? null) ? $items : [];
$year = (int) ($year ?? date('Y'));
$month = (int) ($month ?? date('n'));
$day = (int) ($day ?? 0);
$tipo = (string) ($tipo ?? 'tutti');
$costCenterFilter = trim((string) ($costCenterFilter ?? ''));
$q = trim((string) ($q ?? ''));
$dateFrom = (string) ($dateFrom ?? '');
$dateTo = (string) ($dateTo ?? '');
$scopeLabel = (string) ($scopeLabel ?? 'Solo i tuoi appuntamenti');
$monthNames = month_names_it();
$monthLabel = ucfirst(trim(($monthNames[$month] ?? '') . ' ' . $year));
$tipoLabels = [
    'tutti' => 'Eventi e scadenze',
    'eventi' => 'Solo eventi',
    'scadenze' => 'Solo scadenze',
];
$periodo = (string) ($periodo ?? '');
$printHeading = $periodo === 'tutti' ? 'Calendario — Tutti i periodi' : 'Calendario — ' . $monthLabel;
$metaBits = [
    e($scopeLabel),
    'Tipo: ' . e($tipoLabels[$tipo] ?? $tipo),
];
if ($costCenterFilter !== '') {
    $metaBits[] = 'Centro di costo: ' . e($costCenterFilter);
}
if ($day > 0) {
    $metaBits[] = 'Giorno: ' . sprintf('%02d/%02d/%04d', $day, $month, $year);
}
if ($dateFrom !== '' || $dateTo !== '') {
    $fromLabel = $dateFrom !== '' ? date('d/m/Y', strtotime($dateFrom) ?: time()) : '…';
    $toLabel = $dateTo !== '' ? date('d/m/Y', strtotime($dateTo) ?: time()) : '…';
    $metaBits[] = 'Dal ' . e($fromLabel) . ' al ' . e($toLabel);
}
if ($q !== '') {
    $metaBits[] = 'Cerca: ' . e($q);
}
$metaBits[] = count($items) . ' voc' . (count($items) === 1 ? 'e' : 'i');
$metaBits[] = 'Stampato il ' . e(date('d/m/Y H:i'));
$printMeta = implode(' · ', $metaBits);
require dirname(__DIR__) . '/partials/print-document-start.php';
?>
  <?php if ($items === []): ?>
    <p class="empty">Nessun avvenimento o scadenza con i filtri scelti.</p>
  <?php else: ?>
    <table>
      <thead>
        <tr>
          <th>Data</th>
          <th>Tipo</th>
          <th>Titolo</th>
          <th>Dettaglio</th>
          <th>Chi</th>
          <th class="num">Importo</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($items as $row):
          $kind = (string) ($row['_kind'] ?? 'event');
          if ($kind === 'deadline') {
              $occ = deadline_occurrence_day($row);
              $when = date('d/m/Y', strtotime($occ !== '' ? $occ : (string) ($row['due_on'] ?? '')) ?: time());
              $detailBits = array_filter([
                  trim((string) ($row['recipient'] ?? '')),
                  trim((string) ($row['cost_center'] ?? '')),
              ]);
              $amountVal = ($row['amount'] !== null && $row['amount'] !== '') ? (float) $row['amount'] : null;
          } else {
              $start = (string) ($row['start_at'] ?? '');
              $occ = event_occurrence_day($row);
              $startDay = substr($start, 0, 10);
              if ($occ !== '' && $occ !== $startDay) {
                  $when = date('d/m/Y', strtotime($occ) ?: time()) . ' (ricorda)';
              } else {
                  $when = (int) ($row['all_day'] ?? 0) === 1
                      ? date('d/m/Y', strtotime($start) ?: time()) . ' (tutto il giorno)'
                      : date('d/m/Y H:i', strtotime($start) ?: time());
              }
              $detailBits = array_filter([
                  trim((string) ($row['location'] ?? '')),
                  trim((string) ($row['cost_center'] ?? '')),
              ]);
              $amountVal = null;
          }
        ?>
          <tr>
            <td><?= e($when) ?></td>
            <td><?= $kind === 'deadline' ? 'Scadenza' : 'Evento' ?></td>
            <td><?= e((string) ($row['title'] ?? '')) ?></td>
            <td><?= e($detailBits !== [] ? implode(' · ', $detailBits) : '—') ?></td>
            <td><?= e(trim((string) ($row['owner_name'] ?? '')) !== '' ? (string) $row['owner_name'] : '—') ?></td>
            <td class="num"><?= $amountVal !== null ? e(money($amountVal)) : '—' ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
<?php require dirname(__DIR__) . '/partials/print-document-end.php'; ?>
