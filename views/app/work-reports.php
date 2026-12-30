<?php
$items = is_array($items ?? null) ? $items : [];
$currentUserId = (int) ($currentUserId ?? 0);
$shared = is_array($shared ?? null) ? $shared : [];
$chi = (string) ($chi ?? 'famiglia');
$scopeLabel = (string) ($scopeLabel ?? 'Tutta l\'azienda');
$q = trim((string) ($q ?? ''));
$from = (string) ($from ?? '');
$to = (string) ($to ?? '');
$perPage = (int) ($perPage ?? 25);
$page = max(1, (int) ($page ?? 1));
$totalRows = (int) ($totalRows ?? count($items));
$totalPages = max(1, (int) ($totalPages ?? 1));
$queryBase = array_filter([
    'chi' => $chi !== 'famiglia' ? $chi : null,
    'q' => $q !== '' ? $q : null,
    'from' => $from !== '' ? $from : null,
    'to' => $to !== '' ? $to : null,
    'per_page' => $perPage !== 25 ? (string) $perPage : null,
], static fn ($v) => $v !== null && $v !== '');
$pageHref = static function (int $target) use ($queryBase): string {
    $query = $queryBase;
    if ($target > 1) {
        $query['page'] = (string) $target;
    }

    return '/app/rapportini' . ($query !== [] ? '?' . http_build_query($query) : '');
};
$hasFilters = $chi !== 'famiglia' || $q !== '' || $from !== '' || $to !== '' || $perPage !== 25;
?>
<div class="page-action page-action-mobile-sticky">
  <a class="btn btn-accent" href="/app/rapportini/nuovo"><?= icon('plus', 'btn-icon') ?> Nuovo rapportino</a>
</div>

