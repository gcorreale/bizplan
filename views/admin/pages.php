<section class="card">
  <div class="section-head">
    <h2>Pagine</h2>
    <a class="btn btn-primary" href="/admin/pagine/nuovo">Nuova pagina</a>
  </div>
  <p class="lede">L’ordine decide la sequenza delle voci nel menu pubblico (esclusa la homepage).</p>
  <table class="table">
    <thead><tr><th>Ordine</th><th>Titolo</th><th>Slug</th><th>Stato</th><th></th></tr></thead>
    <tbody>
    <?php if ($pages === []): ?>
      <tr><td colspan="5" class="muted">Nessuna pagina.</td></tr>
    <?php endif; ?>
    <?php
      $total = count($pages);
      foreach ($pages as $index => $page):
    ?>
      <tr>
        <td>
          <div class="row-actions">
            <form method="post" action="/admin/pagine/<?= (int) $page['id'] ?>/su">
              <?= csrf_field() ?>
              <button class="icon-action" type="submit" <?= $index === 0 ? 'disabled' : '' ?> aria-label="Sposta su" title="Sposta su"><?= icon('chevron-up', 'nav-icon') ?></button>
            </form>
            <span class="muted"><?= (int) ($page['menu_order'] ?? 0) ?></span>
            <form method="post" action="/admin/pagine/<?= (int) $page['id'] ?>/giu">
              <?= csrf_field() ?>
              <button class="icon-action" type="submit" <?= $index >= $total - 1 ? 'disabled' : '' ?> aria-label="Sposta giù" title="Sposta giù"><?= icon('chevron-down', 'nav-icon') ?></button>
            </form>
          </div>
        </td>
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
