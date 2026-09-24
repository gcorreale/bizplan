<?php
$editing = $category !== null;
$name = $old['name'] ?? ($category['name'] ?? '');
$type = $old['type'] ?? ($category['type'] ?? 'expense');
$color = $old['color'] ?? ($category['color'] ?? '#D4784A');
?>
<section class="card">
  <p><a href="/app/categorie">← Tutte le categorie</a></p>
  <h2><?= $editing ? 'Modifica categoria' : 'Nuova categoria' ?></h2>
  <form class="form" method="post" action="<?= $editing ? '/app/categorie/' . (int) $category['id'] : '/app/categorie' ?>">
    <?= csrf_field() ?>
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
    <button class="btn btn-primary" type="submit"><?= icon($editing ? 'check' : 'plus', 'btn-icon') ?> <?= $editing ? 'Salva' : 'Aggiungi' ?></button>
  </form>
</section>
