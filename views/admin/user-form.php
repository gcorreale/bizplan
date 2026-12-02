<?php
$editing = isset($user);
$profiles = is_array($profiles ?? null) ? $profiles : [];
$hierarchy = is_array($hierarchy ?? null) ? $hierarchy : null;
$isMain = $hierarchy === null ? true : !empty($hierarchy['is_owner']);
$storageUsed = (int) ($storageUsed ?? 0);
$storageQuota = (int) ($storageQuota ?? 209715200);
$old = is_array($old ?? null) ? $old : [];
$errors = is_array($errors ?? null) ? $errors : [];
$quotaMb = array_key_exists('storage_quota_mb', $old)
    ? (string) $old['storage_quota_mb']
    : (string) max(1, (int) round($storageQuota / 1048576));
$profileId = (string) ($old['account_profile_id'] ?? ($user['account_profile_id'] ?? ''));
?>
<section class="card">
  <p><a href="/admin/utenti">← Tutti gli utenti</a></p>
  <h2><?= $editing ? 'Modifica utente' : 'Nuovo utente' ?></h2>
  <p class="lede"><?= $editing
    ? 'Puoi cambiare nome, email, spazio file e profilo. Se imposti una nuova password, al prossimo accesso la persona dovrà sceglierne un\'altra.'
    : 'L\'account è subito attivo e ha le categorie iniziali. Al primo accesso dovrà scegliere una nuova password. Spazio file di default: 200 MB.' ?></p>

  <?php if ($editing && $hierarchy !== null): ?>
    <p class="admin-hierarchy-note">
      <?php if ($isMain): ?>
        <span class="admin-user-badge is-main">Utente principale</span>
        <?php if ((int) ($hierarchy['dependents'] ?? 0) > 0): ?>
          · <?= (int) $hierarchy['dependents'] ?> utenz<?= (int) $hierarchy['dependents'] === 1 ? 'a' : 'e' ?> sotto di lui
        <?php else: ?>
          · nessuna utenza sotto
        <?php endif; ?>
      <?php else: ?>
        <span class="admin-user-badge is-sub">Sotto utente</span>
        · principale: <?= e((string) ($hierarchy['owner_name'] ?? '—')) ?>
      <?php endif; ?>
    </p>
  <?php endif; ?>

  <form class="form" method="post" action="<?= $editing ? '/admin/utenti/' . (int) $user['id'] : '/admin/utenti' ?>">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field">
        <label>Nome</label>
        <input name="name" required value="<?= e($old['name'] ?? ($user['name'] ?? '')) ?>" autocomplete="name">
        <?php if (!empty($errors['name'])): ?><span class="field-error"><?= e($errors['name']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label>Email</label>
        <input type="email" name="email" required value="<?= e($old['email'] ?? ($user['email'] ?? '')) ?>" autocomplete="off">
        <?php if (!empty($errors['email'])): ?><span class="field-error"><?= e($errors['email']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label><?= $editing ? 'Nuova password' : 'Password' ?></label>
        <input type="password" name="password" <?= $editing ? '' : 'required' ?> minlength="10" autocomplete="new-password" placeholder="<?= $editing ? 'Lascia vuoto per non cambiarla' : '' ?>">
        <?php if (!empty($errors['password'])): ?><span class="field-error"><?= e($errors['password']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label>Conferma password</label>
        <input type="password" name="password_confirmation" <?= $editing ? '' : 'required' ?> minlength="10" autocomplete="new-password">
      </div>
      <div class="field">
        <label for="user-quota">Spazio file massimo (MB)</label>
        <input id="user-quota" type="number" name="storage_quota_mb" min="1" max="102400" step="1" value="<?= e($quotaMb) ?>">
        <p class="muted field-hint">
          Default 200 MB, espandibile.
          <?php if ($editing): ?>
            Usati: <?= e(\App\Services\StorageQuota::formatBytes($storageUsed)) ?> / <?= e(\App\Services\StorageQuota::formatBytes($storageQuota)) ?>.
          <?php endif; ?>
        </p>
      </div>
      <?php if ($isMain): ?>
        <div class="field">
          <label for="user-profile">Profilo commerciale</label>
          <select id="user-profile" name="account_profile_id">
            <option value="">— Nessuno —</option>
            <?php foreach ($profiles as $profile): ?>
              <option
                value="<?= (int) $profile['id'] ?>"
                <?= (string) (int) $profile['id'] === (string) (int) $profileId ? 'selected' : '' ?>
                data-quota-mb="<?= (int) max(1, round(((int) ($profile['storage_quota_bytes'] ?? 0)) / 1048576)) ?>"
              >
                <?= e((string) $profile['name']) ?>
                · € <?= e(number_format((float) ($profile['monthly_price'] ?? 0), 2, ',', '.')) ?>/mese
                · <?= e(\App\Services\StorageQuota::formatBytes((int) ($profile['storage_quota_bytes'] ?? 0))) ?>
                <?= (int) ($profile['is_active'] ?? 0) !== 1 ? ' (disattivo)' : '' ?>
              </option>
            <?php endforeach; ?>
          </select>
          <p class="muted field-hint">Assegna un <a href="/admin/profili">profilo commerciale</a> a questo utente principale. Puoi comunque regolare lo spazio a mano.</p>
        </div>
      <?php endif; ?>
    </div>
    <button class="btn btn-primary" type="submit"><?= $editing ? 'Salva modifiche' : 'Crea utente' ?></button>
  </form>
</section>
<?php if ($isMain): ?>
<script>
(() => {
  const select = document.getElementById('user-profile');
  const quota = document.getElementById('user-quota');
  if (!(select instanceof HTMLSelectElement) || !(quota instanceof HTMLInputElement)) return;
  select.addEventListener('change', () => {
    const opt = select.selectedOptions[0];
    const mb = opt?.getAttribute('data-quota-mb');
    if (mb) quota.value = mb;
  });
})();
</script>
<?php endif; ?>
