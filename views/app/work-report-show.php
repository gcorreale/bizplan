<?php
$report = is_array($report ?? null) ? $report : [];
$lines = is_array($lines ?? null) ? $lines : [];
$canEdit = !empty($canEdit);
$canSign = !empty($canSign);
$signed = \App\Models\WorkReport::isSigned($report);
$currentUserId = (int) ($currentUserId ?? 0);
$printUrl = (string) ($printUrl ?? ('/app/rapportini/' . (int) ($report['id'] ?? 0) . '?stampa=1'));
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
$heading = trim((string) ($report['work_description'] ?? ''));
if ($heading === '') {
    $heading = 'Rapportino ' . $dateLabel;
}
?>
<section class="card report-show-card">
  <p><a href="/app/rapportini">← Tutti i rapportini</a></p>
  <div class="section-head">
    <div>
      <p class="eyebrow">Produzione giornaliera</p>
      <h2><?= e(mb_strimwidth($heading, 0, 80, '…')) ?></h2>
      <p class="muted">
        <?= e($dateLabel) ?><?php if ($duration !== ''): ?> · <?= e($duration) ?><?php endif; ?>
        <?php if ((int) ($report['user_id'] ?? 0) !== $currentUserId): ?>
          · <?= e((string) ($report['owner_name'] ?? '')) ?>
        <?php elseif ((int) ($report['shared_with_family'] ?? 0) === 1): ?>
          · Condiviso con l'azienda
        <?php endif; ?>
      </p>
    </div>
    <div class="row-actions">
      <a class="btn btn-ghost btn-sm" href="<?= e($printUrl) ?>" data-print-sheet><?= icon('print', 'btn-icon') ?> Stampa</a>
      <?php if ($canEdit): ?>
        <a class="btn btn-primary btn-sm" href="/app/rapportini/<?= (int) $report['id'] ?>/modifica"><?= icon('pencil', 'btn-icon') ?> Modifica</a>
      <?php endif; ?>
    </div>
  </div>

  <dl class="report-details">
    <?php if (trim((string) ($report['job_number'] ?? '')) !== ''): ?>
      <div><dt>Commessa</dt><dd><?= e((string) $report['job_number']) ?></dd></div>
    <?php endif; ?>
    <?php if (trim((string) ($report['client_name'] ?? '')) !== ''): ?>
      <div><dt>Cliente</dt><dd><?= e((string) $report['client_name']) ?></dd></div>
    <?php endif; ?>
    <?php if (trim((string) ($report['supervisor_name'] ?? '')) !== ''): ?>
      <div><dt>Responsabile</dt><dd><?= e((string) $report['supervisor_name']) ?></dd></div>
    <?php endif; ?>
    <?php if (trim((string) ($report['weather'] ?? '')) !== ''): ?>
      <div><dt>Meteo</dt><dd><?= e((string) $report['weather']) ?></dd></div>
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
    <div class="report-section">
      <h3>Personale presente</h3>
      <table class="table">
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
    </div>
  <?php endif; ?>

  <?php if ($equipment !== []): ?>
    <div class="report-section">
      <h3>Mezzi d'opera</h3>
      <table class="table">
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
    </div>
  <?php endif; ?>

  <?php if ($materials !== []): ?>
    <div class="report-section">
      <h3>Materiali</h3>
      <table class="table">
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
    </div>
  <?php endif; ?>

  <?php if ($subcontractors !== []): ?>
    <div class="report-section">
      <h3>Subappalti</h3>
      <table class="table">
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
    </div>
  <?php endif; ?>

  <?php if ($attachments !== []): ?>
    <div class="report-section">
      <h3>Allegati</h3>
      <ul class="report-attachments">
        <?php foreach ($attachments as $file): ?>
          <li>
            <a href="<?= e((string) ($file['path'] ?? '')) ?>" target="_blank" rel="noopener">
              <?= e((string) ($file['original_name'] ?? 'file')) ?>
            </a>
            <?php if (!empty($file['mime']) && str_starts_with((string) $file['mime'], 'image/')): ?>
              <div class="report-attachment-preview">
                <img src="<?= e((string) $file['path']) ?>" alt="">
              </div>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <?php if ($signed): ?>
    <div class="report-section">
      <h3>Firma del cliente</h3>
      <p><?= e((string) ($report['signature_name'] ?? '')) ?> · <?= e((string) ($report['signed_at'] ?? '')) ?></p>
      <?php if (trim((string) ($report['signature_path'] ?? '')) !== ''): ?>
        <img class="report-signature" src="<?= e((string) $report['signature_path']) ?>" alt="Firma del cliente">
      <?php endif; ?>
      <p class="muted">Rapportino bloccato dopo la firma.</p>
    </div>
  <?php elseif ($canSign): ?>
    <div class="report-section">
      <h3>Firma del cliente</h3>
      <form class="form" method="post" action="/app/rapportini/<?= (int) $report['id'] ?>/firma" data-signature-form>
        <?= csrf_field() ?>
        <div class="field">
          <label for="signature-name">Nome di chi firma</label>
          <input id="signature-name" name="signature_name" maxlength="160" required>
        </div>
        <canvas class="signature-pad" data-signature-pad width="640" height="220"></canvas>
        <input type="hidden" name="signature_data" data-signature-data>
        <div class="row-actions">
          <button class="btn btn-ghost" type="button" data-signature-clear>Cancella firma</button>
          <button class="btn btn-primary" type="submit">Salva firma</button>
        </div>
      </form>
    </div>
  <?php endif; ?>

  <?php if ($canEdit): ?>
    <div class="row-actions" style="margin-top:18px">
      <a class="btn btn-primary" href="/app/rapportini/<?= (int) $report['id'] ?>/modifica"><?= icon('pencil', 'btn-icon') ?> Modifica</a>
      <form method="post" action="/app/rapportini/<?= (int) $report['id'] ?>/elimina" data-confirm="Eliminare questo rapportino?">
        <?= csrf_field() ?>
        <button class="btn btn-ghost" type="submit"><?= icon('trash', 'btn-icon') ?> Elimina</button>
      </form>
    </div>
  <?php endif; ?>
</section>
