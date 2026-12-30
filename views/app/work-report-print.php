<?php
$report = is_array($report ?? null) ? $report : [];
$lines = is_array($lines ?? null) ? $lines : [];
$personnel = $lines['personnel'] ?? [];
$equipment = $lines['equipment'] ?? [];
$materials = $lines['materials'] ?? [];
$subcontractors = $lines['subcontractors'] ?? [];
$attachments = is_array($attachments ?? null) ? $attachments : [];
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

$cell = static function (?string $value): string {
    $value = trim((string) $value);

    return $value !== '' ? e($value) : '—';
};
$pairs = [
    ['Data', $dateLabel, 'Durata', $duration !== '' ? $duration : '—'],
    ['Cliente', (string) ($report['client_name'] ?? ''), 'Commessa', (string) ($report['job_number'] ?? '')],
    ['Autore', (string) ($report['owner_name'] ?? ''), 'Responsabile', (string) ($report['supervisor_name'] ?? '')],
];
if (trim((string) ($report['weather'] ?? '')) !== '') {
    $pairs[] = ['Meteo', (string) $report['weather'], null, null];
}
$longFields = [
    ['Cantiere', (string) ($report['site_description'] ?? '')],
    ['Lavori eseguiti', (string) ($report['work_description'] ?? '')],
    ['Note', (string) ($report['notes'] ?? '')],
];
$longFields = array_values(array_filter(
    $longFields,
    static fn (array $row): bool => trim($row[1]) !== ''
));

require dirname(__DIR__) . '/partials/print-document-start.php';
?>
  <section class="print-section">
    <h2 class="print-section-title">Dati principali</h2>
    <table class="print-kv">
      <tbody>
        <?php foreach ($pairs as [$l1, $v1, $l2, $v2]): ?>
          <?php if ($l2 === null): ?>
            <tr class="full">
              <th><?= e($l1) ?></th>
              <td colspan="3"><?= $cell($v1) ?></td>
            </tr>
          <?php else: ?>
            <tr>
              <th><?= e($l1) ?></th>
              <td><?= $cell($v1) ?></td>
              <th><?= e((string) $l2) ?></th>
              <td><?= $cell($v2) ?></td>
            </tr>
          <?php endif; ?>
        <?php endforeach; ?>
      </tbody>
    </table>
  </section>

  <?php if ($longFields !== []): ?>
    <section class="print-section">
      <h2 class="print-section-title">Descrizione</h2>
      <table class="print-kv">
        <tbody>
          <?php foreach ($longFields as [$label, $value]): ?>
            <tr class="full">
              <th><?= e($label) ?></th>
              <td colspan="3"><?= nl2br(e($value)) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>
  <?php endif; ?>

  <?php if ($personnel !== []): ?>
    <section class="print-section">
      <h2 class="print-section-title">Personale presente</h2>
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
    </section>
  <?php endif; ?>

  <?php if ($equipment !== []): ?>
    <section class="print-section">
      <h2 class="print-section-title">Mezzi d'opera</h2>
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
    </section>
  <?php endif; ?>

  <?php if ($materials !== []): ?>
    <section class="print-section">
      <h2 class="print-section-title">Materiali</h2>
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
    </section>
  <?php endif; ?>

  <?php if ($subcontractors !== []): ?>
    <section class="print-section">
      <h2 class="print-section-title">Subappalti</h2>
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
    </section>
  <?php endif; ?>
  <?php if ($attachments !== []): ?>
    <section class="print-section">
      <h2 class="print-section-title">Allegati</h2>
      <ul class="print-attachments">
        <?php foreach ($attachments as $file): ?>
          <li class="print-attachment">
            <?= e((string) ($file['original_name'] ?? 'file')) ?>
            <?php if (!empty($file['mime']) && str_starts_with((string) $file['mime'], 'image/') && trim((string) ($file['path'] ?? '')) !== ''): ?>
              <div><img src="<?= e((string) $file['path']) ?>" alt=""></div>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>
  <?php endif; ?>
  <?php if (\App\Models\WorkReport::isSigned($report)): ?>
    <section class="print-section">
      <h2 class="print-section-title">Firma del cliente</h2>
      <p><?= e((string) ($report['signature_name'] ?? '')) ?> · <?= e((string) ($report['signed_at'] ?? '')) ?></p>
      <?php if (trim((string) ($report['signature_path'] ?? '')) !== ''): ?>
        <img class="report-signature" src="<?= e((string) $report['signature_path']) ?>" alt="Firma del cliente">
      <?php endif; ?>
    </section>
  <?php endif; ?>
<?php require dirname(__DIR__) . '/partials/print-document-end.php'; ?>
