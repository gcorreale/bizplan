<section class="card">
  <form class="form" method="post" action="/admin/aspetto">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field"><label>Colore primario</label><input type="color" name="color_primary" value="<?= e(setting('color_primary')) ?>"></div>
      <div class="field"><label>Colore accento</label><input type="color" name="color_accent" value="<?= e(setting('color_accent')) ?>"></div>
      <div class="field"><label>Sfondo</label><input type="color" name="color_bg" value="<?= e(setting('color_bg')) ?>"></div>
      <div class="field"><label>Testo</label><input type="color" name="color_ink" value="<?= e(setting('color_ink')) ?>"></div>
      <div class="field"><label>Testo secondario</label><input type="color" name="color_muted" value="<?= e(setting('color_muted')) ?>"></div>
      <div class="field"><label>Font titoli (Google Font)</label><input name="font_heading" value="<?= e(setting('font_heading')) ?>"></div>
      <div class="field"><label>Font corpo</label><input name="font_body" value="<?= e(setting('font_body')) ?>"></div>
    </div>
    <button class="btn btn-primary" type="submit">Salva aspetto</button>
  </form>
</section>
