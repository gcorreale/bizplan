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
$mine = (int) ($post['user_id'] ?? 0) === $currentUserId;
$updated = (string) ($post['updated_at'] ?? $post['created_at'] ?? '');
$updatedLabel = $updated !== '' ? date('d/m/Y H:i', strtotime($updated) ?: time()) : '';
?>
<section class="card">
  <p><a href="/app/bacheca">← Bacheca</a></p>
  <article class="board-note board-note-full" style="--note-color: <?= e($color) ?>">
    <div class="section-head">
      <div>
        <h2><?= e($title !== '' ? $title : 'Post-it') ?></h2>
        <p class="muted">
          <?= $mine ? 'Tuo' : e((string) ($post['owner_name'] ?? 'Collega')) ?>
          <?php if ($shared): ?> · Condiviso con l’azienda<?php else: ?> · Privato<?php endif; ?>
          <?php if ($updatedLabel !== ''): ?> · <?= e($updatedLabel) ?><?php endif; ?>
        </p>
      </div>
      <?php if ($canEdit): ?>
        <div class="row-actions">
          <a class="btn btn-primary btn-sm" href="/app/bacheca/<?= (int) $post['id'] ?>/modifica"><?= icon('pencil', 'btn-icon') ?> Modifica</a>
          <form method="post" action="/app/bacheca/<?= (int) $post['id'] ?>/elimina" data-confirm="Eliminare questo post-it?">
            <?= csrf_field() ?>
            <button class="btn btn-ghost btn-sm" type="submit"><?= icon('trash', 'btn-icon') ?> Elimina</button>
          </form>
        </div>
      <?php endif; ?>
    </div>
    <?php if ($body !== ''): ?>
      <p class="board-note-body"><?= nl2br(e($body)) ?></p>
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
