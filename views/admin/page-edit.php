<section class="card">
  <form class="form" method="post" action="/admin/pagine/<?= (int) $page['id'] ?>">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field"><label>Titolo</label><input name="title" required value="<?= e($page['title']) ?>"></div>
      <div class="field"><label>Slug</label><input name="slug" required value="<?= e($page['slug']) ?>"></div>
      <div class="field">
        <label>Template</label>
        <select name="template_id">
          <?php foreach ($templates as $tpl): ?>
            <option value="<?= (int) $tpl['id'] ?>" <?= (int)$page['template_id'] === (int)$tpl['id'] ? 'selected' : '' ?>><?= e($tpl['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label>Estratto</label><input name="excerpt" value="<?= e($page['excerpt']) ?>"></div>
    </div>
    <div class="field"><label>Contenuto HTML</label><textarea name="content"><?= e($page['content']) ?></textarea></div>
    <div class="grid-2">
      <div class="field"><label>Meta title</label><input name="meta_title" value="<?= e($page['meta_title']) ?>"></div>
      <div class="field"><label>Meta description</label><input name="meta_description" value="<?= e($page['meta_description']) ?>"></div>
      <div class="field"><label>Meta keywords</label><input name="meta_keywords" value="<?= e($page['meta_keywords']) ?>"></div>
    </div>
    <label><input type="checkbox" name="is_published" <?= (int)$page['is_published'] ? 'checked' : '' ?>> Pubblicata</label>
    <label><input type="checkbox" name="is_home" <?= (int)$page['is_home'] ? 'checked' : '' ?>> Homepage</label>
    <button class="btn btn-primary" type="submit">Aggiorna</button>
  </form>
</section>
