<?php
$kind = (string) ($kind ?? 'quote');
$basePath = (string) ($basePath ?? '/app/preventivi');
$items = is_array($items ?? null) ? $items : [];
$q = (string) ($q ?? '');
$statusFilter = (string) ($statusFilter ?? '');
$invoiceTypeFilter = (string) ($invoiceTypeFilter ?? '');
$from = (string) ($from ?? '');
$to = (string) ($to ?? '');
$perPage = (int) ($perPage ?? 25);
$page = (int) ($page ?? 1);
$totalPages = (int) ($totalPages ?? 1);
$totalRows = (int) ($totalRows ?? 0);
$currentUserId = (int) ($currentUserId ?? 0);
$canEdit = !empty($canEdit);
$printUrl = (string) ($printUrl ?? ($basePath . '?stampa=1'));
$isInvoice = $kind === 'invoice';
$isQuote = $kind === 'quote';
$isDdt = $kind === 'ddt';
$queryBase = array_filter([
    'q' => $q !== '' ? $q : null,
    'stato' => $statusFilter !== '' ? $statusFilter : null,
    'tipo' => $isInvoice && $invoiceTypeFilter !== '' ? $invoiceTypeFilter : null,
    'dal' => $from !== '' ? $from : null,
    'al' => $to !== '' ? $to : null,
    'per_page' => $perPage !== 25 ? (string) $perPage : null,
], static fn ($v) => $v !== null && $v !== '');
$pageHref = static function (int $target) use ($basePath, $queryBase): string {
    $query = $queryBase;
    if ($target > 1) {
        $query['page'] = (string) $target;
    }

    return $basePath . ($query !== [] ? '?' . http_build_query($query) : '');
};
$statuses = ['bozza' => 'Bozza', 'inviato' => 'Inviato', 'confermato' => 'Confermato', 'pagato' => 'Pagato', 'annullato' => 'Annullato', 'emessa' => 'Emessa', 'sdi_scartata' => 'Scartata SDI'];
$hasFilters = $q !== '' || $statusFilter !== '' || ($isInvoice && $invoiceTypeFilter !== '') || $from !== '' || $to !== '' || $perPage !== 25;
$chartSeries = is_array($chartSeries ?? null) ? $chartSeries : [];
$chartStatus = is_array($chartStatus ?? null) ? $chartStatus : [];
$isOrder = $kind === 'order';
$showCharts = $isInvoice || $isOrder;
$chartKey = $isInvoice ? 'fatture' : 'ordini';
$chartLead = $isInvoice ? 'Andamento delle fatture filtrate' : 'Andamento degli ordini filtrati';
$chartEmpty = $isInvoice ? 'Nessuna fattura con i filtri attuali.' : 'Nessun ordine con i filtri attuali.';
$chartLineAria = $isInvoice ? 'Andamento importo fatture filtrate per mese' : 'Andamento importo ordini filtrati per mese';
$chartPieAria = $isInvoice ? 'Ripartizione per stato delle fatture filtrate' : 'Ripartizione per stato degli ordini filtrati';
?>
<div class="page-action page-action-mobile-sticky">
  <?php if ($canEdit): ?>
    <a class="btn btn-accent" href="<?= e($basePath) ?>/nuovo"><?= icon('plus', 'btn-icon') ?> <?= $isInvoice ? 'Nuova fattura' : 'Nuovo' ?></a>
  <?php endif; ?>
  <?php if ($isInvoice): ?>
    <a class="btn btn-ghost" href="/app/fatture/scadenzario">Scadenzario clienti</a>
  <?php endif; ?>
  <?php if ($isDdt && $canEdit): ?>
    <a class="btn btn-ghost" href="/app/ddt/accorpa">Accorpa in fattura</a>
  <?php endif; ?>
  <?php if ($isInvoice && !empty($sdiVisible)): ?>
    <a class="btn btn-ghost" href="/app/fatture/sdi">SDI</a>
  <?php endif; ?>
