<?php
use App\Models\HouseholdPerson;
use App\Models\WorkShift;

$people = is_array($people ?? null) ? $people : [];
$shiftWeek = is_array($shiftWeek ?? null) ? $shiftWeek : WorkShift::weekMeta(date('Y-m-d'));
$shiftGrid = is_array($shiftGrid ?? null) ? $shiftGrid : [];
$weekStart = (string) ($shiftWeek['start'] ?? date('Y-m-d'));
$weekEnd = (string) ($shiftWeek['end'] ?? $weekStart);
$fmtHours = static function (float $h): string {
    return $h > 0 ? number_format($h, 2, ',', '') : '—';
};
$startLabel = (new DateTimeImmutable($weekStart))->format('d/m/Y');
$endLabel = (new DateTimeImmutable($weekEnd))->format('d/m/Y');
$printHeading = 'Turni · Griglia settimanale';
$printMeta = 'Settimana ' . e($startLabel) . ' – ' . e($endLabel)
    . ' · Stampato il ' . e(date('d/m/Y H:i'));
require dirname(__DIR__) . '/partials/print-document-start.php';
?>
<?php if ($people === []): ?>
  <p class="empty">Nessun componente attivo da stampare.</p>
<?php else: ?>
  <table>
    <thead>
      <tr>
        <th>Dipendente</th>
        <?php foreach ($shiftWeek['labels'] as $i => $dayLabel):
          $d = (string) ($shiftWeek['dates'][$i] ?? '');
          $dayNum = $d !== '' ? (new DateTimeImmutable($d))->format('d/m') : '';
        ?>
          <th><?= e((string) $dayLabel) ?><br><span class="muted"><?= e($dayNum) ?></span></th>
        <?php endforeach; ?>
        <th>Totali</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($people as $person):
        $pid = (int) $person['id'];
        $rowTotal = 0.0;
      ?>
        <tr>
          <td><?= e(HouseholdPerson::displayName($person)) ?></td>
          <?php foreach ($shiftWeek['dates'] as $date):
            $cell = $shiftGrid[$pid][$date] ?? null;
            $startVal = is_array($cell) ? substr((string) ($cell['start_time'] ?? ''), 0, 5) : '';
            $endVal = is_array($cell) ? substr((string) ($cell['end_time'] ?? ''), 0, 5) : '';
            $hrs = ($startVal !== '' && $endVal !== '') ? WorkShift::hoursBetween($startVal, $endVal) : 0.0;
            $rowTotal += $hrs;
            $cellText = $hrs > 0 ? ($startVal . '–' . $endVal . ' (' . $fmtHours($hrs) . ')') : '—';
          ?>
            <td><?= e($cellText) ?></td>
          <?php endforeach; ?>
          <td><strong><?= e($fmtHours($rowTotal)) ?></strong></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
<?php require dirname(__DIR__) . '/partials/print-document-end.php'; ?>
