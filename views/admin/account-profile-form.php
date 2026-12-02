<?php
$profile = is_array($profile ?? null) ? $profile : null;
$editing = $profile !== null;
$old = is_array($old ?? null) ? $old : [];
$errors = is_array($errors ?? null) ? $errors : [];
$moduleLabels = is_array($moduleLabels ?? null) ? $moduleLabels : app_modules();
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
$publicOn = (string) $current('is_public', '1') === '1' || (int) $current('is_public', 1) === 1;
$trialDefaultOn = (string) $current('is_trial_default', '0') === '1' || (int) $current('is_trial_default', 0) === 1;
$allowed = [];
if (array_key_exists('allowed_modules', $old) && is_array($old['allowed_modules'])) {
    $allowed = $old['allowed_modules'];
} elseif ($profile !== null) {
    $allowed = \App\Models\AccountProfile::decodeAllowedModules($profile);
}
$allModulesSelected = $allowed === [];
?>
<section class="card">
  <p><a href="/admin/profili">← Tutti i piani</a></p>
  <h2><?= $editing ? 'Modifica piano commerciale' : 'Nuovo piano commerciale' ?></h2>
  <p class="lede">Definisci prezzi, limiti utenti/moduli/AI, prova gratuita e testi per la pagina <a href="/prezzi" target="_blank" rel="noopener">/prezzi</a>. Se non selezioni moduli, il piano include tutti i moduli.</p>
  <form class="form" method="post" action="<?= $editing ? '/admin/profili/' . (int) $profile['id'] : '/admin/profili' ?>">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field">
        <label for="profile-name">Nome</label>
        <input id="profile-name" name="name" required maxlength="120" value="<?= e((string) $current('name')) ?>">
        <?php if (!empty($errors['name'])): ?><span class="field-error"><?= e($errors['name']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label for="profile-badge">Badge (opzionale)</label>
        <input id="profile-badge" name="badge" maxlength="80" placeholder="es. Partita IVA" value="<?= e((string) $current('badge')) ?>">
      </div>
      <div class="field">
        <label for="profile-price">Prezzo mensile (€)</label>
        <input id="profile-price" name="monthly_price" inputmode="decimal" value="<?= e((string) $current('monthly_price', '0')) ?>">
        <?php if (!empty($errors['monthly_price'])): ?><span class="field-error"><?= e($errors['monthly_price']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label for="profile-annual">Prezzo annuale (€)</label>
        <input id="profile-annual" name="annual_price" inputmode="decimal" value="<?= e((string) $current('annual_price', '0')) ?>">
        <?php if (!empty($errors['annual_price'])): ?><span class="field-error"><?= e($errors['annual_price']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label for="profile-quota">Spazio file (MB)</label>
        <input id="profile-quota" name="storage_quota_mb" type="number" min="1" max="102400" step="1" value="<?= e($quotaMb) ?>">
      </div>
      <div class="field">
        <label for="profile-max-users">Utenti massimi</label>
        <input id="profile-max-users" name="max_users" type="number" min="0" max="10000" step="1" value="<?= e((string) $current('max_users', '0')) ?>">
        <p class="muted field-hint">0 = illimitati (conta il referente + i colleghi con accesso).</p>
      </div>
      <div class="field">
        <label for="profile-ai">Limite AI giornaliero</label>
        <input id="profile-ai" name="ai_daily_limit" type="number" min="0" max="100000" step="1" value="<?= e((string) $current('ai_daily_limit', '0')) ?>">
        <p class="muted field-hint">0 = usa il limite globale delle Impostazioni.</p>
      </div>
      <div class="field">
        <label for="profile-trial-days">Giorni di prova</label>
        <input id="profile-trial-days" name="trial_days" type="number" min="0" max="365" step="1" value="<?= e((string) $current('trial_days', '14')) ?>">
      </div>
      <div class="field">
        <label for="profile-sort">Ordine</label>
        <input id="profile-sort" name="sort_order" type="number" step="1" value="<?= e((string) $current('sort_order', '0')) ?>">
      </div>
      <div class="field">
        <label for="profile-stripe">Stripe Price ID</label>
        <input id="profile-stripe" name="stripe_price_id" maxlength="120" value="<?= e((string) $current('stripe_price_id')) ?>" placeholder="price_…">
      </div>
      <div class="field field-span">
        <label for="profile-desc">Descrizione</label>
        <textarea id="profile-desc" name="description" rows="2" maxlength="2000"><?= e((string) $current('description')) ?></textarea>
      </div>
      <div class="field field-span">
        <label for="profile-features">Voci in evidenza (una per riga)</label>
        <textarea id="profile-features" name="features_text" rows="5" maxlength="5000" placeholder="Fatture e DDT&#10;Magazzino&#10;Assistente AI"><?= e((string) $current('features_text')) ?></textarea>
      </div>
      <div class="field field-span">
        <span class="label-like">Moduli inclusi</span>
        <p class="muted field-hint">Nessuna spunta = tutti i moduli. Seleziona per limitare il piano.</p>
        <div class="module-toggles">
          <?php foreach ($moduleLabels as $key => $label):
            $checked = $allModulesSelected || in_array($key, $allowed, true);
          ?>
            <label class="check">
              <input type="checkbox" name="module_<?= e($key) ?>" value="1" <?= $checked ? 'checked' : '' ?>>
              <?= e($label) ?>
            </label>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="field">
        <label class="check">
          <input type="checkbox" name="is_active" value="1" <?= $activeOn ? 'checked' : '' ?>>
          Piano attivo (assegnabile)
        </label>
      </div>
      <div class="field">
        <label class="check">
          <input type="checkbox" name="is_public" value="1" <?= $publicOn ? 'checked' : '' ?>>
          Visibile su /prezzi
        </label>
      </div>
      <div class="field field-span">
        <label class="check">
          <input type="checkbox" name="is_trial_default" value="1" <?= $trialDefaultOn ? 'checked' : '' ?>>
          Piano di prova predefinito (assegnato alle nuove registrazioni)
        </label>
      </div>
    </div>
    <button class="btn btn-primary" type="submit"><?= $editing ? 'Salva modifiche' : 'Crea piano' ?></button>
  </form>
</section>
