<?php
$items = is_array($items ?? null) ? $items : [];
$currentUserId = (int) ($currentUserId ?? 0);
?>
<div class="page-action">
  <a class="btn btn-accent" href="/app/rapportini/nuovo"><?= icon('plus', 'btn-icon') ?> Nuovo rapportino</a>
</div>

<section class="card">
  <div class="section-head">
    <div>
      <h2>Rapportini di lavoro</h2>
      <p class="muted">Registra ore, personale, mezzi e materiali di ogni giornata in cantiere.</p>
    </div>
  </div>

  <?php if ($items === []): ?>
    <p class="muted">Nessun rapportino ancora. <a href="/app/rapportini/nuovo">Crea il primo</a>.</p>
  <?php else: ?>
    <div class="report-list">
      <?php foreach ($items as $row):
        $duration = \App\Models\WorkReport::formatDuration((int) ($row['duration_minutes'] ?? 0));
        $dateLabel = (string) ($row['report_date'] ?? '');
        try {
            $dateLabel = (new DateTimeImmutable((string) $row['report_date']))->format('d/m/Y');
        } catch (Throwable) {
        }
      ?>
        <a class="report-card" href="/app/rapportini/<?= (int) $row['id'] ?>">
          <span class="report-icon"><?= icon('clipboard') ?></span>
          <span class="report-main">
            <strong><?= e(($row['work_description'] !== '' ? mb_strimwidth((string) $row['work_description'], 0, 72, '…') : 'Rapportino ' . $dateLabel)) ?></strong>
            <span class="muted">
              <?= e($dateLabel) ?><?php if ($duration !== ''): ?> · <?= e($duration) ?><?php endif; ?>
              <?php if (($row['client_name'] ?? '') !== ''): ?> · <?= e((string) $row['client_name']) ?><?php endif; ?>
              <?php if ((int) $row['user_id'] !== $currentUserId): ?> · <?= e((string) ($row['owner_name'] ?? '')) ?><?php endif; ?>
            </span>
          </span>
          <?php if (($row['job_number'] ?? '') !== ''): ?>
            <span class="chip"><?= e((string) $row['job_number']) ?></span>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
