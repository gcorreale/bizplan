<?php
use App\Models\HouseholdPerson;
use App\Models\WorkShift;

$colleagueDays = is_array($colleagueDays ?? null) ? $colleagueDays : [];
$colleague = is_array($colleague ?? null) ? $colleague : null;
$shiftMonth = (string) ($shiftMonth ?? date('Y-m'));
$colleagueTitle = trim((string) ($colleagueTitle ?? ''));
if ($colleagueTitle === '') {
    $colleagueTitle = WorkShift::italianMonthTitle($shiftMonth);
    if ($colleague !== null) {
        $roleCode = trim((string) ($colleague['role_code'] ?? ''));
        $colleagueTitle .= ($roleCode !== '' ? ' ' . $roleCode : '')
            . ' ' . HouseholdPerson::displayName($colleague);
    }
}
$printHeading = $colleagueTitle;
$printMeta = 'Turni per collega · Stampato il ' . e(date('d/m/Y H:i'));
require dirname(__DIR__) . '/partials/print-document-start.php';
?>
<?php if ($colleagueDays === []): ?>
  <p class="empty">Nessun giorno lavorativo in questo mese.</p>
<?php else: ?>
  <table>
    <thead>
      <tr>
        <th>Data</th>
        <th>Ore presenza</th>
        <th>Descrizione</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($colleagueDays as $day): ?>
        <tr>
          <td><?= e((string) ($day['date_label'] ?? '')) ?> <?= e((string) ($day['weekday'] ?? '')) ?></td>
          <td><?= e((string) ($day['hours_label'] ?? 'ASSENTE')) ?></td>
          <td><?= e((string) ($day['description'] ?? '')) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
<?php require dirname(__DIR__) . '/partials/print-document-end.php'; ?>
