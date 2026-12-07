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
    <form class="shop-share" method="post" action="/app/lista/condividi">
      <?= csrf_field() ?>
      <label class="check">
        <input type="checkbox" name="shared_with_family" value="1" <?= (int) ($list['shared_with_family'] ?? 0) === 1 ? 'checked' : '' ?>>
        Condividi con la famiglia
      </label>
    </form>
    <p class="muted">Gli altri componenti vedono questa lista e possono segnare le voci. Se la archivi, non la vedono più.</p>
  <?php endif; ?>
  <?php $canManage = true; require __DIR__ . '/../partials/shopping-items.php'; ?>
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
<?php if (empty($archived)): ?>
  <?php foreach ($sharedLists ?? [] as $shared): ?>
    <section class="card shop-shared">
      <h2>Lista di <?= e((string) $shared['owner_name']) ?></h2>
      <?php
        $list = $shared;
        $items = $shared['items'] ?? [];
        $editingId = 0;
        $listUrl = '/app/lista';
        $canManage = \App\Models\HouseholdAccess::isPrincipalOf(
            (int) ($authUser['id'] ?? 0),
            (int) ($shared['user_id'] ?? 0)
        );
      ?>
      <p class="muted"><?= $canManage
        ? 'Come referente puoi gestire anche le voci di questa lista.'
        : 'Puoi segnare le voci già prese. Aggiunta, modifica e archivio restano a chi ha condiviso la lista.' ?></p>
      <?php require __DIR__ . '/../partials/shopping-items.php'; ?>
    </section>
  <?php endforeach; ?>
<?php endif; ?>
