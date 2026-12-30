<?php
$items = $items ?? [];
$alerts = $alerts ?? [];
$today = $today ?? date('Y-m-d');
$currentUserId = (int) ($currentUserId ?? 0);
$showMonthTotal = !empty($showMonthTotal);
$month = (string) ($month ?? date('Y-m'));
$monthTotal = is_array($monthTotal ?? null) ? $monthTotal : ['total' => 0.0, 'count' => 0, 'with_amount' => 0];
$monthOptions = is_array($monthOptions ?? null) ? $monthOptions : [];
$titleFilter = (string) ($titleFilter ?? '');
$dateFrom = (string) ($dateFrom ?? '');
$dateTo = (string) ($dateTo ?? '');
$recipientFilter = (string) ($recipientFilter ?? '');
$recipientTypeFilter = (string) ($recipientTypeFilter ?? '');
$costCenterFilter = $costCenterFilter ?? [];
$costCenterFilter = array_values(array_filter(
    array_map(static fn ($name): string => trim((string) $name), is_array($costCenterFilter) ? $costCenterFilter : [$costCenterFilter]),
    static fn (string $name): bool => $name !== ''
));
$costCenterOptions = is_array($costCenterOptions ?? null) ? $costCenterOptions : [];
$payerFilter = (string) ($payerFilter ?? '');
$amountFilter = (string) ($amountFilter ?? '');
$statusFilter = (string) ($statusFilter ?? 'aperte');
$archiveFolderFilter = (int) ($archiveFolderFilter ?? 0);
$archiveFolders = is_array($archiveFolders ?? null) ? $archiveFolders : [];
$isArchivedView = $statusFilter === 'archiviate';
$perPage = (int) ($perPage ?? 25);
$page = max(1, (int) ($page ?? 1));
$totalRows = (int) ($totalRows ?? count($items));
$totalPages = max(1, (int) ($totalPages ?? 1));
$chi = (string) ($chi ?? 'famiglia');
$scopeLabel = (string) ($scopeLabel ?? 'Tutta l\'azienda');
$shared = is_array($shared ?? null) ? $shared : [];
$canEditDeadlines = !empty($canEditDeadlines);
$printUrl = (string) ($printUrl ?? '/app/scadenze?stampa=1');
$soon = (new DateTimeImmutable($today))->modify('+7 days')->format('Y-m-d');
$statusOf = static function (array $row) use ($today, $soon): string {
    if ((int) ($row['is_archived'] ?? 0) === 1) {
        return 'archived';
    }
    if ((int) ($row['is_completed'] ?? 0) === 1) {
        return 'done';
    }
    if ((int) ($row['is_active'] ?? 0) !== 1) {
        return 'off';
    }
    $due = (string) ($row['due_on'] ?? '');
    if ($due < $today) {
        return 'past';
    }
    if ($due === $today) {
        return 'today';
    }
    if ($due <= $soon) {
        return 'soon';
    }

    return 'ok';
};
$labels = [
    'past' => 'Scaduta',
    'today' => 'Oggi',
    'soon' => 'Vicina',
    'ok' => 'In programma',
    'off' => 'Disattivata',
    'done' => 'Completata',
    'archived' => 'Archiviata',
];
$monthNames = month_names_it();
[$my, $mm] = array_map('intval', explode('-', $month . '-01'));
$monthLabel = ($monthNames[$mm] ?? $month) . ' ' . $my;
$mineCount = 0;
$manageCount = 0;
foreach ($items as $row) {
    $rowMine = (int) ($row['user_id'] ?? 0) === $currentUserId;
    if ($rowMine) {
        $mineCount++;
    }
    if (company_can_manage($row, 'deadlines', $currentUserId)) {
        $manageCount++;
    }
}
$queryBase = array_filter([
    'totale' => $showMonthTotal ? '1' : null,
    'mese' => $showMonthTotal ? $month : null,
    'titolo' => $titleFilter !== '' ? $titleFilter : null,
    'dal' => $dateFrom !== '' ? $dateFrom : null,
    'al' => $dateTo !== '' ? $dateTo : null,
    'destinatario' => $recipientFilter !== '' ? $recipientFilter : null,
    'tipo_destinatario' => $recipientTypeFilter !== '' ? $recipientTypeFilter : null,
    'centro_costo' => count($costCenterFilter) === 1 ? $costCenterFilter[0] : ($costCenterFilter ?: null),
    'chi_paga' => $payerFilter !== '' ? $payerFilter : null,
    'importo' => $amountFilter !== '' ? $amountFilter : null,
    'stato' => $statusFilter !== 'aperte' ? $statusFilter : null,
    'cartella_archivio' => $isArchivedView && $archiveFolderFilter > 0 ? (string) $archiveFolderFilter : null,
    'per_page' => $perPage !== 25 ? (string) $perPage : null,
    'chi' => $chi !== 'famiglia' ? $chi : null,
], static fn ($v) => $v !== null && $v !== '');
$pageHref = static function (int $target) use ($queryBase): string {
    $query = $queryBase;
    if ($target > 1) {
        $query['page'] = (string) $target;
    }

    return '/app/scadenze' . ($query !== [] ? '?' . http_build_query($query) : '');
};
$listUrl = $pageHref($page);
$withReturn = static function (string $path) use ($listUrl): string {
    if ($listUrl === '/app/scadenze') {
        return $path;
    }

    return $path . (str_contains($path, '?') ? '&' : '?') . http_build_query(['to' => $listUrl]);
};
$hasFilters = $showMonthTotal
    || $titleFilter !== ''
    || $dateFrom !== ''
    || $dateTo !== ''
    || $recipientFilter !== ''
    || $recipientTypeFilter !== ''
    || $costCenterFilter !== []
    || $payerFilter !== ''
    || $amountFilter !== ''
    || $statusFilter !== 'aperte'
    || ($isArchivedView && $archiveFolderFilter > 0)
    || $chi !== 'famiglia'
    || $perPage !== 25
    || $page > 1;
