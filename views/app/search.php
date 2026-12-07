<?php
$q = (string) ($q ?? '');
$tipo = (string) ($tipo ?? '');
$tokens = is_array($tokens ?? null) ? $tokens : [];
$counts = is_array($counts ?? null) ? $counts : [];
$total = (int) ($total ?? 0);
$grouped = is_array($grouped ?? null) ? $grouped : [];
$typeLabels = is_array($typeLabels ?? null) ? $typeLabels : [];
$page = max(1, (int) ($page ?? 1));
$perPage = (int) ($perPage ?? 25);
$totalPages = max(1, (int) ($totalPages ?? 1));
$totalRows = (int) ($totalRows ?? 0);

$queryBase = array_filter([
    'q' => $q !== '' ? $q : null,
    'tipo' => $tipo !== '' ? $tipo : null,
    'per_page' => $perPage !== 25 ? (string) $perPage : null,
], static fn ($v) => $v !== null && $v !== '');

$pageHref = static function (int $target) use ($queryBase): string {
    $query = $queryBase;
    if ($target > 1) {
        $query['page'] = (string) $target;
    }
    $qs = http_build_query($query);

    return '/app/cerca' . ($qs !== '' ? '?' . $qs : '');
};

$filterHref = static function (?string $type) use ($q, $perPage): string {
    $query = array_filter([
        'q' => $q !== '' ? $q : null,
        'tipo' => ($type !== null && $type !== '') ? $type : null,
        'per_page' => $perPage !== 25 ? (string) $perPage : null,
    ], static fn ($v) => $v !== null && $v !== '');
    $qs = http_build_query($query);

    return '/app/cerca' . ($qs !== '' ? '?' . $qs : '');
};
?>
<section class="search-page">
  <div class="section-head">
    <div>
      <p class="eyebrow">Everything</p>
      <h1>Cerca in tutto</h1>
      <p class="lede muted">Rubrica, documenti, scadenze, calendario, magazzino e le altre sezioni a cui hai accesso.</p>
    </div>
    <a class="btn btn-ghost" href="/app"><?= icon('home', 'btn-icon') ?> Dashboard</a>
  </div>

  <form class="card search-form" method="get" action="/app/cerca" role="search">
    <div class="search-form-row">
      <label class="sr-only" for="search-q">Cosa cerchi</label>
      <input
        id="search-q"
        class="search-input"
        type="search"
        name="q"
        value="<?= e($q) ?>"
        placeholder="Cerca qualsiasi cosa…"
        autocomplete="off"
        maxlength="200"
        autofocus
      >
      <?php if ($tipo !== ''): ?>
        <input type="hidden" name="tipo" value="<?= e($tipo) ?>">
      <?php endif; ?>
      <label class="sr-only" for="search-per-page">Per pagina</label>
      <select id="search-per-page" name="per_page" aria-label="Risultati per pagina">
        <?php foreach (per_page_choices() as $n): ?>
          <option value="<?= $n ?>" <?= $perPage === $n ? 'selected' : '' ?>><?= e(per_page_label($n)) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-accent" type="submit"><?= icon('search', 'btn-icon') ?> Cerca</button>
    </div>
  </form>

  <?php if ($q === ''): ?>
    <p class="muted search-empty">Digita una o più parole e premi Invio. La ricerca è indipendente da maiuscole e accenti; più parole vanno in AND.</p>
  <?php else: ?>
    <div class="search-summary">
      <p>
        <strong><?= (int) $total ?></strong> risultat<?= $total === 1 ? 'o' : 'i' ?>
        per «<?= e($q) ?>»
        <?php if ($tipo !== '' && isset($typeLabels[$tipo])): ?>
          · filtro <strong><?= e($typeLabels[$tipo]) ?></strong>
        <?php endif; ?>
        <?php if ($totalPages > 1): ?>
          · pagina <?= (int) $page ?>/<?= (int) $totalPages ?>
        <?php endif; ?>
      </p>
    </div>

    <?php if ($counts !== []): ?>
      <nav class="search-type-filters" aria-label="Filtra per tipo">
        <a class="search-type-chip<?= $tipo === '' ? ' is-active' : '' ?>" href="<?= e($filterHref(null)) ?>">
          Tutti <span class="search-type-count"><?= (int) $total ?></span>
        </a>
        <?php foreach ($typeLabels as $key => $label): ?>
          <?php if (!isset($counts[$key]) || (int) $counts[$key] < 1) {
              continue;
          } ?>
          <a class="search-type-chip<?= $tipo === $key ? ' is-active' : '' ?>" href="<?= e($filterHref($key)) ?>">
            <?= e($label) ?> <span class="search-type-count"><?= (int) $counts[$key] ?></span>
          </a>
        <?php endforeach; ?>
      </nav>
    <?php endif; ?>

    <?php if ($totalRows === 0): ?>
      <p class="muted search-empty">Nessun risultato. Prova con altre parole o togli il filtro per tipo.</p>
    <?php else: ?>
      <?php foreach ($grouped as $type => $rows): ?>
        <?php
        $label = $typeLabels[$type] ?? $type;
        $typeCount = (int) ($counts[$type] ?? count($rows));
        ?>
        <section class="card search-group" aria-labelledby="search-group-<?= e($type) ?>">
          <div class="section-head search-group-head">
            <h2 id="search-group-<?= e($type) ?>"><?= e($label) ?></h2>
            <span class="muted"><?= $typeCount ?> risultat<?= $typeCount === 1 ? 'o' : 'i' ?></span>
          </div>
          <ul class="search-results" role="list">
            <?php foreach ($rows as $item): ?>
              <li class="search-result">
                <a class="search-result-link" href="<?= e((string) ($item['url'] ?? '/app')) ?>">
                  <span class="search-result-title"><?= e((string) ($item['title'] ?? '')) ?></span>
                  <?php if (trim((string) ($item['match_field'] ?? '')) !== ''): ?>
                    <span class="search-result-field muted">Campo: <?= e((string) $item['match_field']) ?></span>
                  <?php endif; ?>
                  <?php if (trim((string) ($item['meta'] ?? '')) !== ''): ?>
                    <span class="search-result-meta muted"><?= e((string) $item['meta']) ?></span>
                  <?php endif; ?>
                  <?php if (trim((string) ($item['excerpt'] ?? '')) !== ''): ?>
                    <span class="search-result-excerpt"><?= $item['excerpt_html'] ?? e((string) $item['excerpt']) ?></span>
                  <?php endif; ?>
                </a>
              </li>
            <?php endforeach; ?>
          </ul>
        </section>
      <?php endforeach; ?>

      <?php if ($totalPages > 1): ?>
        <nav class="deadline-pager" aria-label="Paginazione ricerca">
          <?php if ($page > 1): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e($pageHref($page - 1)) ?>">Precedente</a>
          <?php endif; ?>
          <form class="deadline-pager-goto" method="get" action="/app/cerca">
            <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>
            <?php if ($tipo !== ''): ?><input type="hidden" name="tipo" value="<?= e($tipo) ?>"><?php endif; ?>
            <?php if ($perPage !== 25): ?><input type="hidden" name="per_page" value="<?= (int) $perPage ?>"><?php endif; ?>
            <label class="deadline-pager-label" for="search-page-goto">Pagina</label>
            <input id="search-page-goto" class="deadline-pager-input" type="number" name="page" min="1" max="<?= (int) $totalPages ?>" step="1" value="<?= (int) $page ?>" inputmode="numeric" aria-label="Vai alla pagina">
            <button class="btn btn-ghost btn-sm" type="submit">Vai</button>
          </form>
          <?php if ($page < $totalPages): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e($pageHref($page + 1)) ?>">Successiva</a>
          <?php endif; ?>
        </nav>
      <?php endif; ?>
    <?php endif; ?>
  <?php endif; ?>
</section>
