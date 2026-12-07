<?php
/** @var list<array<string, mixed>> $posts */
$posts = is_array($posts ?? null) ? $posts : [];
$query = (string) ($query ?? '');
$stato = (string) ($stato ?? 'attivi');
if (!in_array($stato, ['attivi', 'nascosti', 'tutti'], true)) {
    $stato = 'attivi';
}
$vista = (string) ($vista ?? 'griglia');
if ($vista === 'riquadri') {
    $vista = 'griglia';
}
if (!in_array($vista, ['griglia', 'elenco'], true)) {
    $vista = 'griglia';
}
$perPage = (int) ($perPage ?? 25);
$page = max(1, (int) ($page ?? 1));
$totalRows = (int) ($totalRows ?? count($posts));
$totalPages = max(1, (int) ($totalPages ?? 1));
$currentUserId = (int) ($currentUserId ?? 0);
$canEdit = !empty($canEdit);
$readNotices = is_array($readNotices ?? null) ? $readNotices : [];
$readersByPost = is_array($readersByPost ?? null) ? $readersByPost : [];
$attachmentsByPost = is_array($attachmentsByPost ?? null) ? $attachmentsByPost : [];

$queryBase = array_filter([
    'q' => $query !== '' ? $query : null,
    'stato' => $stato !== 'attivi' ? $stato : null,
    'vista' => $vista !== 'griglia' ? $vista : null,
    'per_page' => $perPage !== 25 ? (string) $perPage : null,
], static fn ($v) => $v !== null && $v !== '');
$pageHref = static function (int $target) use ($queryBase): string {
    $params = $queryBase;
    if ($target > 1) {
        $params['page'] = (string) $target;
    }

    return '/app/bacheca' . ($params !== [] ? '?' . http_build_query($params) : '');
};
$vistaHref = static function (string $target) use ($query, $stato, $perPage): string {
    $params = array_filter([
        'q' => $query !== '' ? $query : null,
        'stato' => $stato !== 'attivi' ? $stato : null,
        'vista' => $target !== 'griglia' ? $target : null,
        'per_page' => $perPage !== 25 ? (string) $perPage : null,
    ], static fn ($v) => $v !== null && $v !== '');

    return '/app/bacheca' . ($params !== [] ? '?' . http_build_query($params) : '');
};
$hasFilters = $query !== '' || $stato !== 'attivi' || $perPage !== 25;
$emptyMsg = match (true) {
    $query !== '' => 'Nessun post-it con questa ricerca.',
    $stato === 'nascosti' => 'Nessun post-it nascosto.',
    default => 'La bacheca è vuota. Aggiungi il primo post-it.',
};

$boardActions = static function (int $pid, bool $canManage, bool $hidden): void {
    ?>
    <div class="row-actions board-note-actions">
      <a class="btn btn-ghost btn-sm board-action" href="/app/bacheca/<?= $pid ?>" title="Visualizza"><?= icon('sticky', 'btn-icon board-ico') ?> <span class="board-action-label">Visualizza</span></a>
      <?php if ($canManage): ?>
        <a class="btn btn-ghost btn-sm board-action" href="/app/bacheca/<?= $pid ?>/modifica" title="Modifica"><?= icon('pencil', 'btn-icon board-ico') ?> <span class="board-action-label">Modifica</span></a>
        <?php if ($hidden): ?>
          <form method="post" action="/app/bacheca/<?= $pid ?>/mostra">
            <?= csrf_field() ?>
            <button class="btn btn-ghost btn-sm board-action" type="submit" title="Mostra Post-it"><?= icon('eye', 'btn-icon board-ico') ?> <span class="board-action-label">Mostra</span></button>
          </form>
        <?php else: ?>
          <form method="post" action="/app/bacheca/<?= $pid ?>/nascondi">
            <?= csrf_field() ?>
            <button class="btn btn-ghost btn-sm board-action" type="submit" title="Nascondi Post-it"><?= icon('eye-off', 'btn-icon board-ico') ?> <span class="board-action-label">Nascondi</span></button>
          </form>
        <?php endif; ?>
        <form method="post" action="/app/bacheca/<?= $pid ?>/elimina" data-confirm="Spostare questo post-it nel cestino?">
          <?= csrf_field() ?>
          <button class="btn btn-ghost btn-sm board-action" type="submit" title="Elimina"><?= icon('trash', 'btn-icon board-ico') ?> <span class="board-action-label">Elimina</span></button>
        </form>
      <?php endif; ?>
    </div>
    <?php
};

