<section class="card">
  <h2>Nuovo template</h2>
  <p class="muted">Placeholders: <code>{{title}}</code> <code>{{excerpt}}</code> <code>{{content}}</code> <code>{{site_name}}</code> <code>{{site_tagline}}</code></p>
  <form class="form" method="post" action="/admin/template">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field"><label>Nome</label><input name="name" required></div>
      <div class="field"><label>Slug</label><input name="slug" required></div>
    </div>
    <div class="field"><label>HTML</label><textarea name="html" required></textarea></div>
    <div class="field"><label>CSS opzionale</label><textarea name="css"></textarea></div>
    <label><input type="checkbox" name="is_default"> Predefinito</label>
    <button class="btn btn-primary" type="submit">Crea template</button>
  </form>
</section>
<section class="card" style="margin-top:18px">
  <table class="table">
    <thead><tr><th>Nome</th><th>Slug</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($templates as $tpl): ?>
      <tr>
        <td><?= e($tpl['name']) ?></td>
        <td><?= e($tpl['slug']) ?></td>
        <td class="row-actions">
          <a class="btn btn-ghost btn-sm" href="/admin/template/<?= (int) $tpl['id'] ?>">Modifica</a>
          <form method="post" action="/admin/template/<?= (int) $tpl['id'] ?>/elimina" data-confirm="Eliminare il template?"><?= csrf_field() ?>
            <button class="btn btn-danger btn-sm" type="submit">Elimina</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
