<section class="card">
  <p><a href="/app/lista">← Lista della spesa</a></p>
  <?php if (($lists ?? []) === []): ?>
    <p class="muted">Non hai ancora archiviato una lista.</p>
  <?php else: ?>
    <ul class="shop-archive">
      <?php foreach ($lists as $list): ?>
        <li>
          <div>
            <a href="/app/lista/archivio/<?= (int) $list['id'] ?>"><strong><?= e($list['title']) ?></strong></a>
            <?php $archivedStamp = strtotime((string) $list['archived_at']); ?>
            <p class="muted"><?= (int) $list['done_count'] ?> completate su <?= (int) $list['item_count'] ?> · <?= e($archivedStamp ? date('d/m/Y H:i', $archivedStamp) : (string) $list['archived_at']) ?></p>
          </div>
          <div class="row-actions">
            <a class="btn btn-ghost btn-sm" href="/app/lista/archivio/<?= (int) $list['id'] ?>">Apri</a>
            <form method="post" action="/app/lista/archivio/<?= (int) $list['id'] ?>/elimina" data-confirm="Eliminare questa lista e tutte le sue voci?">
              <?= csrf_field() ?>
              <button class="btn btn-ghost btn-sm" type="submit"><?= icon('trash', 'btn-icon') ?> Elimina</button>
            </form>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
