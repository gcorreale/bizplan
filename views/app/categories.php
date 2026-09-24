<?php $filters = $filters ?? ['type' => '', 'q' => '']; ?>
<section class="card">
  <div class="section-head">
    <h2>Categorie</h2>
    <a class="btn btn-primary" href="/app/categorie/nuovo"><?= icon('plus', 'btn-icon') ?> Nuova categoria</a>
  </div>
  <form class="filters" method="get" action="/app/categorie">
    <div class="pills">
      <?php foreach (['' => 'Tutte', 'expense' => 'Spese', 'income' => 'Entrate'] as $value => $label): ?>
        <label class="pill <?= ($filters['type'] ?? '') === $value ? 'is-on' : '' ?>">
          <input type="radio" name="type" value="<?= e($value) ?>" <?= ($filters['type'] ?? '') === $value ? 'checked' : '' ?>>
          <?= e($label) ?>
        </label>
      <?php endforeach; ?>
    </div>
    <div class="field">
      <label for="category-q">Cerca</label>
      <input id="category-q" name="q" value="<?= e($filters['q'] ?? '') ?>" placeholder="Nome della categoria">
    </div>
    <div class="row-actions">
      <button class="btn btn-primary btn-sm" type="submit"><?= icon('sliders', 'btn-icon') ?> Applica filtri</button>
      <a class="btn btn-ghost btn-sm" href="/app/categorie"><?= icon('undo', 'btn-icon') ?> Azzera</a>
    </div>
  </form>
  <table class="table" style="margin-top:18px">
    <thead><tr><th>Colore</th><th>Nome</th><th>Tipo</th><th></th></tr></thead>
    <tbody>
    <?php if ($categories === []): ?>
      <tr><td colspan="4" class="muted">Nessuna categoria con questi filtri.</td></tr>
    <?php endif; ?>
    <?php foreach ($categories as $cat): ?>
      <tr>
        <td><span class="cat-swatch" style="background: <?= e($cat['color']) ?>" title="<?= e($cat['color']) ?>"></span></td>
        <td><?= e($cat['name']) ?></td>
        <td><?= e($cat['type'] === 'income' ? 'Entrata' : 'Spesa') ?></td>
        <td class="row-actions">
          <a class="icon-action" href="/app/categorie/<?= (int) $cat['id'] ?>" aria-label="Modifica <?= e($cat['name']) ?>" title="Modifica"><?= icon('pencil') ?></a>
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
