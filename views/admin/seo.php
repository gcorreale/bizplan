<section class="card">
  <form class="form" method="post" action="/admin/seo">
    <?= csrf_field() ?>
    <div class="field"><label>Suffisso title</label><input name="seo_title_suffix" value="<?= e(setting('seo_title_suffix')) ?>"></div>
    <div class="field"><label>Description predefinita</label><textarea name="seo_default_description"><?= e(setting('seo_default_description')) ?></textarea></div>
    <div class="field"><label>Keywords predefinite</label><input name="seo_default_keywords" value="<?= e(setting('seo_default_keywords')) ?>"></div>
    <div class="field">
      <label>Robots</label>
      <select name="seo_robots">
        <?php foreach (['index,follow','noindex,nofollow','index,nofollow','noindex,follow'] as $r): ?>
          <option <?= setting('seo_robots') === $r ? 'selected' : '' ?>><?= e($r) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field"><label>Open Graph image URL</label><input name="seo_og_image" value="<?= e(setting('seo_og_image')) ?>"></div>
    <p class="muted">Sitemap: <a href="/sitemap.xml">/sitemap.xml</a> · Robots: <a href="/robots.txt">/robots.txt</a></p>
    <button class="btn btn-primary" type="submit">Salva SEO</button>
  </form>
</section>
