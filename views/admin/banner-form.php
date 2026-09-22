<?php
$isNew = (int) ($banner['id'] ?? 0) === 0;
$action = $isNew ? '/admin/banner' : '/admin/banner/' . (int) $banner['id'];
$active = array_key_exists('is_active', $old) ? $old['is_active'] : ($banner['is_active'] ?? 1);
$position = $old['position'] ?? ($banner['position'] ?? 'public_top');
$impressions = (int) ($banner['impressions'] ?? 0);
$clicks = (int) ($banner['clicks'] ?? 0);
$ctr = $impressions === 0 ? '—' : number_format($clicks / $impressions * 100, 1, ',', '') . '%';
$maxDay = 1;
foreach ($daily as $row) {
    $maxDay = max($maxDay, (int) $row['impressions'], (int) $row['clicks']);
}
?>
<section class="stack">
  <section class="card">
    <p><a href="/admin/banner">← Tutti i banner</a></p>
    <h2><?= $isNew ? 'Nuovo banner' : 'Modifica banner' ?></h2>
    <?php if (!$isNew): ?>
      <div class="grid-3" style="margin: 12px 0 18px">
        <article class="stat"><span class="muted">Visioni</span><b><?= $impressions ?></b></article>
        <article class="stat"><span class="muted">Click</span><b><?= $clicks ?></b></article>
        <article class="stat"><span class="muted">CTR</span><b><?= e($ctr) ?></b></article>
      </div>
    <?php endif; ?>
    <form class="form" method="post" action="<?= e($action) ?>" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <div class="grid-2">
        <div class="field">
          <label>Nome interno</label>
          <input name="name" required value="<?= e($old['name'] ?? ($banner['name'] ?? '')) ?>">
          <?php if (!empty($errors['name'])): ?><span class="field-error"><?= e($errors['name']) ?></span><?php endif; ?>
        </div>
        <div class="field">
          <label>Posizione</label>
          <select name="position">
            <?php foreach ($positions as $key => $label): ?>
              <option value="<?= e($key) ?>" <?= $position === $key ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
          <?php if (!empty($errors['position'])): ?><span class="field-error"><?= e($errors['position']) ?></span><?php endif; ?>
        </div>
        <div class="field">
          <label>Link di destinazione</label>
          <input name="target_url" required value="<?= e($old['target_url'] ?? ($banner['target_url'] ?? '')) ?>" placeholder="https://...">
          <?php if (!empty($errors['target_url'])): ?><span class="field-error"><?= e($errors['target_url']) ?></span><?php endif; ?>
        </div>
        <div class="field">
          <label>Testo alternativo</label>
          <input name="alt_text" value="<?= e($old['alt_text'] ?? ($banner['alt_text'] ?? '')) ?>">
        </div>
        <div class="field">
          <label>Inizio</label>
          <input type="date" name="starts_at" value="<?= e($old['starts_at'] ?? ($banner['starts_at'] ?? '')) ?>">
          <?php if (!empty($errors['starts_at'])): ?><span class="field-error"><?= e($errors['starts_at']) ?></span><?php endif; ?>
        </div>
        <div class="field">
          <label>Fine</label>
          <input type="date" name="ends_at" value="<?= e($old['ends_at'] ?? ($banner['ends_at'] ?? '')) ?>">
          <?php if (!empty($errors['ends_at'])): ?><span class="field-error"><?= e($errors['ends_at']) ?></span><?php endif; ?>
        </div>
      </div>
      <div class="field">
        <label>Immagine</label>
        <?php if (!empty($banner['image_path'])): ?>
          <img class="ad-admin-preview" src="<?= e($banner['image_path']) ?>" alt="">
        <?php endif; ?>
        <input type="file" name="image" accept="image/png,image/jpeg,image/webp,image/svg+xml" <?= $isNew ? 'required' : '' ?>>
        <p class="muted">PNG, JPG, WEBP o SVG, max 2 MB. Formato orizzontale, circa 1200×200.</p>
      </div>
      <label class="check"><input type="checkbox" name="is_active" <?= $active ? 'checked' : '' ?>> Attivo</label>
      <button class="btn btn-primary" type="submit"><?= $isNew ? 'Crea banner' : 'Salva banner' ?></button>
    </form>
  </section>

  <?php if (!$isNew): ?>
    <section class="card">
      <h2>Ultimi 14 giorni</h2>
      <table class="table">
        <thead><tr><th>Giorno</th><th>Visioni</th><th>Click</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($daily as $row): ?>
          <tr>
            <td><?= e($row['day']) ?></td>
            <td><?= (int) $row['impressions'] ?></td>
            <td><?= (int) $row['clicks'] ?></td>
            <td>
              <span class="ad-bar" style="width: <?= (int) round(((int) $row['impressions'] / $maxDay) * 100) ?>%"></span>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </section>
  <?php endif; ?>
</section>
