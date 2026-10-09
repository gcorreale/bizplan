<?php
$editingId = (int) ($editingId ?? 0);
$listId = (int) ($list['id'] ?? 0);
$canManage = $canManage ?? true;
?>
<?php if ($canManage): ?>
<form class="shop-add" method="post" action="/app/lista">
  <?= csrf_field() ?>
  <input type="hidden" name="list_id" value="<?= $listId ?>">
  <div class="field">
    <label for="shop-label">Nuova voce</label>
    <input id="shop-label" name="label" maxlength="120" required placeholder="Latte, pane, frutta…">
  </div>
  <button class="btn btn-primary" type="submit"><?= icon('plus', 'btn-icon') ?> Aggiungi</button>
</form>
<?php endif; ?>

<?php if (($items ?? []) === []): ?>
  <p class="muted"><?= $canManage ? 'Nessuna voce. Aggiungi quello che ti serve.' : 'Nessuna voce.' ?></p>
<?php else: ?>
  <ul class="shop-list">
    <?php foreach ($items as $item):
      $done = (int) $item['is_done'] === 1;
      $editing = $editingId === (int) $item['id'];
    ?>
      <li class="shop-item<?= $done ? ' is-done' : '' ?>">
        <form method="post" action="/app/lista/voci/<?= (int) $item['id'] ?>/fatto">
          <?= csrf_field() ?>
          <button class="shop-check" type="submit" aria-pressed="<?= $done ? 'true' : 'false' ?>" aria-label="<?= $done ? 'Segna come da fare' : 'Segna come completata' ?>"><?= $done ? '✓' : '' ?></button>
        </form>
        <?php if ($editing): ?>
          <form class="shop-edit" method="post" action="/app/lista/voci/<?= (int) $item['id'] ?>">
            <?= csrf_field() ?>
            <input name="label" maxlength="120" required value="<?= e($item['label']) ?>">
            <span class="shop-edit-actions">
              <button class="btn btn-primary btn-sm" type="submit">Salva</button>
              <a class="btn btn-ghost btn-sm" href="<?= e($listUrl) ?>">Annulla</a>
            </span>
          </form>
        <?php else: ?>
          <span class="shop-label"><?= e($item['label']) ?></span>
        <?php endif; ?>
        <?php if ($canManage): ?>
        <div class="shop-actions">
          <?php if (!$editing): ?>
            <a class="icon-action" href="<?= e($listUrl) ?>?voce=<?= (int) $item['id'] ?>" aria-label="Modifica" title="Modifica"><?= icon('pencil') ?></a>
          <?php endif; ?>
          <form method="post" action="/app/lista/voci/<?= (int) $item['id'] ?>/elimina" data-confirm="Eliminare questa voce?">
            <?= csrf_field() ?>
            <button class="icon-action" type="submit" aria-label="Elimina" title="Elimina"><?= icon('trash') ?></button>
          </form>
        </div>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>
