<?php
$post = is_array($post ?? null) ? $post : [];
$attachments = is_array($attachments ?? null) ? $attachments : [];
$readers = is_array($readers ?? null) ? $readers : [];
$canEdit = !empty($canEdit);
$currentUserId = (int) ($currentUserId ?? 0);
$title = trim((string) ($post['title'] ?? ''));
$body = trim((string) ($post['body'] ?? ''));
$color = (string) ($post['color'] ?? '#F7E9A0');
$shared = (int) ($post['shared_with_family'] ?? 0) === 1;
$hidden = (int) ($post['is_hidden'] ?? 0) === 1;
$mine = (int) ($post['user_id'] ?? 0) === $currentUserId;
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
<section class="card">
  <p><a href="/app/bacheca">← Bacheca</a></p>
  <article class="board-note board-note-full board-note-<?= e(strtoupper(ltrim($color, '#'))) ?><?= $hidden ? ' is-hidden' : '' ?>">
    <div class="section-head">
      <div>
        <div class="board-note-heading">
          <div class="board-note-heading-text">
            <h2><?= e($title !== '' ? $title : 'Post-it') ?></h2>
            <p class="muted">
              <?= $mine ? 'Tuo' : e((string) ($post['owner_name'] ?? 'Collega')) ?>
              <?php if ($shared): ?> · Condiviso con l’azienda<?php else: ?> · Privato<?php endif; ?>
              <?php if ($hidden): ?> · Nascosto<?php endif; ?>
              <?php if ($updatedLabel !== ''): ?> · <?= e($updatedLabel) ?><?php endif; ?>
            </p>
          </div>
          <?php if ($mine && $shared): ?>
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
          <?php endif; ?>
        </div>
      </div>
      <?php if ($canEdit): ?>
        <div class="row-actions">
          <a class="btn btn-primary btn-sm" href="/app/bacheca/<?= (int) $post['id'] ?>/modifica"><?= icon('pencil', 'btn-icon board-ico') ?> Modifica</a>
          <?php if ($hidden): ?>
            <form method="post" action="/app/bacheca/<?= (int) $post['id'] ?>/mostra">
              <?= csrf_field() ?>
              <button class="btn btn-ghost btn-sm" type="submit"><?= icon('eye', 'btn-icon board-ico') ?> Mostra Post-it</button>
            </form>
          <?php else: ?>
            <form method="post" action="/app/bacheca/<?= (int) $post['id'] ?>/nascondi">
              <?= csrf_field() ?>
              <button class="btn btn-ghost btn-sm" type="submit"><?= icon('eye-off', 'btn-icon board-ico') ?> Nascondi Post-it</button>
            </form>
          <?php endif; ?>
          <form method="post" action="/app/bacheca/<?= (int) $post['id'] ?>/elimina" data-confirm="Spostare questo post-it nel cestino?">
            <?= csrf_field() ?>
            <button class="btn btn-ghost btn-sm" type="submit"><?= icon('trash', 'btn-icon board-ico') ?> Elimina</button>
          </form>
        </div>
      <?php endif; ?>
    </div>
    <?php if ($body !== ''): ?>
      <div class="board-note-body is-rich"><?= rich_text($body) ?></div>
    <?php endif; ?>
    <?php if ($attachments !== []): ?>
      <h3>Allegati</h3>
      <ul class="board-att-list">
        <?php foreach ($attachments as $att): ?>
          <li>
            <a href="<?= e((string) ($att['path'] ?? '#')) ?>" target="_blank" rel="noopener">
              <?= icon('page', 'btn-icon') ?> <?= e((string) ($att['original_name'] ?? 'File')) ?>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <?php if ($mine && $shared): ?>
      <h3>Letture</h3>
      <?php if ($readers === []): ?>
        <p class="muted">Non ancora letto da nessuno.</p>
      <?php else: ?>
        <ul class="board-notice-list">
          <?php foreach ($readers as $reader):
            $when = (string) ($reader['read_at'] ?? '');
            $whenLabel = $when !== '' ? date('d/m/Y H:i', strtotime($when) ?: time()) : '';
          ?>
            <li>
              <strong><?= e((string) ($reader['name'] ?? 'Collega')) ?></strong>
              <?php if ($whenLabel !== ''): ?><span class="muted"> · <?= e($whenLabel) ?></span><?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    <?php endif; ?>
  </article>
</section>
