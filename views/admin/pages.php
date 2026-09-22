<section class="card">
  <div class="section-head">
    <h2>Pagine</h2>
    <a class="btn btn-primary" href="/admin/pagine/nuovo">Nuova pagina</a>
  </div>
  <table class="table">
    <thead><tr><th>Titolo</th><th>Slug</th><th>Stato</th><th></th></tr></thead>
    <tbody>
    <?php if ($pages === []): ?>
      <tr><td colspan="4" class="muted">Nessuna pagina.</td></tr>
    <?php endif; ?>
    <?php foreach ($pages as $page): ?>
      <tr>
        <td><?= e($page['title']) ?></td>
        <td><?= e($page['slug']) ?></td>
        <td><?= (int) $page['is_published'] ? 'pubblicata' : 'bozza' ?><?= (int) $page['is_home'] ? ' · home' : '' ?></td>
        <td class="row-actions">
          <?php if ((int) $page['is_published']): ?>
            <a class="icon-action" href="<?= (int) $page['is_home'] ? '/' : '/' . e($page['slug']) ?>" target="_blank" rel="noopener" aria-label="Apri" title="Apri"><?= icon('eye', 'nav-icon') ?></a>
          <?php endif; ?>
          <a class="icon-action" href="/admin/pagine/<?= (int) $page['id'] ?>" aria-label="Modifica" title="Modifica"><?= icon('pencil', 'nav-icon') ?></a>
          <form method="post" action="/admin/pagine/<?= (int) $page['id'] ?>/elimina" data-confirm="Eliminare la pagina?"><?= csrf_field() ?>
            <button class="icon-action icon-action-danger" type="submit" aria-label="Elimina" title="Elimina"><?= icon('trash', 'nav-icon') ?></button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
