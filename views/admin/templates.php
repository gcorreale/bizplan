<section class="card">
  <div class="section-head">
    <h2>Template</h2>
    <a class="btn btn-primary" href="/admin/template/nuovo">Nuovo template</a>
  </div>
  <table class="table">
    <thead><tr><th>Nome</th><th>Slug</th><th></th></tr></thead>
    <tbody>
    <?php if ($templates === []): ?>
      <tr><td colspan="3" class="muted">Nessun template.</td></tr>
    <?php endif; ?>
    <?php foreach ($templates as $tpl): ?>
      <tr>
        <td><?= e($tpl['name']) ?><?php if ((int) $tpl['is_default'] === 1): ?> <span class="muted">· predefinito</span><?php endif; ?></td>
        <td><?= e($tpl['slug']) ?></td>
        <td class="row-actions">
          <a class="icon-action" href="/admin/template/<?= (int) $tpl['id'] ?>" aria-label="Modifica" title="Modifica"><?= icon('pencil', 'nav-icon') ?></a>
          <form method="post" action="/admin/template/<?= (int) $tpl['id'] ?>/elimina" data-confirm="Eliminare il template?"><?= csrf_field() ?>
            <button class="icon-action icon-action-danger" type="submit" aria-label="Elimina" title="Elimina"><?= icon('trash', 'nav-icon') ?></button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