$readBadge = static function (bool $mine, bool $shared, int $readerCount, string $readerTip): void {
    if (!($mine && $shared)) {
        return;
    }
    ?>
    <span
      class="board-read-badge<?= $readerCount === 0 ? ' is-empty' : '' ?>"
      tabindex="0"
      title="<?= e($readerTip) ?>"
      aria-label="<?= e($readerTip) ?>"
      data-tip="<?= e($readerTip) ?>"
    >
      <?= icon('eye', 'btn-icon board-ico') ?>
      <span class="board-read-count"><?= $readerCount ?></span>
    </span>
    <?php
};
?>
<div class="page-action page-action-mobile-sticky">
  <?php if ($canEdit): ?>
    <a class="btn btn-accent" href="/app/bacheca/nuovo"><?= icon('plus', 'btn-icon') ?> Nuovo post-it</a>
  <?php endif; ?>
</div>

<?php if ($readNotices !== []): ?>
  <section class="card board-notices">
    <h2>Letture recenti</h2>
    <ul class="board-notice-list">
      <?php foreach ($readNotices as $notice):
        $when = (string) ($notice['read_at'] ?? '');
        $whenLabel = $when !== '' ? date('d/m/Y H:i', strtotime($when) ?: time()) : '';
      ?>
        <li>
          <strong><?= e((string) $notice['reader_name']) ?></strong>
          ha letto
          <a href="/app/bacheca/<?= (int) $notice['post_id'] ?>">«<?= e((string) $notice['title']) ?>»</a>
          <?php if ($whenLabel !== ''): ?><span class="muted"> · <?= e($whenLabel) ?></span><?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>
<?php endif; ?>