</div>
<?php if ($showCharts): ?>
<section class="card chart-panel" data-chart-panel="<?= e($chartKey) ?>" style="margin-bottom:18px">
  <div class="section-head chart-panel-head">
    <div>
      <h2>Andamento</h2>
      <p class="muted"><?= e($chartLead) ?><?= $hasFilters ? ' (filtri attivi)' : '' ?>.</p>
    </div>
    <?php require __DIR__ . '/../partials/chart-panel-toggle.php'; ?>
  </div>
  <div data-chart-body id="chart-body-<?= e($chartKey) ?>">
    <div class="grid-2 chart-panel-grid">
      <div>
        <h3 class="chart-subhead">Importo ivato per mese</h3>
        <?php
          $points = [];
          foreach ($chartSeries as $row) {
              $points[] = [
                  'label' => (string) ($row['label'] ?? ''),
                  'a' => (float) ($row['a'] ?? 0),
                  'b' => 0.0,
              ];
          }
          $labelA = 'Importo ivato';
          $labelB = '';
          $aria = $chartLineAria;
          $dual = false;
          $formatValue = static fn (float $v): string => money($v);
          require __DIR__ . '/../partials/line-trend-chart.php';
        ?>
      </div>
      <div>
        <h3 class="chart-subhead">Ripartizione per stato</h3>
        <?php if ($chartStatus === []): ?>
          <p class="muted"><?= e($chartEmpty) ?></p>
        <?php else:
          $slices = $chartStatus;
          $aria = $chartPieAria;
          $formatValue = static fn (float $v): string => money($v);
          require __DIR__ . '/../partials/pie-chart.php';
        endif; ?>
      </div>
    </div>
  </div>
