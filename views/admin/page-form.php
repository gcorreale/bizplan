<?php
$isNew = (int) ($page['id'] ?? 0) === 0;
$action = $isNew ? '/admin/pagine' : '/admin/pagine/' . (int) $page['id'];
$titleValue = $old['title'] ?? ($page['title'] ?? '');
$slug = $old['slug'] ?? ($page['slug'] ?? '');
$excerpt = $old['excerpt'] ?? ($page['excerpt'] ?? '');
$content = $old['content'] ?? ($page['content'] ?? '');
$metaTitle = $old['meta_title'] ?? ($page['meta_title'] ?? '');
$metaDescription = $old['meta_description'] ?? ($page['meta_description'] ?? '');
$metaKeywords = $old['meta_keywords'] ?? ($page['meta_keywords'] ?? '');
$templateId = (int) ($old['template_id'] ?? ($page['template_id'] ?? 0));
$published = array_key_exists('is_published', $old) ? $old['is_published'] : ($page['is_published'] ?? 1);
$isHome = array_key_exists('is_home', $old) ? $old['is_home'] : ($page['is_home'] ?? 0);
$templatePayload = array_map(static function (array $tpl): array {
    return [
        'id' => (int) $tpl['id'],
        'html' => (string) ($tpl['html'] ?? ''),
        'css' => (string) ($tpl['css'] ?? ''),
    ];
}, $templates);
?>
<form class="form tpl-editor" method="post" action="<?= e($action) ?>" data-page-editor data-site-name="<?= e(setting('site_name', 'FamilyPlan')) ?>" data-site-tagline="<?= e(setting('site_tagline', '')) ?>">
  <?= csrf_field() ?>
  <div class="tpl-controls">
    <p><a href="/admin/pagine">← Tutte le pagine</a></p>
    <div class="grid-2">
      <div class="field">
        <label>Titolo</label>
        <input name="title" required value="<?= e($titleValue) ?>" data-page-title>
        <?php if (!empty($errors['title'])): ?><span class="field-error"><?= e($errors['title']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label>Slug</label>
        <input name="slug" required value="<?= e($slug) ?>" data-page-slug placeholder="chi-siamo">
        <?php if (!empty($errors['slug'])): ?><span class="field-error"><?= e($errors['slug']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label>Template</label>
        <select name="template_id" data-page-template>
          <?php foreach ($templates as $tpl): ?>
            <option value="<?= (int) $tpl['id'] ?>" <?= $templateId === (int) $tpl['id'] ? 'selected' : '' ?>><?= e($tpl['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Estratto</label>
        <input name="excerpt" value="<?= e($excerpt) ?>" data-page-excerpt>
      </div>
    </div>
    <div>
      <p class="muted">Componi il contenuto. L'anteprima lo inserisce nel template scelto.</p>
      <div class="tpl-add">
        <button class="btn btn-ghost btn-sm" type="button" data-add-block="heading">Titolo</button>
        <button class="btn btn-ghost btn-sm" type="button" data-add-block="paragraph">Paragrafo</button>
        <button class="btn btn-ghost btn-sm" type="button" data-add-block="list">Elenco</button>
        <button class="btn btn-ghost btn-sm" type="button" data-add-block="quote">Citazione</button>
        <button class="btn btn-ghost btn-sm" type="button" data-add-block="buttons">Pulsante</button>
      </div>
    </div>
    <div class="tpl-blocks" data-page-blocks></div>
    <label class="check"><input type="checkbox" name="is_published" <?= $published ? 'checked' : '' ?>> Pubblicata</label>
    <label class="check"><input type="checkbox" name="is_home" <?= $isHome ? 'checked' : '' ?>> Homepage</label>
    <details class="tpl-advanced">
      <summary>SEO</summary>
      <div class="grid-2">
        <div class="field"><label>Meta title</label><input name="meta_title" value="<?= e($metaTitle) ?>"></div>
        <div class="field"><label>Meta keywords</label><input name="meta_keywords" value="<?= e($metaKeywords) ?>"></div>
      </div>
      <div class="field"><label>Meta description</label><textarea name="meta_description"><?= e($metaDescription) ?></textarea></div>
    </details>
    <textarea name="content" hidden data-page-content><?= e($content) ?></textarea>
    <button class="btn btn-primary" type="submit"><?= $isNew ? 'Crea pagina' : 'Salva pagina' ?></button>
  </div>
  <div class="tpl-preview-wrap">
    <p class="muted">Anteprima</p>
    <div class="tpl-preview" data-page-preview></div>
  </div>
</form>
<script type="application/json" id="fp-page-templates"><?= json_encode($templatePayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