<section class="card">
  <div class="section-head">
    <div>
      <h2>Rapportini di lavoro</h2>
      <p class="muted">Registra ore, personale, mezzi e materiali di ogni giornata in cantiere. <?= e($scopeLabel) ?>.</p>
    </div>
  </div>

  <form class="filters report-toolbar" method="get" action="/app/rapportini">
    <div class="grid-2">
      <div class="field">
        <label for="report-chi">Chi</label>
        <select id="report-chi" name="chi">
          <option value="io" <?= $chi === 'io' ? 'selected' : '' ?>>Solo miei</option>
          <option value="famiglia" <?= $chi === 'famiglia' ? 'selected' : '' ?>>Tutta l'azienda</option>
          <option value="altri" <?= $chi === 'altri' ? 'selected' : '' ?>>Solo degli altri</option>
          <?php foreach ($shared as $person):
            if ((int) $person['id'] === $currentUserId) {
                continue;
            }
          ?>
            <option value="<?= (int) $person['id'] ?>" <?= $chi === (string) (int) $person['id'] ? 'selected' : '' ?>><?= e((string) $person['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="report-q">Cerca</label>
        <input id="report-q" type="search" name="q" value="<?= e($q) ?>" placeholder="Commessa, cliente, cantiere, lavori…" autocomplete="off">
      </div>
      <div class="field">
        <label for="report-from">Dal</label>
        <input id="report-from" type="date" name="from" value="<?= e($from) ?>">
      </div>
      <div class="field">
        <label for="report-to">Al</label>
        <input id="report-to" type="date" name="to" value="<?= e($to) ?>">
      </div>
      <div class="field">
        <label for="report-per-page">Per pagina</label>
        <select id="report-per-page" name="per_page">
          <?php foreach (per_page_choices() as $n): ?>
            <option value="<?= $n ?>" <?= $perPage === $n ? 'selected' : '' ?>><?= e(per_page_label($n)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="row-actions">
      <button class="btn btn-ghost btn-sm" type="submit"><?= icon('search', 'btn-icon') ?> Filtra</button>
      <?php if ($hasFilters): ?>
        <a class="btn btn-ghost btn-sm" href="/app/rapportini"><?= icon('undo', 'btn-icon') ?> Azzera</a>
      <?php endif; ?>
    </div>
  </form>

  <p class="muted" style="margin:10px 0 0">
    <?php if ($totalRows > 0): ?>
      <?= $totalRows ?> risultat<?= $totalRows === 1 ? 'o' : 'i' ?>
      <?php if ($totalPages > 1): ?> · pagina <?= $page ?>/<?= $totalPages ?><?php endif; ?>
    <?php else: ?>
      Nessun rapportino<?= $hasFilters ? ' con questi filtri' : '' ?>.
    <?php endif; ?>
  </p>

  <?php if ($items === []): ?>
    <p class="muted" style="margin-top:12px">
      <?php if ($hasFilters): ?>
        Prova a cambiare i filtri oppure <a href="/app/rapportini/nuovo">crea un rapportino</a>.
      <?php else: ?>
        <a href="/app/rapportini/nuovo">Crea il primo</a>.
      <?php endif; ?>
    </p>
  <?php else: ?>
    <form method="post" action="/app/rapportini/fattura" style="margin-top:14px">
      <?= csrf_field() ?>
      <div class="row-actions" style="margin-bottom:10px">
        <button class="btn btn-ghost btn-sm" type="submit">Crea bozza fattura dai selezionati</button>
      </div>
    <div class="report-list">
      <?php foreach ($items as $row):
        $mine = (int) ($row['user_id'] ?? 0) === $currentUserId;
        $canManageRow = company_can_manage($row, 'work_reports', $currentUserId);
        $duration = \App\Models\WorkReport::formatDuration((int) ($row['duration_minutes'] ?? 0));
        $dateLabel = (string) ($row['report_date'] ?? '');
        try {
            $dateLabel = (new DateTimeImmutable((string) $row['report_date']))->format('d/m/Y');
        } catch (Throwable) {
        }
        $title = trim((string) ($row['work_description'] ?? ''));
        if ($title === '') {
            $title = 'Rapportino ' . $dateLabel;
        } else {
            $title = mb_strimwidth($title, 0, 72, '…');
        }
      ?>
        <article class="report-card">
          <?php if ((int) ($row['invoice_id'] ?? 0) < 1): ?>
            <label class="check"><input type="checkbox" name="report_ids[]" value="<?= (int) $row['id'] ?>"></label>
          <?php endif; ?>
          <span class="report-icon"><?= icon('clipboard') ?></span>
          <div class="report-main">
            <strong><?= e($title) ?></strong>
            <span class="muted">
              <?= e($dateLabel) ?><?php if ($duration !== ''): ?> · <?= e($duration) ?><?php endif; ?>
              <?php if (($row['client_name'] ?? '') !== ''): ?> · <?= e((string) $row['client_name']) ?><?php endif; ?>
              <?php if (($row['job_number'] ?? '') !== ''): ?> · <?= e((string) $row['job_number']) ?><?php endif; ?>
              <?php if (!$mine): ?> · <?= e((string) ($row['owner_name'] ?? '')) ?><?php endif; ?>
              <?php if ((int) ($row['shared_with_family'] ?? 0) === 1 && $mine): ?> · Condiviso<?php endif; ?>
            </span>
          </div>
          <div class="row-actions report-card-actions list-row-actions">
            <?php
              $recordViewKind = 'report';
              $recordViewId = (int) $row['id'];
              require __DIR__ . '/../partials/record-view.php';
              $sharePdfUrl = '/app/rapportini/' . (int) $row['id'] . '?stampa=1';
              $sharePdfFilename = 'rapportino-' . preg_replace('/[^0-9-]+/', '', (string) ($row['report_date'] ?? '')) . '-' . (int) $row['id'] . '.pdf';
              $sharePdfTitle = 'Rapportino ' . $dateLabel;
              require __DIR__ . '/../partials/sheet-share.php';
            ?>
            <a class="btn btn-ghost btn-sm btn-icon-only" href="/app/rapportini/<?= (int) $row['id'] ?>?stampa=1" data-print-sheet title="Stampa" aria-label="Stampa"><?= icon('print', 'btn-icon') ?></a>
            <?php if ($canManageRow && !\App\Models\WorkReport::isSigned($row)): ?>
              <a class="btn btn-ghost btn-sm btn-icon-only" href="/app/rapportini/<?= (int) $row['id'] ?>/modifica" title="Modifica" aria-label="Modifica"><?= icon('pencil', 'btn-icon') ?></a>
              <form method="post" action="/app/rapportini/<?= (int) $row['id'] ?>/elimina" data-confirm="Eliminare questo rapportino?">
                <?= csrf_field() ?>
                <button class="btn btn-ghost btn-sm btn-icon-only" type="submit" title="Elimina" aria-label="Elimina"><?= icon('trash', 'btn-icon') ?></button>
              </form>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
    </form>

    <?php if ($totalPages > 1): ?>
      <nav class="deadline-pager" aria-label="Paginazione rapportini" style="margin-top:16px">
        <?php if ($page > 1): ?>
          <a class="btn btn-ghost btn-sm" href="<?= e($pageHref($page - 1)) ?>">Precedente</a>
        <?php endif; ?>
        <span class="muted">Pagina <?= $page ?> di <?= $totalPages ?></span>
        <?php if ($page < $totalPages): ?>
          <a class="btn btn-ghost btn-sm" href="<?= e($pageHref($page + 1)) ?>">Successiva</a>
        <?php endif; ?>
        <form class="deadline-pager-goto" method="get" action="/app/rapportini">
          <?php foreach ($queryBase as $key => $value): ?>
            <input type="hidden" name="<?= e((string) $key) ?>" value="<?= e((string) $value) ?>">
          <?php endforeach; ?>
          <label class="deadline-pager-label" for="report-page-goto">Vai</label>
          <input class="deadline-pager-input" id="report-page-goto" type="number" name="page" min="1" max="<?= $totalPages ?>" value="<?= $page ?>">
          <button class="btn btn-ghost btn-sm" type="submit">Vai</button>
        </form>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</section>
