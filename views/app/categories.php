<section class="card">
  <div class="section-head">
    <h2>Categorie</h2>
    <a class="btn btn-primary" href="/app/categorie/nuovo">Nuova categoria</a>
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
