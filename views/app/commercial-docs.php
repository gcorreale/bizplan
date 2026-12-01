<?php
$kind = (string) ($kind ?? 'quote');
$basePath = (string) ($basePath ?? '/app/preventivi');
$items = is_array($items ?? null) ? $items : [];
$q = (string) ($q ?? '');
$statusFilter = (string) ($statusFilter ?? '');
$from = (string) ($from ?? '');
$to = (string) ($to ?? '');
$perPage = (int) ($perPage ?? 25);
$page = (int) ($page ?? 1);
$totalPages = (int) ($totalPages ?? 1);
$totalRows = (int) ($totalRows ?? 0);
$currentUserId = (int) ($currentUserId ?? 0);
$queryBase = array_filter([
    'q' => $q !== '' ? $q : null,
    'stato' => $statusFilter !== '' ? $statusFilter : null,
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
$statuses = ['bozza' => 'Bozza', 'inviato' => 'Inviato', 'confermato' => 'Confermato', 'pagato' => 'Pagato', 'annullato' => 'Annullato'];
?>
<div class="page-action page-action-mobile-sticky">
  <a class="btn btn-accent" href="<?= e($basePath) ?>/nuovo"><?= icon('plus', 'btn-icon') ?> Nuovo</a>
</div>
<section class="card">
  <form class="filters" method="get" action="<?= e($basePath) ?>">
    <div class="deadline-search-layout">
      <div class="deadline-search-row">
        <div class="field" style="margin:0">
          <label for="doc-q">Cerca</label>
          <input id="doc-q" name="q" value="<?= e($q) ?>" placeholder="Numero, cliente, note…" autocomplete="off">
        </div>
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
          <?php if ($q !== '' || $statusFilter !== '' || $from !== '' || $to !== '' || $perPage !== 25): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e($basePath) ?>">Azzera</a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </form>
  <?php if ($items === []): ?>
    <p class="muted" style="margin-top:14px">Nessun documento. <a href="<?= e($basePath) ?>/nuovo">Creane uno</a>.</p>
  <?php else: ?>
    <div class="asset-list" style="margin-top:14px">
      <?php foreach ($items as $row): ?>
        <article class="asset-card">
          <div class="asset-main">
            <span class="asset-icon"><?= icon('invoice') ?></span>
            <span class="asset-copy">
              <strong><?= e(trim((string) ($row['number'] ?? '')) !== '' ? (string) $row['number'] : ('#' . (int) $row['id'])) ?> · <?= e((string) ($row['customer_name'] ?: 'Cliente')) ?></strong>
              <span class="muted">
                <?= e(date('d/m/Y', strtotime((string) $row['doc_date']) ?: time())) ?>
                · <?= e($statuses[(string) ($row['status'] ?? '')] ?? (string) ($row['status'] ?? '')) ?>
                · <?= e(money((float) ($row['total_amount'] ?? 0), (string) ($row['currency'] ?? 'EUR'))) ?>
              </span>
            </span>
          </div>
          <?php if ((int) ($row['user_id'] ?? 0) === $currentUserId): ?>
            <div class="row-actions">
              <a class="btn btn-ghost btn-sm" href="<?= e($basePath . '/' . (int) $row['id'] . '/modifica') ?>"><?= icon('pencil', 'btn-icon') ?> Modifica</a>
              <form method="post" action="<?= e($basePath . '/' . (int) $row['id'] . '/elimina') ?>">
                <?= csrf_field() ?>
                <button class="btn btn-ghost btn-sm" type="submit" data-confirm="Eliminare questo documento?"><?= icon('trash', 'btn-icon') ?> Elimina</button>
              </form>
            </div>
          <?php endif; ?>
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