?>
<div class="page-action page-action-mobile-sticky page-action-deadlines">
  <a class="btn btn-ghost" href="/app/scadenze/importa"><?= icon('download', 'btn-icon') ?> Importa da Excel</a>
  <a class="btn btn-accent" href="<?= e($withReturn('/app/scadenze/nuova')) ?>"><?= icon('plus', 'btn-icon') ?> Nuova scadenza</a>
</div>

<section class="card">
  <form id="deadline-filters" class="filters deadline-search" method="get" action="/app/scadenze">
    <div class="deadline-search-layout">
      <div class="deadline-search-row deadline-search-row-main">
        <div class="field deadline-search-title" style="margin:0">
          <label for="deadline-titolo">Titolo</label>
          <input id="deadline-titolo" name="titolo" value="<?= e($titleFilter) ?>" placeholder="Cerca nel titolo…" autocomplete="off">
        </div>
        <div class="field" style="margin:0">
          <label for="deadline-dal">Dal</label>
          <input id="deadline-dal" type="date" name="dal" value="<?= e($dateFrom) ?>">
        </div>
        <div class="field" style="margin:0">
          <label for="deadline-al">Al</label>
          <input id="deadline-al" type="date" name="al" value="<?= e($dateTo) ?>">
        </div>
      </div>
      <div class="deadline-search-row">
        <div class="field" style="margin:0">
          <label for="deadline-destinatario">Destinatario</label>
          <input id="deadline-destinatario" name="destinatario" value="<?= e($recipientFilter) ?>" placeholder="Cerca destinatario" autocomplete="off">
        </div>
        <div class="field" style="margin:0">
          <label for="deadline-tipo-destinatario">Tipo destinatario</label>
          <select id="deadline-tipo-destinatario" name="tipo_destinatario">
            <option value="">Tutti</option>
            <?php foreach (deadline_recipient_types() as $value => $label): ?>
              <option value="<?= e($value) ?>" <?= $recipientTypeFilter === $value ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field deadline-search-centers" data-cat-picker>
          <label for="deadline-centro-costo">Centri di costo</label>
          <select id="deadline-centro-costo" name="centro_costo[]" data-cat-add>
            <option value="">Aggiungi centro</option>
            <?php foreach ($costCenterOptions as $option): ?>
              <option value="<?= e((string) $option) ?>" <?= in_array((string) $option, $costCenterFilter, true) ? 'hidden disabled' : '' ?>><?= e((string) $option) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="pills cat-pills" data-cat-pills>
            <span class="cat-pills-all muted">Tutti i centri</span>
            <?php foreach ($costCenterFilter as $name): ?>
              <span class="pill is-on cat-pill">
                <?= e($name) ?>
                <button type="button" data-cat-remove aria-label="Rimuovi <?= e($name) ?>">×</button>
                <input type="hidden" name="centro_costo[]" value="<?= e($name) ?>">
              </span>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="field" style="margin:0">
          <label for="deadline-chi-paga">Chi paga</label>
          <input id="deadline-chi-paga" name="chi_paga" value="<?= e($payerFilter) ?>" placeholder="Es. nonno, altro, io…" list="deadline-chi-paga-list" autocomplete="off">
          <datalist id="deadline-chi-paga-list">
            <option value="io"></option>
            <option value="altro"></option>
            <?php foreach ($shared as $person): ?>
              <option value="<?= e((string) $person['name']) ?>"></option>
            <?php endforeach; ?>
          </datalist>
        </div>
      </div>
      <div class="deadline-search-row">
        <div class="field" style="margin:0">
          <label for="deadline-importo">Importo</label>
          <input id="deadline-importo" name="importo" value="<?= e($amountFilter) ?>" inputmode="decimal" placeholder="Es. 120 oppure 1.234,56" autocomplete="off">
        </div>
        <div class="field" style="margin:0">
          <label for="deadline-chi">Chi</label>
          <select id="deadline-chi" name="chi">
            <option value="io" <?= $chi === 'io' ? 'selected' : '' ?>>Solo io</option>
            <option value="famiglia" <?= $chi === 'famiglia' ? 'selected' : '' ?>>Tutta l'azienda</option>
            <option value="altri" <?= $chi === 'altri' ? 'selected' : '' ?>>Tutti tranne me</option>
            <?php foreach ($shared as $person):
              if ((int) $person['id'] === $currentUserId) {
                  continue;
              }
            ?>
              <option value="<?= (int) $person['id'] ?>" <?= $chi === (string) (int) $person['id'] ? 'selected' : '' ?>><?= e((string) $person['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field" style="margin:0">
          <label for="deadline-stato">Stato</label>
          <select id="deadline-stato" name="stato" data-deadline-status>
            <option value="aperte" <?= $statusFilter === 'aperte' ? 'selected' : '' ?>>Da fare</option>
            <option value="completate" <?= $statusFilter === 'completate' ? 'selected' : '' ?>>Completate</option>
            <option value="disattivate" <?= $statusFilter === 'disattivate' ? 'selected' : '' ?>>Disattivate</option>
            <option value="archiviate" <?= $statusFilter === 'archiviate' ? 'selected' : '' ?>>Archiviate</option>
            <option value="tutte" <?= $statusFilter === 'tutte' ? 'selected' : '' ?>>Tutte (anche completate)</option>
          </select>
        </div>
        <div class="field deadline-search-per-page" style="margin:0">
          <label for="deadline-per-page">Risultati</label>
          <select id="deadline-per-page" name="per_page">
            <?php foreach (per_page_choices() as $n): ?>
              <option value="<?= $n ?>" <?= $perPage === $n ? 'selected' : '' ?>><?= e(per_page_label($n)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="deadline-search-row deadline-search-row-totale">
        <div class="field<?= $isArchivedView ? '' : ' is-hidden' ?>" style="margin:0" data-deadline-archive-folder-filter>
          <label for="deadline-cartella-archivio">Cartella archivio</label>
          <select id="deadline-cartella-archivio" name="cartella_archivio">
            <option value="">Tutte le cartelle</option>
            <?php foreach ($archiveFolders as $folder): ?>
              <option value="<?= (int) $folder['id'] ?>" <?= $archiveFolderFilter === (int) $folder['id'] ? 'selected' : '' ?>>
                <?= e((string) ($folder['name'] ?? 'Cartella')) ?>
                <?php if (!empty($folder['owner_name']) && (int) ($folder['user_id'] ?? 0) !== $currentUserId): ?>
                  · <?= e((string) $folder['owner_name']) ?>
                <?php endif; ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field deadline-search-totale-field" style="margin:0">
          <label class="check deadline-search-totale" for="deadline-totale">
            <input id="deadline-totale" type="checkbox" name="totale" value="1" <?= $showMonthTotal ? 'checked' : '' ?> data-deadline-totale>
            Totale mese
          </label>
        </div>
      </div>
      <div class="deadline-search-toolbar">
        <div class="deadline-search-toolbar-left">
          <?php if ($showMonthTotal): ?>
            <div class="field deadline-search-mese" style="margin:0">
              <label for="deadline-mese">Mese</label>
              <select id="deadline-mese" name="mese" data-auto-submit>
                <?php foreach ($monthOptions as $opt): ?>
                  <option value="<?= e($opt['value']) ?>" <?= $opt['value'] === $month ? 'selected' : '' ?>><?= e($opt['label']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          <?php endif; ?>
        </div>
        <div class="deadline-search-actions">
          <button class="btn btn-primary btn-sm" type="submit"><?= icon('search', 'btn-icon') ?> Cerca</button>
          <a class="btn btn-ghost btn-sm" href="<?= e($printUrl) ?>" data-print-sheet data-print-form="#deadline-filters"><?= icon('print', 'btn-icon') ?> Stampa</a>
          <?php if ($hasFilters): ?>
            <a class="btn btn-ghost btn-sm" href="/app/scadenze">Azzera</a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </form>
  <p class="muted" style="margin:8px 0 0"><?= e($scopeLabel) ?>.</p>
  <?php if ($showMonthTotal): ?>
    <div class="deadline-month-total">
      <span class="muted">Debiti da pagare · <?= e($monthLabel) ?></span>
      <strong><?= e(money((float) ($monthTotal['total'] ?? 0))) ?></strong>
      <span class="muted">
        <?= (int) ($monthTotal['count'] ?? 0) ?> scadenze attive
        <?php if ((int) ($monthTotal['with_amount'] ?? 0) !== (int) ($monthTotal['count'] ?? 0)): ?>
          · <?= (int) ($monthTotal['with_amount'] ?? 0) ?> con importo
        <?php endif; ?>
      </span>
    </div>
  <?php endif; ?>
</section>

<?php if ($alerts !== []): ?>
<section class="card alert-banner" style="margin-top:18px">
  <div class="section-head">
    <h2>
      <button class="alert-bell is-ringing" type="submit" form="mute-all-alerts" title="Disattiva allarmi" aria-label="Disattiva allarmi">
        <?= icon('bell', 'nav-icon') ?>
      </button>
      Allarmi attivi
    </h2>
    <form id="mute-all-alerts" method="post" action="/app/scadenze/silenzia">
      <?= csrf_field() ?>
      <input type="hidden" name="to" value="<?= e($listUrl) ?>">
      <button class="btn btn-ghost btn-sm" type="submit"><?= icon('bell-off', 'btn-icon') ?> Disattiva allarmi</button>
    </form>
  </div>
  <ul class="deadline-alerts">
    <?php foreach ($alerts as $row):
      $status = $statusOf($row);
      $days = deadline_days_left((string) $row['due_on'], $today);
      $pay = deadline_payment_label($row);
    ?>
      <li class="deadline-alert is-<?= e($status) ?>">
        <span class="chip" style="background: <?= e($row['color'] ?? '#C45C26') ?>"><?= e($labels[$status] ?? '') ?></span>
        <div>
          <strong><?= e($row['title']) ?></strong>
          <p class="muted">
            <span class="deadline-date"><?= e(date('d/m/Y', strtotime((string) $row['due_on']) ?: time())) ?></span>
            <span class="deadline-eta is-<?= e($status) ?>"><?= e(deadline_days_label($days)) ?></span>
            <?php if ($row['amount'] !== null && $row['amount'] !== ''): ?> · <?= e(money((float) $row['amount'])) ?><?php endif; ?>
            <?php if ($pay !== ''): ?> · <?= e($pay) ?><?php endif; ?>
            <?php if (trim((string) ($row['recipient'] ?? '')) !== ''): ?> · <?= e((string) $row['recipient']) ?><?php endif; ?>
          </p>
        </div>
        <?php
          if (company_can_manage($row, 'deadlines', $currentUserId)):
        ?>
          <form method="post" action="/app/scadenze/<?= (int) $row['id'] ?>/silenzia">
            <?= csrf_field() ?>
            <input type="hidden" name="to" value="<?= e($listUrl) ?>">
            <button class="alert-bell is-ringing" type="submit" title="Disattiva allarme" aria-label="Disattiva allarme"><?= icon('bell', 'nav-icon') ?></button>
          </form>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<section class="card" style="margin-top:18px">
  <div class="section-head">
    <h2><?= $showMonthTotal ? 'Scadenze di ' . e($monthLabel) : 'Elenco scadenze' ?></h2>
    <div class="row-actions">
      <a class="btn btn-ghost btn-sm" href="<?= e($printUrl) ?>" data-print-sheet data-print-form="#deadline-filters"><?= icon('print', 'btn-icon') ?> Stampa</a>
    </div>
  </div>
  <p class="muted">
    Compare anche nel <a href="/app/avvenimenti">calendario</a>.
    Di default vedi solo quelle da fare; dal filtro Stato puoi includere completate, disattivate o <strong>Archiviate</strong> (escluse da calendario e promemoria).
    <strong>Vicina</strong> indica una scadenza nei prossimi 7 giorni. L’allarme (campanello e riga evidenziata) scatta solo se è scaduta, è oggi, oppure è già iniziata la finestra <strong>Ricorda</strong>.
    <?php if ($totalRows > 0): ?>
      · <?= $totalRows ?> risultat<?= $totalRows === 1 ? 'o' : 'i' ?>
      <?php if ($totalPages > 1): ?> · pagina <?= $page ?>/<?= $totalPages ?><?php endif; ?>
    <?php endif; ?>
  </p>
  <?php if ($items === []): ?>
    <p class="muted"><?= $hasFilters || $statusFilter === 'aperte' || $isArchivedView ? 'Nessuna scadenza con questi filtri.' : 'Nessuna scadenza.' ?> <?php if (!$isArchivedView): ?><a href="/app/scadenze/nuova">Aggiungine una</a>.<?php endif; ?></p>
  <?php else: ?>
    <form method="post" action="/app/scadenze/massive" data-deadline-bulk>
      <?= csrf_field() ?>
      <input type="hidden" name="to" value="<?= e($listUrl) ?>">
      <?php if ($manageCount > 0): ?>
        <div class="deadline-bulk-bar">
          <label class="check">
            <input type="checkbox" data-deadline-select-all>
            Seleziona tutte
          </label>
          <?php if ($isArchivedView): ?>
            <button class="btn btn-ghost btn-sm" type="submit" name="azione" value="ripristina" data-confirm="Ripristinare le scadenze selezionate dall'archivio?"><?= icon('check', 'btn-icon') ?> Ripristina</button>
            <?php if ($mineCount > 0): ?>
              <button class="btn btn-ghost btn-sm" type="submit" name="azione" value="elimina" data-confirm="Eliminare definitivamente le scadenze selezionate?" data-deadline-delete><?= icon('trash', 'btn-icon') ?> Elimina</button>
            <?php endif; ?>
          <?php else: ?>
            <button class="btn btn-ghost btn-sm" type="submit" name="azione" value="completa" data-confirm="Segnare come completate le scadenze selezionate?"><?= icon('check', 'btn-icon') ?> Completa</button>
            <button class="btn btn-ghost btn-sm" type="submit" name="azione" value="riapri" data-confirm="Riaprire le scadenze selezionate?"><?= icon('undo', 'btn-icon') ?> Riapri</button>
            <?php if ($mineCount > 0): ?>
              <button class="btn btn-ghost btn-sm" type="submit" name="azione" value="condividi" data-confirm="Condividere con l'azienda le scadenze selezionate?"><?= icon('users', 'btn-icon') ?> Condividi con l'azienda</button>
              <button class="btn btn-ghost btn-sm" type="submit" name="azione" value="nascondi" data-confirm="Togliere la condivisione con l'azienda alle scadenze selezionate?"><?= icon('user', 'btn-icon') ?> Non condividere</button>
            <?php endif; ?>
            <button class="btn btn-ghost btn-sm" type="submit" name="azione" value="annulla" data-confirm="Disattivare le scadenze selezionate?"><?= icon('close', 'btn-icon') ?> Annulla</button>
            <div class="deadline-bulk-archive" data-deadline-archive-panel>
              <label class="sr-only" for="deadline-archive-folder">Cartella archivio</label>
              <select id="deadline-archive-folder" name="archive_folder_id" data-deadline-archive-folder>
                <option value="">Cartella archivio…</option>
                <?php foreach ($archiveFolders as $folder): ?>
                  <?php
                    $folderOwner = (int) ($folder['user_id'] ?? 0);
                    if ($folderOwner !== $currentUserId) {
                        continue;
                    }
                  ?>
                  <option value="<?= (int) $folder['id'] ?>"><?= e((string) ($folder['name'] ?? 'Cartella')) ?></option>
                <?php endforeach; ?>
                <option value="__new__">+ Nuova cartella…</option>
              </select>
              <input type="text" name="archive_folder_new" maxlength="120" placeholder="Nome nuova cartella" class="is-hidden" data-deadline-archive-new autocomplete="off">
              <button class="btn btn-ghost btn-sm" type="submit" name="azione" value="archivia" data-deadline-archive-btn data-confirm="Archiviare le scadenze selezionate?"><?= icon('folder', 'btn-icon') ?> Archivia</button>
            </div>
            <?php if ($mineCount > 0): ?>
              <button class="btn btn-ghost btn-sm" type="submit" name="azione" value="elimina" data-confirm="Eliminare definitivamente le scadenze selezionate?" data-deadline-delete><?= icon('trash', 'btn-icon') ?> Elimina</button>
            <?php endif; ?>
          <?php endif; ?>
          <span class="deadline-bulk-sum muted" data-deadline-sum-out hidden></span>
        </div>
      <?php endif; ?>
      <ul class="deadline-list">
        <?php foreach ($items as $row):
          $status = $statusOf($row);
          $mine = (int) $row['user_id'] === $currentUserId;
          $sharedRow = (int) ($row['shared_with_family'] ?? 0) === 1;
          $canManage = company_can_manage($row, 'deadlines', $currentUserId);
          $dueLabel = date('d/m/Y', strtotime((string) $row['due_on']) ?: time());
          $days = deadline_days_left((string) $row['due_on'], $today);
          $pay = deadline_payment_label($row);
          $amountVal = ($row['amount'] !== null && $row['amount'] !== '') ? (float) $row['amount'] : null;
          $recipient = trim((string) ($row['recipient'] ?? ''));
          $recipientTypeLabel = deadline_recipient_type_label((string) ($row['recipient_type'] ?? ''));
          $costCenter = trim((string) ($row['cost_center'] ?? ''));
          $active = (int) ($row['is_active'] ?? 0) === 1;
          $completed = (int) ($row['is_completed'] ?? 0) === 1;
          $alerting = \App\Models\Deadline::isRemindingNow($row);
          $payerLabel = deadline_payer_label($row, $currentUserId, $shared);
        ?>
          <li class="deadline-row is-<?= e($status) ?><?= $alerting ? ' is-alerting' : '' ?>">
            <?php if ($canManage): ?>
              <label class="deadline-pick">
                <input type="checkbox" name="ids[]" value="<?= (int) $row['id'] ?>" data-deadline-pick data-amount="<?= $amountVal !== null ? e((string) $amountVal) : '' ?>">
              </label>
            <?php else: ?>
              <span class="deadline-pick is-empty" aria-hidden="true"></span>
            <?php endif; ?>
            <span class="deadline-dot" style="background: <?= e($row['color'] ?? '#C45C26') ?>"></span>
            <div class="deadline-main">
              <strong><?= e($row['title']) ?></strong>
              <p class="muted">
                <span class="deadline-date"><?= e($dueLabel) ?></span>
                <?php if (!$completed): ?>
                  <span class="deadline-eta is-<?= e($status) ?>"><?= e(deadline_days_label($days)) ?></span>
                <?php endif; ?>
                · <?= e($labels[$status] ?? '') ?>
                · Ricorda <?= e(remind_before_label($row['remind_before_minutes'] ?? 0, $row)) ?>
                <?php if ((int) ($row['remind_all_day'] ?? 1) === 1): ?> · Tutto il giorno<?php endif; ?>
                <?php if ($pay !== ''): ?> · <?= e($pay) ?><?php endif; ?>
                <?php
                  $seriesProgress = deadline_installment_progress($row);
                  if ($seriesProgress !== ''):
                ?> · <?= e($seriesProgress) ?><?php endif; ?>
                <?php if ($recipient !== ''): ?> · <?= e($recipient) ?><?php endif; ?>
                <?php if ($recipientTypeLabel !== ''): ?> · <?= e($recipientTypeLabel) ?><?php endif; ?>
                <?php if ($costCenter !== ''): ?> · CdC: <?= e($costCenter) ?><?php endif; ?>
                <?php if ($payerLabel !== ''): ?> · Paga: <?= e($payerLabel) ?><?php endif; ?>
                <?php if (!empty($row['archive_folder_name'])): ?> · Archivio: <?= e((string) $row['archive_folder_name']) ?><?php endif; ?>
                <?php if (!empty($row['owner_name']) && (int) $row['user_id'] !== $currentUserId): ?> · <?= e($row['owner_name']) ?><?php endif; ?>
                <?php if ($sharedRow): ?> · Condivisa<?php endif; ?>
              </p>
              <?php if (!empty($row['description'])): ?><p><?= e($row['description']) ?></p><?php endif; ?>
            </div>
            <div class="deadline-amount-col" aria-label="Importo">
              <?php if ($amountVal !== null): ?>
                <strong><?= e(money($amountVal)) ?></strong>
              <?php else: ?>
                <span class="muted">—</span>
              <?php endif; ?>
            </div>
            <?php if ($canManage && $alerting): ?>
              <button class="alert-bell is-ringing" type="submit" formaction="/app/scadenze/<?= (int) $row['id'] ?>/silenzia" formmethod="post" title="Disattiva allarme" aria-label="Disattiva allarme"><?= icon('bell', 'nav-icon') ?></button>
            <?php elseif ($canManage && (int) ($row['alert_muted'] ?? 0) === 1 && $active && !$completed): ?>
              <span class="alert-bell is-muted" title="Allarme disattivato" aria-hidden="true"><?= icon('bell-off', 'nav-icon') ?></span>
            <?php endif; ?>
            <div class="row-actions list-row-actions">
              <?php
                $recordViewKind = 'deadline';
                $recordViewId = (int) $row['id'];
                require __DIR__ . '/../partials/record-view.php';
                $shareKind = 'deadline';
                $shareRow = $row;
                require __DIR__ . '/../partials/record-share.php';
              ?>
              <?php if ($canManage): ?>
                <?php if ($status === 'archived'): ?>
                  <button class="btn btn-ghost btn-sm btn-icon-only" type="submit" formaction="/app/scadenze/<?= (int) $row['id'] ?>/ripristina" formmethod="post" data-confirm="Ripristinare questa scadenza dall'archivio?" title="Ripristina" aria-label="Ripristina">
                    <?= icon('undo', 'btn-icon') ?>
                  </button>
                  <a class="btn btn-ghost btn-sm btn-icon-only" href="<?= e($withReturn('/app/scadenze/' . (int) $row['id'])) ?>" title="Modifica" aria-label="Modifica"><?= icon('pencil', 'btn-icon') ?></a>
                  <button class="btn btn-ghost btn-sm btn-icon-only" type="submit" formaction="/app/scadenze/<?= (int) $row['id'] ?>/elimina" formmethod="post" data-confirm="Eliminare questa scadenza?" title="Elimina" aria-label="Elimina"><?= icon('trash', 'btn-icon') ?></button>
                <?php else: ?>
                  <button class="btn btn-ghost btn-sm btn-icon-only<?= $completed ? '' : ' is-complete-btn' ?>" type="submit" formaction="/app/scadenze/<?= (int) $row['id'] ?>/completa" formmethod="post" title="<?= $completed ? 'Riapri' : 'Completata' ?>" aria-label="<?= $completed ? 'Riapri' : 'Completata' ?>">
                    <?= icon('check', 'btn-icon') ?>
                  </button>
                  <a class="btn btn-ghost btn-sm btn-icon-only" href="<?= e($withReturn('/app/scadenze/' . (int) $row['id'])) ?>" title="Modifica" aria-label="Modifica"><?= icon('pencil', 'btn-icon') ?></a>
                  <a class="btn btn-ghost btn-sm btn-icon-only" href="<?= e($withReturn('/app/scadenze/' . (int) $row['id'] . '/duplica')) ?>" title="Duplica" aria-label="Duplica"><?= icon('copy', 'btn-icon') ?></a>
                  <button class="btn btn-ghost btn-sm btn-icon-only" type="submit" formaction="/app/scadenze/<?= (int) $row['id'] ?>/attiva" formmethod="post" title="<?= $active ? 'Disattiva' : 'Riattiva' ?>" aria-label="<?= $active ? 'Disattiva' : 'Riattiva' ?>"><?= icon($active ? 'close' : 'check', 'btn-icon') ?></button>
                  <button class="btn btn-ghost btn-sm btn-icon-only" type="submit" formaction="/app/scadenze/<?= (int) $row['id'] ?>/elimina" formmethod="post" data-confirm="Eliminare questa scadenza?" title="Elimina" aria-label="Elimina"><?= icon('trash', 'btn-icon') ?></button>
                <?php endif; ?>
              <?php elseif ($status !== 'archived'): ?>
                <a class="btn btn-ghost btn-sm btn-icon-only" href="<?= e($withReturn('/app/scadenze/' . (int) $row['id'] . '/duplica')) ?>" title="Duplica" aria-label="Duplica"><?= icon('copy', 'btn-icon') ?></a>
              <?php endif; ?>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    </form>
    <?php if ($totalPages > 1): ?>
      <nav class="deadline-pager" aria-label="Paginazione scadenze">
        <?php if ($page > 1): ?>
          <a class="btn btn-ghost btn-sm" href="<?= e($pageHref($page - 1)) ?>">Precedente</a>
        <?php endif; ?>
        <form class="deadline-pager-goto" method="get" action="/app/scadenze">
          <?php foreach ($queryBase as $key => $value): ?>
            <?php foreach (is_array($value) ? $value : [$value] as $one): ?>
              <input type="hidden" name="<?= e((string) $key) . (is_array($value) ? '[]' : '') ?>" value="<?= e((string) $one) ?>">
            <?php endforeach; ?>
          <?php endforeach; ?>
          <label class="deadline-pager-label" for="deadline-page-goto">Pagina</label>
          <input id="deadline-page-goto" class="deadline-pager-input" type="number" name="page" min="1" max="<?= $totalPages ?>" step="1" value="<?= $page ?>" inputmode="numeric" aria-label="Vai alla pagina">
          <span class="muted">di <?= $totalPages ?></span>
          <button class="btn btn-ghost btn-sm" type="submit">Vai</button>
        </form>
        <?php if ($page < $totalPages): ?>
          <a class="btn btn-ghost btn-sm" href="<?= e($pageHref($page + 1)) ?>">Successiva</a>
        <?php endif; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</section>
