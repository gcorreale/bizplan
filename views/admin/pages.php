<section class="card">
  <h2>Nuova pagina</h2>
  <form class="form" method="post" action="/admin/pagine">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field"><label>Titolo</label><input name="title" required></div>
      <div class="field"><label>Slug</label><input name="slug" required placeholder="chi-siamo"></div>
      <div class="field">
        <label>Template</label>
        <select name="template_id">
          <?php foreach ($templates as $tpl): ?>
            <option value="<?= (int) $tpl['id'] ?>"><?= e($tpl['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label>Estratto</label><input name="excerpt"></div>
    </div>
    <div class="field"><label>Contenuto HTML</label><textarea name="content"></textarea></div>
    <div class="grid-2">
      <div class="field"><label>Meta title</label><input name="meta_title"></div>
      <div class="field"><label>Meta description</label><input name="meta_description"></div>
      <div class="field"><label>Meta keywords</label><input name="meta_keywords"></div>
    </div>
    <label><input type="checkbox" name="is_published" checked> Pubblicata</label>
    <label><input type="checkbox" name="is_home"> Homepage</label>
    <button class="btn btn-primary" type="submit">Crea pagina</button>
  </form>
</section>
<section class="card" style="margin-top:18px">
  <table class="table">
    <thead><tr><th>Titolo</th><th>Slug</th><th>Stato</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($pages as $page): ?>
      <tr>
        <td><?= e($page['title']) ?></td>
        <td><?= e($page['slug']) ?></td>
        <td><?= (int)$page['is_published'] ? 'pubblicata' : 'bozza' ?><?= (int)$page['is_home'] ? ' · home' : '' ?></td>
        <td class="row-actions">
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
