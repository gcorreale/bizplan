<?php
/** @var list<array<string, mixed>> $items */
$items = $items ?? [];
$count = count($items);
?>
<div class="page-action">
  <?php if ($count > 0): ?>
    <form method="post" action="/app/cestino/svuota" data-confirm="Svuotare definitivamente tutto il cestino? L’operazione non si può annullare.">
      <?= csrf_field() ?>
      <button class="btn btn-danger" type="submit"><?= icon('trash', 'btn-icon') ?> Svuota cestino</button>
    </form>
  <?php endif; ?>
</div>

<section class="card">
  <p class="muted" style="margin-top:0">Gli elementi eliminati restano qui finché li ripristini, li cancelli per sempre o svuoti il cestino.</p>
  <?php if ($count === 0): ?>
    <p>Il cestino è vuoto.</p>
  <?php else: ?>
    <ul class="trash-list">
      <?php foreach ($items as $row):
        $type = (string) ($row['entity_type'] ?? '');
        $when = (string) ($row['deleted_at'] ?? '');
        $whenLabel = $when !== '' ? date('d/m/Y H:i', strtotime($when) ?: time()) : '';
      ?>
        <li class="trash-row">
          <div class="trash-main">
            <span class="chip"><?= e(\App\Models\TrashItem::typeLabel($type)) ?></span>
            <strong><?= e((string) ($row['title'] ?? '')) ?></strong>
            <?php if (trim((string) ($row['summary'] ?? '')) !== ''): ?>
              <p class="muted"><?= e((string) $row['summary']) ?></p>
            <?php endif; ?>
            <?php if ($whenLabel !== ''): ?>
              <p class="muted" style="margin:0">Eliminato il <?= e($whenLabel) ?></p>
            <?php endif; ?>
          </div>
          <div class="row-actions">
            <form method="post" action="/app/cestino/<?= (int) $row['id'] ?>/ripristina">
              <?= csrf_field() ?>
              <button class="btn btn-primary btn-sm" type="submit"><?= icon('undo', 'btn-icon') ?> Ripristina</button>
            </form>
            <form method="post" action="/app/cestino/<?= (int) $row['id'] ?>/elimina" data-confirm="Eliminare definitivamente questo elemento?">
              <?= csrf_field() ?>
              <button class="btn btn-danger btn-sm" type="submit"><?= icon('trash', 'btn-icon') ?> Elimina</button>
            </form>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
