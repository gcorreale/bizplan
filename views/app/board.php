<?php
/** @var list<array<string, mixed>> $posts */
$posts = is_array($posts ?? null) ? $posts : [];
$query = (string) ($query ?? '');
$currentUserId = (int) ($currentUserId ?? 0);
$canEdit = !empty($canEdit);
$readNotices = is_array($readNotices ?? null) ? $readNotices : [];
$readersByPost = is_array($readersByPost ?? null) ? $readersByPost : [];
$attachmentsByPost = is_array($attachmentsByPost ?? null) ? $attachmentsByPost : [];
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
    <div class="deadline-search-row">
      <div class="field" style="margin:0;flex:1;min-width:160px">
        <label for="board-q">Cerca</label>
        <input id="board-q" type="search" name="q" value="<?= e($query) ?>" placeholder="Titolo o testo…">
      </div>
      <div class="deadline-search-actions">
        <button class="btn btn-primary btn-sm" type="submit"><?= icon('search', 'btn-icon') ?> Cerca</button>
        <?php if ($query !== ''): ?>
          <a class="btn btn-ghost btn-sm" href="/app/bacheca">Azzera</a>
        <?php endif; ?>
      </div>
    </div>
  </form>

  <?php if ($posts === []): ?>
    <p class="muted" style="margin-top:16px"><?= $query !== '' ? 'Nessun post-it con questa ricerca.' : 'La bacheca è vuota. Aggiungi il primo post-it.' ?></p>
  <?php else: ?>
    <div class="board-grid">
      <?php foreach ($posts as $post):
        $pid = (int) ($post['id'] ?? 0);
        $mine = (int) ($post['user_id'] ?? 0) === $currentUserId;
        $shared = (int) ($post['shared_with_family'] ?? 0) === 1;
        $color = (string) ($post['color'] ?? '#F7E9A0');
        $title = trim((string) ($post['title'] ?? ''));
        $body = trim((string) ($post['body'] ?? ''));
        $atts = is_array($attachmentsByPost[$pid] ?? null) ? $attachmentsByPost[$pid] : [];
        $readers = is_array($readersByPost[$pid] ?? null) ? $readersByPost[$pid] : [];
        $updated = (string) ($post['updated_at'] ?? $post['created_at'] ?? '');
        $updatedLabel = $updated !== '' ? date('d/m/Y H:i', strtotime($updated) ?: time()) : '';
      ?>
        <article class="board-note" style="--note-color: <?= e($color) ?>">
          <div class="board-note-top">
            <?php if ($title !== ''): ?><h3><?= e($title) ?></h3><?php endif; ?>
            <p class="muted board-note-meta">
              <?= $mine ? 'Tuo' : e((string) ($post['owner_name'] ?? 'Collega')) ?>
              <?php if ($shared): ?> · Condiviso<?php else: ?> · Privato<?php endif; ?>
              <?php if ($updatedLabel !== ''): ?> · <?= e($updatedLabel) ?><?php endif; ?>
            </p>
          </div>
          <?php if ($body !== ''): ?>
            <p class="board-note-body"><?= nl2br(e($body)) ?></p>
          <?php endif; ?>
          <?php if ($atts !== []): ?>
            <ul class="board-att-list">
              <?php foreach ($atts as $att): ?>
                <li>
                  <a href="<?= e((string) ($att['path'] ?? '#')) ?>" target="_blank" rel="noopener">
                    <?= icon('page', 'btn-icon') ?> <?= e((string) ($att['original_name'] ?? 'File')) ?>
                  </a>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
          <?php if ($mine && $shared): ?>
            <p class="board-readers">
              <?php if ($readers === []): ?>
                <span class="muted">Non ancora letto da nessuno</span>
              <?php else: ?>
                Letto da:
                <?= e(implode(', ', array_map(static fn (array $r): string => (string) ($r['name'] ?? ''), $readers))) ?>
              <?php endif; ?>
            </p>
          <?php endif; ?>
          <div class="row-actions board-note-actions">
            <a class="btn btn-ghost btn-sm" href="/app/bacheca/<?= $pid ?>"><?= icon('eye', 'btn-icon') ?> Apri</a>
            <?php if ($mine && $canEdit): ?>
              <a class="btn btn-ghost btn-sm" href="/app/bacheca/<?= $pid ?>/modifica"><?= icon('pencil', 'btn-icon') ?> Modifica</a>
              <form method="post" action="/app/bacheca/<?= $pid ?>/elimina" data-confirm="Eliminare questo post-it?">
                <?= csrf_field() ?>
                <button class="btn btn-ghost btn-sm" type="submit"><?= icon('trash', 'btn-icon') ?> Elimina</button>
              </form>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
