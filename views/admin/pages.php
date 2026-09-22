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
            <a class="btn btn-ghost btn-sm" href="<?= (int) $page['is_home'] ? '/' : '/' . e($page['slug']) ?>" target="_blank" rel="noopener">Apri</a>
          <?php endif; ?>
          <a class="btn btn-ghost btn-sm" href="/admin/pagine/<?= (int) $page['id'] ?>">Modifica</a>
          <form method="post" action="/admin/pagine/<?= (int) $page['id'] ?>/elimina" data-confirm="Eliminare la pagina?"><?= csrf_field() ?>
            <button class="btn btn-danger btn-sm" type="submit">Elimina</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
