<?php
$report = is_array($report ?? null) ? $report : [];
$lines = is_array($lines ?? null) ? $lines : [];
$personnel = $lines['personnel'] ?? [];
$equipment = $lines['equipment'] ?? [];
$materials = $lines['materials'] ?? [];
$subcontractors = $lines['subcontractors'] ?? [];
$duration = \App\Models\WorkReport::formatDuration((int) ($report['duration_minutes'] ?? 0));
$dateLabel = (string) ($report['report_date'] ?? '');
try {
    $dateLabel = (new DateTimeImmutable((string) $report['report_date']))->format('d/m/Y');
} catch (Throwable) {
}
$printHeading = 'Rapportino di lavoro — ' . $dateLabel;
$metaBits = [];
if ($duration !== '') {
    $metaBits[] = 'Durata: ' . e($duration);
}
if (trim((string) ($report['job_number'] ?? '')) !== '') {
    $metaBits[] = 'Commessa: ' . e((string) $report['job_number']);
}
if (trim((string) ($report['client_name'] ?? '')) !== '') {
    $metaBits[] = 'Cliente: ' . e((string) $report['client_name']);
}
if (trim((string) ($report['owner_name'] ?? '')) !== '') {
    $metaBits[] = 'Autore: ' . e((string) $report['owner_name']);
}
$metaBits[] = 'Stampato il ' . e(date('d/m/Y H:i'));
$printMeta = implode(' · ', $metaBits);
require dirname(__DIR__) . '/partials/print-document-start.php';
?>
  <dl class="print-dl">
    <?php if (trim((string) ($report['weather'] ?? '')) !== ''): ?>
      <div><dt>Meteo</dt><dd><?= e((string) $report['weather']) ?></dd></div>
    <?php endif; ?>
    <?php if (trim((string) ($report['supervisor_name'] ?? '')) !== ''): ?>
      <div><dt>Responsabile</dt><dd><?= e((string) $report['supervisor_name']) ?></dd></div>
    <?php endif; ?>
    <?php if (trim((string) ($report['site_description'] ?? '')) !== ''): ?>
      <div><dt>Cantiere</dt><dd><?= nl2br(e((string) $report['site_description'])) ?></dd></div>
    <?php endif; ?>
    <?php if (trim((string) ($report['work_description'] ?? '')) !== ''): ?>
      <div><dt>Lavori eseguiti</dt><dd><?= nl2br(e((string) $report['work_description'])) ?></dd></div>
    <?php endif; ?>
    <?php if (trim((string) ($report['notes'] ?? '')) !== ''): ?>
      <div><dt>Note</dt><dd><?= nl2br(e((string) $report['notes'])) ?></dd></div>
    <?php endif; ?>
  </dl>

  <?php if ($personnel !== []): ?>
    <h2 class="print-h2">Personale presente</h2>
    <table>
      <thead><tr><th>Qualifica</th><th class="num">N°</th><th class="num">Ore</th></tr></thead>
      <tbody>
        <?php foreach ($personnel as $row): ?>
          <tr>
            <td><?= e((string) ($row['role'] ?? '')) ?></td>
            <td class="num"><?= e((string) ($row['count'] ?? '')) ?></td>
            <td class="num"><?= e((string) ($row['hours'] ?? '')) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>

  <?php if ($equipment !== []): ?>
    <h2 class="print-h2">Mezzi d'opera</h2>
    <table>
      <thead><tr><th>Mezzo</th><th class="num">N°</th><th class="num">Ore</th></tr></thead>
      <tbody>
        <?php foreach ($equipment as $row): ?>
          <tr>
            <td><?= e((string) ($row['label'] ?? '')) ?></td>
            <td class="num"><?= e((string) ($row['count'] ?? '')) ?></td>
            <td class="num"><?= e((string) ($row['hours'] ?? '')) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>

  <?php if ($materials !== []): ?>
    <h2 class="print-h2">Materiali</h2>
    <table>
      <thead>
        <tr>
          <th>N° bolla</th><th>Descrizione</th><th>U.M.</th><th>Quantità</th><th>Provenienza</th><th>A mezzo</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($materials as $row): ?>
          <tr>
            <td><?= e((string) ($row['delivery_note'] ?? '')) ?></td>
            <td><?= e((string) ($row['description'] ?? '')) ?></td>
            <td><?= e((string) ($row['unit'] ?? '')) ?></td>
            <td><?= e((string) ($row['quantity'] ?? '')) ?></td>
            <td><?= e((string) ($row['origin'] ?? '')) ?></td>
            <td><?= e((string) ($row['via'] ?? '')) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>

  <?php if ($subcontractors !== []): ?>
    <h2 class="print-h2">Subappalti</h2>
    <table>
      <thead><tr><th>Descrizione</th><th class="num">N°</th><th class="num">Ore</th></tr></thead>
      <tbody>
        <?php foreach ($subcontractors as $row): ?>
          <tr>
            <td><?= e((string) ($row['label'] ?? '')) ?></td>
            <td class="num"><?= e((string) ($row['count'] ?? '')) ?></td>
            <td class="num"><?= e((string) ($row['hours'] ?? '')) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>

  <style>
    .print-dl { display: grid; gap: 10px; margin: 0 0 18px; }
    .print-dl div { display: grid; gap: 2px; }
    .print-dl dt { font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.04em; color: #5C6B63; font-weight: 700; }
    .print-dl dd { margin: 0; }
    .print-h2 { font-size: 1rem; margin: 18px 0 8px; }
  </style>
<?php require dirname(__DIR__) . '/partials/print-document-end.php'; ?>
