<?php
$items = is_array($items ?? null) ? $items : [];
$filters = is_array($filters ?? null) ? $filters : [];
$piggyEnabled = !empty($piggyEnabled);
$shared = is_array($shared ?? null) ? $shared : [];
$today = (string) ($today ?? date('Y-m-d'));
$type = (string) ($filters['type'] ?? '');
$when = (string) ($filters['when'] ?? '');
$from = (string) ($filters['from'] ?? '');
$to = (string) ($filters['to'] ?? '');
$q = trim((string) ($filters['q'] ?? ''));
$category = trim((string) ($filters['category'] ?? ''));
$userId = (int) ($filters['user_id'] ?? 0);
$typeLabels = [
    '' => 'Tutti i tipi',
    'income' => 'Entrate',
    'expense' => 'Uscite',
    'transfer' => 'Trasferimenti',
    'savings' => 'Inserisci in salvadanaio',
    'withdrawal' => 'Prelievo da salvadanaio',
];
$whenLabels = [
    '' => 'Tutte le date',
    'avvenuti' => 'Già avvenuti',
    'previsti' => 'Previsti',
];
$who = 'Tutti';
if ($userId > 0) {
    $who = 'Componente #' . $userId;
    foreach ($shared as $person) {
        if ((int) ($person['id'] ?? 0) === $userId) {
            $who = (string) $person['name'];
            break;
        }
    }
}
$sumIncome = 0.0;
$sumExpense = 0.0;
$sumTransfer = 0.0;
$sumPiggy = 0.0;
foreach ($items as $tx) {
    $amount = (float) ($tx['amount'] ?? 0);
    $txType = (string) ($tx['type'] ?? '');
    if ($txType === 'income') {
        $sumIncome += $amount;
    } elseif ($txType === 'expense') {
        $sumExpense += $amount;
    } elseif ($txType === 'transfer') {
        $sumTransfer += $amount;
    } elseif ($txType === 'savings') {
        $sumPiggy += $amount;
    } elseif ($txType === 'withdrawal') {
        $sumPiggy -= $amount;
    }
}
$printHeading = 'Prima nota filtrata';
$metaBits = [
    e($typeLabels[$type] ?? $type),
    e($whenLabels[$when] ?? $when),
    'Chi: ' . e($who),
];
if ($from !== '') {
    $metaBits[] = 'Dal ' . e(date('d/m/Y', strtotime($from) ?: time()));
}
if ($to !== '') {
    $metaBits[] = 'Al ' . e(date('d/m/Y', strtotime($to) ?: time()));
}
if ($category !== '') {
    $metaBits[] = 'Categoria: ' . e($category);
}
if ($q !== '') {
    $metaBits[] = 'Cerca: ' . e($q);
}
$metaBits[] = count($items) . ' moviment' . (count($items) === 1 ? 'o' : 'i');
$metaBits[] = 'Stampato il ' . e(date('d/m/Y H:i'));
$printMeta = implode(' · ', $metaBits);
require dirname(__DIR__) . '/partials/print-document-start.php';
?>
  <?php if ($items === []): ?>
    <p class="empty">Nessun movimento con i filtri scelti.</p>
  <?php else: ?>
    <table>
      <thead>
        <tr>
          <th>Data</th>
          <th>Tipo</th>
          <th>Descrizione</th>
          <th>Categoria</th>
          <th>Chi</th>
          <th>Conto</th>
          <th class="num">Importo</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($items as $tx):
          $occurred = (string) ($tx['occurred_on'] ?? '');
          $planned = $occurred > $today;
        ?>
          <tr>
            <td>
              <?= e(date('d/m/Y', strtotime($occurred) ?: time())) ?>
              <?php if ($planned): ?> <em>(prevista)</em><?php endif; ?>
            </td>
            <td><?= e(movement_label((string) ($tx['type'] ?? ''))) ?></td>
            <td><?= e((string) ($tx['description'] ?? '')) ?></td>
            <td><?= e(trim((string) ($tx['category_name'] ?? '')) !== '' ? (string) $tx['category_name'] : '—') ?></td>
            <td><?= e(trim((string) ($tx['owner_name'] ?? '')) !== '' ? (string) $tx['owner_name'] : '—') ?></td>
            <td><?= e(movement_place($tx)) ?></td>
            <td class="num"><?= e(money((float) ($tx['amount'] ?? 0))) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr>
          <td colspan="6">
            Totali filtrati:
            entrate <?= e(money($sumIncome)) ?>
            · uscite <?= e(money($sumExpense)) ?>
            · trasferimenti <?= e(money($sumTransfer)) ?>
            <?php if ($piggyEnabled): ?> · salvadanaio <?= e(money($sumPiggy)) ?><?php endif; ?>
          </td>
          <td class="num"><?= count($items) ?></td>
        </tr>
      </tfoot>
    </table>
  <?php endif; ?>
<?php require dirname(__DIR__) . '/partials/print-document-end.php'; ?>