</section>
<?php endif; ?>
<section class="card">
  <form class="filters" method="get" action="<?= e($basePath) ?>" id="commercial-filters">
    <div class="deadline-search-layout">
      <div class="deadline-search-row">
        <div class="field" style="margin:0">
          <label for="doc-q">Cerca</label>
          <input id="doc-q" name="q" value="<?= e($q) ?>" placeholder="Numero, cliente, note…" autocomplete="off">
        </div>
        <?php if ($isInvoice): ?>
          <div class="field" style="margin:0">
            <label for="doc-tipo">Tipo</label>
            <select id="doc-tipo" name="tipo">
              <option value="">Tutti</option>
              <?php foreach (\App\Models\CommercialDoc::INVOICE_TYPES as $value => $label): ?>
                <option value="<?= e($value) ?>" <?= $invoiceTypeFilter === $value ? 'selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>
        <div class="field" style="margin:0">
          <label for="doc-stato">Stato</label>
          <select id="doc-stato" name="stato">
            <option value="">Tutti</option>
            <?php foreach ($statuses as $value => $label): ?>
              <option value="<?= e($value) ?>" <?= $statusFilter === $value ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field" style="margin:0">
          <label for="doc-dal">Dal</label>
          <input id="doc-dal" type="date" name="dal" value="<?= e($from) ?>">
        </div>
        <div class="field" style="margin:0">
          <label for="doc-al">Al</label>
          <input id="doc-al" type="date" name="al" value="<?= e($to) ?>">
        </div>
      </div>
      <div class="deadline-search-row">
        <div class="field" style="margin:0">
          <label for="doc-per-page">Risultati per pagina</label>
          <select id="doc-per-page" name="per_page">
            <?php foreach (per_page_choices() as $n): ?>
              <option value="<?= $n ?>" <?= $perPage === $n ? 'selected' : '' ?>><?= e(per_page_label($n)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="deadline-search-actions">
          <button class="btn btn-primary btn-sm" type="submit"><?= icon('search', 'btn-icon') ?> Filtra</button>
          <a class="btn btn-ghost btn-sm" href="<?= e($printUrl) ?>" data-print-sheet data-print-form="#commercial-filters"><?= icon('print', 'btn-icon') ?> Stampa</a>
          <?php if ($hasFilters): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e($basePath) ?>">Azzera</a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </form>
  <?php if ($items === []): ?>
    <p class="muted" style="margin-top:14px">Nessun documento. <?php if ($canEdit): ?><a href="<?= e($basePath) ?>/nuovo">Creane uno</a>.<?php endif; ?></p>
  <?php else: ?>
    <div class="doc-list" style="margin-top:14px">
      <?php foreach ($items as $row): ?>
        <?php
          $rowType = \App\Models\CommercialDoc::normalizeInvoiceType('invoice', (string) ($row['invoice_type'] ?? 'fiscale')) ?: 'fiscale';
          $rowIsProforma = $isInvoice && $rowType === 'proforma';
          $rowIsFiscal = $isInvoice && $rowType === 'fiscale';
          $typeLabel = $isInvoice ? \App\Models\CommercialDoc::invoiceTypeLabel($row + ['kind' => 'invoice']) : '';
          $isOwner = (int) ($row['user_id'] ?? 0) === $currentUserId;
          $lines = \App\Models\CommercialDoc::decodeLines($row['lines_json'] ?? '[]');
          $totals = \App\Models\CommercialDoc::totals($lines);
          $currency = (string) ($row['currency'] ?? 'EUR');
          $number = trim((string) ($row['number'] ?? '')) !== '' ? (string) $row['number'] : ('#' . (int) $row['id']);
        ?>
        <article class="doc-card">
          <div class="doc-card-main">
            <span class="asset-icon"><?= icon('invoice') ?></span>
            <div class="doc-card-copy">
              <strong><?= e($number) ?> · <?= e((string) ($row['customer_name'] ?: 'Cliente')) ?></strong>
              <span class="muted">
                <?php if ($typeLabel !== ''): ?><span class="doc-type-pill<?= $rowIsProforma ? ' is-proforma' : ' is-fiscal' ?>"><?= e($typeLabel) ?></span> · <?php endif; ?>
                <?= e(date('d/m/Y', strtotime((string) $row['doc_date']) ?: time())) ?>
                · <?= e($statuses[(string) ($row['status'] ?? '')] ?? (string) ($row['status'] ?? '')) ?>
                · <?= e(money($totals['gross'], $currency)) ?>
                <?php if (!empty($row['owner_name']) && !$isOwner): ?> · <?= e((string) $row['owner_name']) ?><?php endif; ?>
              </span>
            </div>
            <div class="doc-card-amount">
              <strong><?= e(money($totals['gross'], $currency)) ?></strong>
              <span class="muted">ivato</span>
            </div>
          </div>
          <div class="row-actions doc-card-actions list-row-actions">
            <?php if ($isInvoice): ?>
              <?php
                $sharePdfUrl = $basePath . '/' . (int) $row['id'] . '?stampa=1';
                $sharePdfFilename = 'fattura-' . preg_replace('/[^A-Za-z0-9._-]+/', '-', $number) . '.pdf';
                $sharePdfTitle = 'Fattura ' . $number;
                require __DIR__ . '/../partials/sheet-share.php';
                $recordViewKind = 'invoice';
                $recordViewId = (int) $row['id'];
                require __DIR__ . '/../partials/record-view.php';
              ?>
            <?php else: ?>
              <a class="btn btn-ghost btn-sm btn-icon-only" href="<?= e($basePath . '/' . (int) $row['id']) ?>" title="Visualizza" aria-label="Visualizza"><?= icon('eye', 'btn-icon') ?></a>
            <?php endif; ?>
            <a class="btn btn-ghost btn-sm btn-icon-only" href="<?= e($basePath . '/' . (int) $row['id'] . '?stampa=1') ?>" data-print-sheet title="Stampa" aria-label="Stampa"><?= icon('print', 'btn-icon') ?></a>
            <button
              class="btn btn-ghost btn-sm btn-icon-only"
              type="button"
              data-email-doc
              data-email-action="<?= e($basePath . '/' . (int) $row['id'] . '/email') ?>"
              title="Invia via email"
              aria-label="Invia via email"
            ><?= icon('mail', 'btn-icon') ?></button>
            <?php if ($canEdit && !\App\Models\CommercialDoc::isLocked($row + ['kind' => $kind])): ?>
              <a class="btn btn-ghost btn-sm btn-icon-only" href="<?= e($basePath . '/' . (int) $row['id'] . '/modifica') ?>" title="Modifica" aria-label="Modifica"><?= icon('pencil', 'btn-icon') ?></a>
            <?php endif; ?>
            <?php if ($canEdit && $rowIsProforma): ?>
              <form method="post" action="<?= e($basePath . '/' . (int) $row['id'] . '/converti') ?>">
                <?= csrf_field() ?>
                <button class="btn btn-ghost btn-sm btn-icon-only" type="submit" data-confirm="Creare una fattura fiscale con gli stessi dati e la nota di saldo della pro forma?" title="Converti" aria-label="Converti"><?= icon('invoice', 'btn-icon') ?></button>
              </form>
            <?php endif; ?>
            <?php if ($canEdit && $isQuote): ?>
              <a class="btn btn-ghost btn-sm btn-icon-only" href="<?= e($basePath . '/' . (int) $row['id'] . '/converti?verso=order') ?>" title="Crea ordine" aria-label="Crea ordine"><?= icon('cart', 'btn-icon') ?></a>
              <form method="post" action="<?= e($basePath . '/' . (int) $row['id'] . '/converti') ?>">
                <?= csrf_field() ?>
                <button class="btn btn-ghost btn-sm btn-icon-only" type="submit" data-confirm="Creare una fattura con i dati di questo preventivo?" title="Crea fattura" aria-label="Crea fattura"><?= icon('invoice', 'btn-icon') ?></button>
              </form>
            <?php endif; ?>
            <?php if ($canEdit && in_array($kind, ['order', 'ddt'], true)): ?>
              <a class="btn btn-ghost btn-sm btn-icon-only" href="<?= e($basePath . '/' . (int) $row['id'] . '/converti') ?>" title="Converti" aria-label="Converti"><?= icon('invoice', 'btn-icon') ?></a>
            <?php endif; ?>
            <?php if ($rowIsFiscal && \App\Models\CommercialDoc::isIssued($row + ['kind' => 'invoice'])): ?>
              <a class="btn btn-ghost btn-sm btn-icon-only" href="<?= e($basePath . '/' . (int) $row['id'] . '/xml') ?>" title="XML" aria-label="XML"><?= icon('download', 'btn-icon') ?></a>
            <?php endif; ?>
            <?php if ($isOwner && $canEdit && !\App\Models\CommercialDoc::isLocked($row + ['kind' => $kind])): ?>
              <form method="post" action="<?= e($basePath . '/' . (int) $row['id'] . '/elimina') ?>">
                <?= csrf_field() ?>
                <button class="btn btn-ghost btn-sm btn-icon-only" type="submit" data-confirm="Eliminare questo documento?" title="Elimina" aria-label="Elimina"><?= icon('trash', 'btn-icon') ?></button>
              </form>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
    <?php if ($totalPages > 1): ?>
      <nav class="deadline-pager" style="margin-top:14px">
        <?php if ($page > 1): ?><a class="btn btn-ghost btn-sm" href="<?= e($pageHref($page - 1)) ?>">Precedente</a><?php endif; ?>
        <span class="muted">Pagina <?= (int) $page ?> / <?= (int) $totalPages ?> · <?= (int) $totalRows ?></span>
        <?php if ($page < $totalPages): ?><a class="btn btn-ghost btn-sm" href="<?= e($pageHref($page + 1)) ?>">Successiva</a><?php endif; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</section>
<template id="tpl-email-doc-csrf"><?= csrf_field() ?></template>
