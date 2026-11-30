<?php
$items = is_array($items ?? null) ? $items : [];
$today = $today ?? date('Y-m-d');
$currentUserId = (int) ($currentUserId ?? 0);
$showMonthTotal = !empty($showMonthTotal);
$month = (string) ($month ?? date('Y-m'));
$monthTotal = is_array($monthTotal ?? null) ? $monthTotal : ['total' => 0.0, 'count' => 0, 'with_amount' => 0];
$statusFilter = (string) ($statusFilter ?? 'aperte');
$scopeLabel = (string) ($scopeLabel ?? 'Tutta l\'azienda');
$shared = is_array($shared ?? null) ? $shared : [];
$recipientFilter = (string) ($recipientFilter ?? '');
$payerFilter = (string) ($payerFilter ?? '');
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
$site = (string) (($settings['site_name'] ?? null) ?: 'BizPlan');
?>
<!DOCTYPE html>
<html lang="it">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title ?? 'Stampa scadenze') ?></title>
  <style>
    :root { color-scheme: light; }
    body { font-family: Georgia, "Times New Roman", serif; color: #111; margin: 24px; }
    h1 { font-size: 1.4rem; margin: 0 0 6px; }
    .meta { color: #444; font-size: 0.92rem; margin: 0 0 18px; }
    table { width: 100%; border-collapse: collapse; font-size: 0.92rem; }
    th, td { border-bottom: 1px solid #ccc; padding: 8px 6px; text-align: left; vertical-align: top; }
    th { font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.04em; color: #555; }
    td.num, th.num { text-align: right; white-space: nowrap; }
    tfoot td { font-weight: 700; border-top: 2px solid #222; }
    .actions { margin: 0 0 16px; }
    .actions button { font: inherit; padding: 8px 14px; cursor: pointer; }
    @media print {
      .actions { display: none !important; }
      body { margin: 0; }
    }
  </style>
</head>
<body>
  <div class="actions">
    <button type="button" onclick="window.print()">Stampa</button>
    <button type="button" onclick="window.close()">Chiudi</button>
  </div>
  <h1>Riepilogo scadenze — <?= e($site) ?></h1>
  <p class="meta">
    <?= e($scopeLabel) ?>
    · Stato: <?= e($statusLabels[$statusFilter] ?? $statusFilter) ?>
    <?php if ($showMonthTotal): ?> · Mese: <?= e($monthLabel) ?><?php endif; ?>
    <?php if ($recipientFilter !== ''): ?> · Destinatario: <?= e($recipientFilter) ?><?php endif; ?>
    <?php if ($payerFilter !== ''): ?> · Chi paga: <?= e($payerFilter) ?><?php endif; ?>
    · Stampato il <?= e(date('d/m/Y H:i')) ?>
  </p>
  <?php if ($items === []): ?>
    <p>Nessuna scadenza con i filtri scelti.</p>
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
  <script>window.addEventListener('load', () => { window.print(); });</script>
</body>
</html>
