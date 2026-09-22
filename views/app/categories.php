<?php
$editingId = (int) ($old['category_id'] ?? 0);
$openForm = $errors !== [];
?>
<section class="card">
  <div class="section-head">
    <h2>Categorie</h2>
    <button class="btn btn-primary" type="button" data-new-category>Nuova categoria</button>
  </div>
  <table class="table">
    <thead><tr><th>Colore</th><th>Nome</th><th>Tipo</th><th></th></tr></thead>
    <tbody>
    <?php if ($categories === []): ?>
      <tr><td colspan="4" class="muted">Nessuna categoria.</td></tr>
    <?php endif; ?>
    <?php foreach ($categories as $cat): ?>
      <tr>
        <td><span class="cat-swatch" style="background: <?= e($cat['color']) ?>" title="<?= e($cat['color']) ?>"></span></td>
        <td><?= e($cat['name']) ?></td>
        <td><?= e($cat['type'] === 'income' ? 'Entrata' : 'Spesa') ?></td>
        <td class="row-actions">
          <button
            class="icon-action"
            type="button"
            data-edit-category
            data-id="<?= (int) $cat['id'] ?>"
            data-name="<?= e($cat['name']) ?>"
            data-type="<?= e($cat['type']) ?>"
            data-color="<?= e($cat['color']) ?>"
            aria-label="Modifica <?= e($cat['name']) ?>"
            title="Modifica"
          ><?= icon('pencil') ?></button>
          <form method="post" action="/app/categorie/<?= (int) $cat['id'] ?>/elimina" data-confirm="Eliminare la categoria?">
            <?= csrf_field() ?>
            <button class="icon-action icon-action-danger" type="submit" aria-label="Elimina <?= e($cat['name']) ?>" title="Elimina"><?= icon('trash') ?></button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
<section class="card" id="category-form" style="margin-top:18px" <?= $openForm ? '' : 'hidden' ?>>
  <div class="section-head">
    <h2 data-category-title><?= $editingId > 0 ? 'Modifica categoria' : 'Nuova categoria' ?></h2>
    <button class="icon-action" type="button" data-close-category aria-label="Chiudi"><?= icon('close') ?></button>
  </div>
  <form class="form inline" method="post" action="<?= $editingId > 0 ? '/app/categorie/' . $editingId : '/app/categorie' ?>" id="category-post">
    <?= csrf_field() ?>
    <input type="hidden" name="category_id" value="<?= $editingId > 0 ? $editingId : '' ?>">
    <div class="field">
      <label>Nome</label>
      <input name="name" required value="<?= e($old['name'] ?? '') ?>">
      <?php if (!empty($errors['name'])): ?><span class="field-error"><?= e($errors['name']) ?></span><?php endif; ?>
    </div>
    <div class="field">
      <label>Tipo</label>
      <select name="type">
        <option value="expense" <?= ($old['type'] ?? 'expense') === 'expense' ? 'selected' : '' ?>>Spesa</option>
        <option value="income" <?= ($old['type'] ?? '') === 'income' ? 'selected' : '' ?>>Entrata</option>
      </select>
    </div>
    <div class="field">
      <label>Colore</label>
      <input type="color" name="color" value="<?= e($old['color'] ?? '#D4784A') ?>">
    </div>
    <button class="btn btn-primary" type="submit" data-category-submit><?= $editingId > 0 ? 'Salva' : 'Aggiungi' ?></button>
  </form>
</section>