<section class="card">
  <div class="section-head">
    <div>
      <h2>Bacheca</h2>
      <p class="muted">Post-it per l’azienda. Di default sono condivisi; puoi renderli privati. Il numero nel menu indica i post-it condivisi ancora da leggere.</p>
    </div>
  </div>

  <form class="form filters" method="get" action="/app/bacheca">
    <?php if ($vista !== 'griglia'): ?>
      <input type="hidden" name="vista" value="<?= e($vista) ?>">
    <?php endif; ?>
    <div class="deadline-search-row">
      <div class="field" style="margin:0;flex:1;min-width:160px">
        <label for="board-q">Cerca</label>
        <input id="board-q" type="search" name="q" value="<?= e($query) ?>" placeholder="Titolo o testo…">
      </div>
      <div class="field" style="margin:0">
        <label for="board-stato">Visualizza</label>
        <select id="board-stato" name="stato" data-auto-submit>
          <option value="attivi" <?= $stato === 'attivi' ? 'selected' : '' ?>>Post-it attivi</option>
          <option value="nascosti" <?= $stato === 'nascosti' ? 'selected' : '' ?>>Post-it nascosti</option>
          <option value="tutti" <?= $stato === 'tutti' ? 'selected' : '' ?>>Tutti</option>
        </select>
      </div>
      <div class="field" style="margin:0">
        <label for="board-per-page">Per pagina</label>
        <select id="board-per-page" name="per_page" data-auto-submit>
          <?php foreach (per_page_choices() as $n): ?>
            <option value="<?= $n ?>" <?= $perPage === $n ? 'selected' : '' ?>><?= e(per_page_label($n)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="deadline-search-actions">
        <button class="btn btn-primary btn-sm" type="submit"><?= icon('search', 'btn-icon') ?> Cerca</button>
        <?php if ($hasFilters): ?>
          <a class="btn btn-ghost btn-sm" href="/app/bacheca<?= $vista !== 'griglia' ? '?vista=' . e($vista) : '' ?>">Azzera</a>
        <?php endif; ?>
      </div>
    </div>
  </form>

  <div class="board-toolbar">
    <p class="muted board-result-meta" style="margin:0">
      <?php if ($totalRows > 0): ?>
        <?= $totalRows ?> risultat<?= $totalRows === 1 ? 'o' : 'i' ?>
        <?php if ($totalPages > 1): ?> · pagina <?= $page ?>/<?= $totalPages ?><?php endif; ?>
      <?php else: ?>
        0 risultati
      <?php endif; ?>
    </p>
    <div class="row-actions board-vista-toggle">
      <a class="btn btn-sm<?= $vista === 'griglia' ? ' btn-primary' : ' btn-ghost' ?>" href="<?= e($vistaHref('griglia')) ?>" title="Vista griglia"><?= icon('grid', 'btn-icon board-ico') ?> Griglia</a>
      <a class="btn btn-sm<?= $vista === 'elenco' ? ' btn-primary' : ' btn-ghost' ?>" href="<?= e($vistaHref('elenco')) ?>" title="Vista elenco"><?= icon('list', 'btn-icon board-ico') ?> Elenco</a>
    </div>
  </div>

  <?php if ($posts === []): ?>
    <p class="muted" style="margin-top:16px"><?= e($emptyMsg) ?></p>
  <?php elseif ($vista === 'elenco'): ?>
    <ul class="board-list">
      <?php foreach ($posts as $post):
        $pid = (int) ($post['id'] ?? 0);
        $mine = (int) ($post['user_id'] ?? 0) === $currentUserId;
        $shared = (int) ($post['shared_with_family'] ?? 0) === 1;
        $hidden = (int) ($post['is_hidden'] ?? 0) === 1;
        $color = (string) ($post['color'] ?? '#F7E9A0');
        $title = trim((string) ($post['title'] ?? ''));
        $body = trim((string) ($post['body'] ?? ''));
        $atts = is_array($attachmentsByPost[$pid] ?? null) ? $attachmentsByPost[$pid] : [];
        $readers = is_array($readersByPost[$pid] ?? null) ? $readersByPost[$pid] : [];
        $updated = (string) ($post['updated_at'] ?? $post['created_at'] ?? '');
        $updatedLabel = $updated !== '' ? date('d/m/Y H:i', strtotime($updated) ?: time()) : '';
        $readerNames = array_values(array_filter(array_map(
            static fn (array $r): string => trim((string) ($r['name'] ?? '')),
            $readers
        ), static fn (string $n): bool => $n !== ''));
        $readerCount = count($readerNames);
        $readerTip = $readerCount > 0
            ? ('Letto da: ' . implode(', ', $readerNames))
            : 'Non ancora letto da nessuno';
        $preview = $body !== '' ? mb_substr(preg_replace('/\s+/u', ' ', $body) ?? $body, 0, 120) : '';
        if ($preview !== '' && mb_strlen($body) > 120) {
            $preview .= '…';
        }
      ?>
        <li class="board-list-item<?= $hidden ? ' is-hidden' : '' ?>">
          <span class="board-list-swatch" style="background: <?= e($color) ?>" aria-hidden="true"></span>
          <div class="board-list-main">
            <div class="board-list-title-row">
              <strong><?= e($title !== '' ? $title : 'Post-it') ?></strong>
              <?php $readBadge($mine, $shared, $readerCount, $readerTip); ?>
            </div>
            <p class="muted board-note-meta">
              <?= $mine ? 'Tuo' : e((string) ($post['owner_name'] ?? 'Collega')) ?>
              <?php if ($shared): ?> · Condiviso<?php else: ?> · Privato<?php endif; ?>
              <?php if ($hidden): ?> · Nascosto<?php endif; ?>
              <?php if ($updatedLabel !== ''): ?> · <?= e($updatedLabel) ?><?php endif; ?>
              <?php if ($atts !== []): ?> · <?= count($atts) ?> allegat<?= count($atts) === 1 ? 'o' : 'i' ?><?php endif; ?>
            </p>
            <?php if ($preview !== ''): ?>
              <p class="board-list-preview"><?= e($preview) ?></p>
            <?php endif; ?>
          </div>
          <?php $boardActions($pid, company_can_manage($post, 'board', $currentUserId), $hidden); ?>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php else: ?>
    <div class="board-grid board-vista-griglia">
      <?php foreach ($posts as $post):
        $pid = (int) ($post['id'] ?? 0);
        $mine = (int) ($post['user_id'] ?? 0) === $currentUserId;
        $shared = (int) ($post['shared_with_family'] ?? 0) === 1;
        $hidden = (int) ($post['is_hidden'] ?? 0) === 1;
        $color = (string) ($post['color'] ?? '#F7E9A0');
        $title = trim((string) ($post['title'] ?? ''));
        $body = trim((string) ($post['body'] ?? ''));
        $atts = is_array($attachmentsByPost[$pid] ?? null) ? $attachmentsByPost[$pid] : [];
        $readers = is_array($readersByPost[$pid] ?? null) ? $readersByPost[$pid] : [];
        $updated = (string) ($post['updated_at'] ?? $post['created_at'] ?? '');
        $updatedLabel = $updated !== '' ? date('d/m/Y H:i', strtotime($updated) ?: time()) : '';
        $readerNames = array_values(array_filter(array_map(
            static fn (array $r): string => trim((string) ($r['name'] ?? '')),
            $readers
        ), static fn (string $n): bool => $n !== ''));
        $readerCount = count($readerNames);
        $readerTip = $readerCount > 0
            ? ('Letto da: ' . implode(', ', $readerNames))
            : 'Non ancora letto da nessuno';
      ?>
        <article class="board-note<?= $hidden ? ' is-hidden' : '' ?>" style="--note-color: <?= e($color) ?>">
          <div class="board-note-top">
            <div class="board-note-heading">
              <div class="board-note-heading-text">
                <?php if ($title !== ''): ?><h3><?= e($title) ?></h3><?php endif; ?>
                <p class="muted board-note-meta">
                  <?= $mine ? 'Tuo' : e((string) ($post['owner_name'] ?? 'Collega')) ?>
                  <?php if ($shared): ?> · Condiviso<?php else: ?> · Privato<?php endif; ?>
                  <?php if ($hidden): ?> · Nascosto<?php endif; ?>
                  <?php if ($updatedLabel !== ''): ?> · <?= e($updatedLabel) ?><?php endif; ?>
                </p>
              </div>
              <?php $readBadge($mine, $shared, $readerCount, $readerTip); ?>
            </div>
          </div>
          <?php if ($body !== ''): ?>
            <div class="board-note-body is-rich"><?= rich_text($body) ?></div>
          <?php endif; ?>
          <?php if ($atts !== []): ?>
            <ul class="board-att-list">
              <?php foreach ($atts as $att): ?>
                <li>
                  <a href="<?= e((string) ($att['path'] ?? '#')) ?>" target="_blank" rel="noopener">
                    <?= icon('page', 'btn-icon board-ico') ?> <?= e((string) ($att['original_name'] ?? 'File')) ?>
                  </a>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
          <?php $boardActions($pid, company_can_manage($post, 'board', $currentUserId), $hidden); ?>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if ($posts !== [] && $totalPages > 1): ?>
    <div class="deadline-pager" style="margin-top:16px">
      <?php if ($page > 1): ?>
        <a class="btn btn-ghost btn-sm" href="<?= e($pageHref($page - 1)) ?>">Precedente</a>
      <?php endif; ?>
      <span class="muted">Pagina <?= $page ?> di <?= $totalPages ?></span>
      <?php if ($page < $totalPages): ?>
        <a class="btn btn-ghost btn-sm" href="<?= e($pageHref($page + 1)) ?>">Successiva</a>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</section>
