<section class="card">
  <form class="form" method="post" action="/admin/template/<?= (int) $template['id'] ?>">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field"><label>Nome</label><input name="name" required value="<?= e($template['name']) ?>"></div>
      <div class="field"><label>Slug</label><input name="slug" required value="<?= e($template['slug']) ?>"></div>
    </div>
    <div class="field"><label>HTML</label><textarea name="html" required><?= e($template['html']) ?></textarea></div>
    <div class="field"><label>CSS</label><textarea name="css"><?= e($template['css']) ?></textarea></div>
    <label><input type="checkbox" name="is_default" <?= (int)$template['is_default'] ? 'checked' : '' ?>> Predefinito</label>
    <button class="btn btn-primary" type="submit">Salva template</button>
  </form>
</section>
