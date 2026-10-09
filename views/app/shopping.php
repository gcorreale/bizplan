<?php
$listUrl = !empty($archived) ? '/app/lista/archivio/' . (int) $list['id'] : '/app/lista';
?>
<section class="card">
  <?php if (!empty($archived)): ?>
    <p><a href="/app/lista/archivio">← Liste spesa completate</a></p>
    <?php $archivedStamp = strtotime((string) $list['archived_at']); ?>
    <p class="muted">Archiviata il <?= e($archivedStamp ? date('d/m/Y H:i', $archivedStamp) : (string) $list['archived_at']) ?>. Puoi ancora modificare, completare o eliminare le voci.</p>
  <?php else: ?>
    <p class="muted">Segna una voce quando l’hai presa: il testo diventa più chiaro e barrato.</p>
  <?php endif; ?>
  <?php require __DIR__ . '/../partials/shopping-items.php'; ?>
  <?php if (empty($archived)): ?>
    <div class="shop-foot">
      <form method="post" action="/app/lista/archivia" data-confirm="Archiviare questa lista? Le voci passano in Liste spesa completate.">
        <?= csrf_field() ?>
        <button class="btn btn-accent" type="submit">Archivia lista della spesa</button>
      </form>
      <a href="/app/lista/archivio">Liste spesa completate</a>
    </div>
  <?php else: ?>
    <div class="shop-foot">
      <form method="post" action="/app/lista/archivio/<?= (int) $list['id'] ?>/elimina" data-confirm="Eliminare questa lista e tutte le sue voci?">
        <?= csrf_field() ?>
        <button class="btn btn-ghost" type="submit"><?= icon('trash', 'btn-icon') ?> Elimina lista</button>
      </form>
    </div>
  <?php endif; ?>
</section>
