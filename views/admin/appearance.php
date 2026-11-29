<?php
$headings = ['Plus Jakarta Sans', 'Outfit', 'Manrope', 'Sora', 'DM Sans', 'Literata', 'Newsreader', 'Fraunces'];
$bodies = ['Plus Jakarta Sans', 'Outfit', 'Manrope', 'Sora', 'DM Sans', 'Nunito'];
$logo = setting('logo_path');
$icon = setting('favicon_path');
?>
<section class="stack">
  <section class="card">
    <h2>Marchio e colori</h2>
    <p class="lede">Logo, icona, font e colori valgono per il sito pubblico, l'area utenti e l'admin.</p>
    <div class="theme-preview" data-color-preview>
      <?php if ($logo !== ''): ?>
        <img class="brand-logo" src="<?= e($logo) ?>" alt="">
      <?php else: ?>
        <span class="brand-mark"><?= e(preg_match('/\p{L}/u', setting('site_name', 'FamilyPlan'), $mark) ? $mark[0] : 'F') ?></span>
      <?php endif; ?>
      <div>
        <strong data-brand-title <?= setting('show_brand_title', '1') === '0' ? 'hidden' : '' ?>><?= e(setting('site_name', 'FamilyPlan')) ?></strong>
        <p class="muted">Anteprima del tema globale</p>
      </div>
      <span class="btn btn-primary btn-sm"><?= icon('check', 'btn-icon') ?> Primario</span>
      <span class="btn btn-accent btn-sm"><?= icon('plus', 'btn-icon') ?> Secondario</span>
    </div>
    <form class="form" method="post" action="/admin/aspetto" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <div class="grid-2">
        <div class="field">
          <label>Logo</label>
          <div class="media-row">
            <span class="media-preview">
              <?php if ($logo !== ''): ?>
                <img src="<?= e($logo) ?>" alt="" data-preview-target="logo">
              <?php else: ?>
                <span class="muted" data-preview-target="logo">Nessuno</span>
              <?php endif; ?>
            </span>
            <input type="file" name="logo" accept="image/png,image/jpeg,image/webp,image/svg+xml" data-preview="logo">
          </div>
          <?php if ($logo !== ''): ?><label class="check"><input type="checkbox" name="remove_logo"> Rimuovi logo</label><?php endif; ?>
          <?php $logoHeight = setting('logo_height', '32'); ?>
          <label for="logo_height">Grandezza logo <b data-logo-size><?= e($logoHeight) ?> px</b></label>
          <input id="logo_height" type="range" name="logo_height" min="24" max="150" step="2" value="<?= e($logoHeight) ?>">
          <label class="check"><input type="checkbox" name="show_brand_title" <?= setting('show_brand_title', '1') !== '0' ? 'checked' : '' ?>> Mostra il titolo accanto al logo</label>
        </div>
        <div class="field">
          <label>Icona</label>
          <div class="media-row">
            <span class="media-preview media-preview-icon">
              <?php if ($icon !== ''): ?>
                <img src="<?= e($icon) ?>" alt="" data-preview-target="favicon">
              <?php else: ?>
                <img src="/assets/img/logo.svg" alt="" data-preview-target="favicon">
              <?php endif; ?>
            </span>
            <input type="file" name="favicon" accept="image/png,image/jpeg,image/webp,image/svg+xml,image/x-icon" data-preview="favicon">
          </div>
          <p class="muted">Compare nella scheda del browser e come icona dell’app installata sul telefono (anche Android maskable). PNG o JPG quadrato, almeno 512 px. Dopo il cambio, togli la scorciatoia e reinstallala.</p>
          <?php if ($icon !== ''): ?><label class="check"><input type="checkbox" name="remove_favicon"> Ripristina icona predefinita</label><?php endif; ?>
        </div>
        <div class="field"><label>Colore primario</label><input type="color" name="color_primary" value="<?= e(setting('color_primary')) ?>"></div>
        <div class="field"><label>Testo pulsanti</label><input type="color" name="color_button_text" value="<?= e(setting('color_button_text', '#FFFFFF')) ?>"></div>
        <div class="field"><label>Colore secondario</label><input type="color" name="color_accent" value="<?= e(setting('color_accent')) ?>"></div>
        <div class="field"><label>Sfondo</label><input type="color" name="color_bg" value="<?= e(setting('color_bg')) ?>"></div>
        <div class="field"><label>Testo</label><input type="color" name="color_ink" value="<?= e(setting('color_ink')) ?>"></div>
        <div class="field"><label>Testo secondario</label><input type="color" name="color_muted" value="<?= e(setting('color_muted')) ?>"></div>
        <div class="field">
          <label>Font titoli</label>
          <select name="font_heading">
            <?php foreach ($headings as $font): ?>
              <option <?= setting('font_heading') === $font ? 'selected' : '' ?>><?= e($font) ?></option>
            <?php endforeach; ?>
            <?php if (!in_array(setting('font_heading'), $headings, true)): ?>
              <option selected><?= e(setting('font_heading')) ?></option>
            <?php endif; ?>
          </select>
        </div>
        <div class="field">
          <label>Font testo</label>
          <select name="font_body">
            <?php foreach ($bodies as $font): ?>
              <option <?= setting('font_body') === $font ? 'selected' : '' ?>><?= e($font) ?></option>
            <?php endforeach; ?>
            <?php if (!in_array(setting('font_body'), $bodies, true)): ?>
              <option selected><?= e(setting('font_body')) ?></option>
            <?php endif; ?>
          </select>
        </div>
      </div>
      <button class="btn btn-primary" type="submit">Salva per tutti</button>
    </form>
  </section>
</section>
