<?php
$profile = is_array($profile ?? null) ? $profile : null;
$editing = $profile !== null;
$old = is_array($old ?? null) ? $old : [];
$errors = is_array($errors ?? null) ? $errors : [];
$current = static function (string $key, mixed $fallback = '') use ($old, $profile) {
    if (array_key_exists($key, $old)) {
        return $old[$key];
    }
    if ($profile !== null && array_key_exists($key, $profile) && $profile[$key] !== null) {
        return $profile[$key];
    }
    return $fallback;
};
$quotaBytes = (int) $current('storage_quota_bytes', 209715200);
$quotaMb = array_key_exists('storage_quota_mb', $old)
    ? (string) $old['storage_quota_mb']
    : (string) max(1, (int) round($quotaBytes / 1048576));
$activeOn = (string) $current('is_active', '1') === '1' || (int) $current('is_active', 1) === 1;
?>
<section class="card">
  <p><a href="/admin/profili">← Tutti i profili</a></p>
  <h2><?= $editing ? 'Modifica profilo commerciale' : 'Nuovo profilo commerciale' ?></h2>
  <p class="lede">Definisci nome, prezzo mensile e spazio file. I profili attivi si assegnano agli utenti principali da Admin → Utenti → Modifica.</p>
  <form class="form" method="post" action="<?= $editing ? '/admin/profili/' . (int) $profile['id'] : '/admin/profili' ?>">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field">
        <label for="profile-name">Nome</label>
        <input id="profile-name" name="name" required maxlength="120" value="<?= e((string) $current('name')) ?>">
        <?php if (!empty($errors['name'])): ?><span class="field-error"><?= e($errors['name']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label for="profile-price">Prezzo mensile (€)</label>
        <input id="profile-price" name="monthly_price" inputmode="decimal" value="<?= e((string) $current('monthly_price', '0')) ?>">
        <?php if (!empty($errors['monthly_price'])): ?><span class="field-error"><?= e($errors['monthly_price']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label for="profile-quota">Spazio file (MB)</label>
        <input id="profile-quota" name="storage_quota_mb" type="number" min="1" max="102400" step="1" value="<?= e($quotaMb) ?>">
        <p class="muted field-hint">Default consigliato: 200 MB. Puoi espandere per i piani a pagamento.</p>
      </div>
      <div class="field" style="display:flex;align-items:flex-end">
        <label class="check">
          <input type="checkbox" name="is_active" value="1" <?= $activeOn ? 'checked' : '' ?>>
          Profilo attivo (assegnabile)
        </label>
      </div>
      <div class="field field-span">
        <label for="profile-desc">Descrizione</label>
        <textarea id="profile-desc" name="description" rows="3" maxlength="2000"><?= e((string) $current('description')) ?></textarea>
      </div>
    </div>
    <button class="btn btn-primary" type="submit"><?= $editing ? 'Salva modifiche' : 'Crea profilo' ?></button>
  </form>
</section>
