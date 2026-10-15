<?php
$editing = $category !== null;
$name = $old['name'] ?? ($category['name'] ?? '');
$type = $old['type'] ?? ($category['type'] ?? 'expense');
$color = $old['color'] ?? ($category['color'] ?? '#D4784A');
$similar = $similar ?? [];
$similarFor = (string) ($similarFor ?? '');
?>
<section class="card">
  <p><a href="/app/categorie">← Tutte le categorie</a></p>
  <h2><?= $editing ? 'Modifica categoria' : 'Nuova categoria' ?></h2>
  <?php if ($similar !== []): ?>
    <div class="flash flash-warn">
      <p>Un componente della famiglia ha già una categoria con un nome simile. Puoi modificare il nome, oppure salvare comunque.</p>
      <ul>
        <?php foreach ($similar as $match): ?>
          <li><strong><?= e($match['owner_name']) ?></strong> ha «<?= e($match['name']) ?>» (<?= ($match['type'] ?? '') === 'income' ? 'entrata' : 'spesa' ?>)</li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>
  <form class="form" method="post" action="<?= $editing ? '/app/categorie/' . (int) $category['id'] : '/app/categorie' ?>">
    <?= csrf_field() ?>
    <?php if ($similarFor !== ''): ?>
      <input type="hidden" name="similar_for" value="<?= e($similarFor) ?>">
    <?php endif; ?>
    <div class="grid-2">
      <div class="field">
        <label>Nome</label>
        <input name="name" required value="<?= e($name) ?>">
        <?php if (!empty($errors['name'])): ?><span class="field-error"><?= e($errors['name']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label>Tipo</label>
        <select name="type">
          <option value="expense" <?= $type === 'expense' ? 'selected' : '' ?>>Spesa</option>
          <option value="income" <?= $type === 'income' ? 'selected' : '' ?>>Entrata</option>
        </select>
      </div>
      <div class="field">
        <label>Colore</label>
        <input type="color" name="color" value="<?= e($color) ?>">
      </div>
    </div>
    <button class="btn btn-primary" type="submit"><?= icon($similar !== [] || $editing ? 'check' : 'plus', 'btn-icon') ?> <?= $similar !== [] ? 'Salva comunque' : ($editing ? 'Salva' : 'Aggiungi') ?></button>
  </form>
</section>
