<?php
$isNew = (int) ($template['id'] ?? 0) === 0;
$action = $isNew ? '/admin/template' : '/admin/template/' . (int) $template['id'];
$name = $old['name'] ?? ($template['name'] ?? '');
$slug = $old['slug'] ?? ($template['slug'] ?? '');
$html = $old['html'] ?? ($template['html'] ?? '');
$css = $old['css'] ?? ($template['css'] ?? '');
$isDefault = array_key_exists('is_default', $old) ? $old['is_default'] : ($template['is_default'] ?? 0);
?>
<form class="form tpl-editor" method="post" action="<?= e($action) ?>" data-template-editor data-new="<?= $isNew ? '1' : '0' ?>" data-site-name="<?= e(setting('site_name', 'FamilyPlan')) ?>" data-site-tagline="<?= e(setting('site_tagline', '')) ?>">
  <?= csrf_field() ?>
  <div class="tpl-controls">
    <p><a href="/admin/template">← Tutti i template</a></p>
    <div class="grid-2">
      <div class="field">
        <label>Nome</label>
        <input name="name" required value="<?= e($name) ?>" data-tpl-name>
        <?php if (!empty($errors['name'])): ?><span class="field-error"><?= e($errors['name']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label>Slug</label>
        <input name="slug" required value="<?= e($slug) ?>" data-tpl-slug>
        <?php if (!empty($errors['slug'])): ?><span class="field-error"><?= e($errors['slug']) ?></span><?php endif; ?>
      </div>
    </div>
    <div>
      <p class="muted">Aggiungi una sezione. L'anteprima usa testi di esempio al posto di <code>{{title}}</code>, <code>{{excerpt}}</code>, <code>{{content}}</code>, <code>{{site_name}}</code> e <code>{{site_tagline}}</code>.</p>
      <div class="tpl-add">
        <button class="btn btn-ghost btn-sm" type="button" data-add-block="hero">Intestazione</button>
        <button class="btn btn-ghost btn-sm" type="button" data-add-block="text">Testo</button>
        <button class="btn btn-ghost btn-sm" type="button" data-add-block="quote">Citazione</button>
        <button class="btn btn-ghost btn-sm" type="button" data-add-block="buttons">Pulsanti</button>
        <button class="btn btn-ghost btn-sm" type="button" data-add-block="columns">Due colonne</button>
      </div>
    </div>
    <div class="tpl-blocks" data-tpl-blocks></div>
    <label class="check"><input type="checkbox" name="is_default" <?= (int) $isDefault ? 'checked' : '' ?>> Template predefinito</label>
    <details class="tpl-advanced">
      <summary>CSS opzionale</summary>
      <textarea name="css" data-tpl-css><?= e($css) ?></textarea>
    </details>
    <textarea name="html" hidden data-tpl-html><?= e($html) ?></textarea>
    <?php if (!empty($errors['html'])): ?><span class="field-error"><?= e($errors['html']) ?></span><?php endif; ?>
    <button class="btn btn-primary" type="submit"><?= $isNew ? 'Crea template' : 'Salva template' ?></button>
  </div>
  <div class="tpl-preview-wrap">
    <p class="muted">Anteprima</p>
    <div class="tpl-preview" data-tpl-preview></div>
  </div>
</form>
