<?php
$mustChange = (int) ($authUser['must_change_password'] ?? 0) === 1;
$isOwner = false;
foreach ($shared as $person) {
    if ((int) $person['id'] === (int) ($authUser['id'] ?? 0) && ($person['role'] ?? '') === 'owner') {
        $isOwner = true;
    }
}
$photoUrl = trim((string) ($authUser['photo_path'] ?? ''));
if ($photoUrl !== '' && !str_starts_with($photoUrl, '/uploads/')) {
    $photoUrl = '';
}
$branding = is_array($branding ?? null) ? $branding : [];
$logoUrl = trim((string) ($branding['logo_path'] ?? ''));
if ($logoUrl !== '' && !str_starts_with($logoUrl, '/uploads/')) {
    $logoUrl = '';
}
$companyEmail = (string) ($branding['company_email'] ?? '');
$parts = preg_split('/\s+/', (string) ($authUser['name'] ?? '')) ?: [''];
$myInitials = strtoupper(mb_substr((string) $parts[0], 0, 1) . mb_substr((string) ($parts[1] ?? ''), 0, 1));
?>
<div class="grid-2">
  <section class="card">
    <h2>I tuoi dati</h2>
    <form class="form" method="post" action="/app/profilo" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <div class="field person-photo-field">
        <label for="profile-photo">Foto profilo</label>
        <div class="person-photo-row">
          <?php if ($photoUrl !== ''): ?>
            <img class="avatar avatar-img person-photo-preview" src="<?= e($photoUrl) ?>" alt="">
          <?php else: ?>
            <span class="avatar person-photo-preview" aria-hidden="true"><?= e($myInitials !== '' ? $myInitials : '?') ?></span>
          <?php endif; ?>
          <div>
            <input id="profile-photo" type="file" name="photo" accept="image/png,image/jpeg,image/webp">
            <p class="muted field-hint">Compare anche nell’elenco Azienda. PNG, JPG o WEBP.</p>
            <?php if ($photoUrl !== ''): ?>
              <label class="check"><input type="checkbox" name="remove_photo" value="1"> Rimuovi foto</label>
            <?php endif; ?>
          </div>
        </div>
      </div>
      <div class="field person-photo-field">
        <label for="company-logo">Logo aziendale</label>
        <div class="person-photo-row">
          <?php if ($logoUrl !== ''): ?>
            <img class="avatar avatar-img person-photo-preview" src="<?= e($logoUrl) ?>" alt="">
          <?php else: ?>
            <span class="avatar person-photo-preview" aria-hidden="true">L</span>
          <?php endif; ?>
          <div>
            <input id="company-logo" type="file" name="company_logo" accept="image/png,image/jpeg,image/webp">
            <p class="muted field-hint">Usato nelle stampe al posto del logo di sistema. PNG, JPG o WEBP.</p>
            <?php if ($logoUrl !== ''): ?>
              <label class="check"><input type="checkbox" name="remove_company_logo" value="1"> Rimuovi logo</label>
            <?php endif; ?>
          </div>
        </div>
      </div>
      <div class="field"><label>Nome</label><input name="name" required value="<?= e($authUser['name'] ?? '') ?>"></div>
      <div class="field"><label>Email</label><input type="email" name="email" required value="<?= e($authUser['email'] ?? '') ?>"></div>
      <div class="field">
        <label for="company-email">Email aziendale</label>
        <input id="company-email" type="email" name="company_email" value="<?= e($companyEmail) ?>" placeholder="opzionale, per le comunicazioni">
        <p class="muted field-hint">Se vuota, le comunicazioni usano l’email di sistema.</p>
      </div>
      <div class="field"><label>Nome utente</label><input name="username" maxlength="60" value="<?= e((string) ($authUser['username'] ?? '')) ?>" autocomplete="username" placeholder="opzionale"></div>
      <div class="field"><label><?= $mustChange ? 'Nuova password' : 'Nuova password (opzionale)' ?></label><input type="password" name="password" minlength="10" autocomplete="new-password" <?= $mustChange ? 'required' : '' ?>></div>
      <div class="field"><label>Conferma password</label><input type="password" name="password_confirmation" autocomplete="new-password"></div>
      <label class="check">
        <input type="checkbox" name="newsletter" value="1" <?= (int) ($authUser['newsletter_opt_in'] ?? 0) === 1 ? 'checked' : '' ?>>
        Voglio ricevere la newsletter periodica
      </label>
      <label class="check">
        <input type="checkbox" name="share_balance" value="1" <?= (int) ($authUser['share_balance'] ?? 0) === 1 ? 'checked' : '' ?>>
        Mostra il mio saldo agli altri componenti dell'azienda
      </label>
      <p class="muted">Se è attivo, in panoramica gli altri vedono il saldo dei tuoi conti quando il filtro include te.</p>
      <label class="check">
        <input type="checkbox" name="show_balance" value="1" <?= (int) ($authUser['show_balance'] ?? 1) === 1 ? 'checked' : '' ?>>
        Visualizza saldo
      </label>
      <p class="muted">Se è attivo, in panoramica e nei conti vedi il saldo calcolato con entrate e uscite.</p>
      <label class="check">
        <input type="checkbox" name="piggy_enabled" value="1" <?= (int) ($authUser['piggy_enabled'] ?? 0) === 1 ? 'checked' : '' ?>>
        Abilita Salvadanaio
      </label>
      <p class="muted">Se è attivo, nel menu compare Salvadanaio. Un versamento non è una spesa e viene tolto dal saldo del conto. Un prelievo lo rimette su un conto oppure lo sposta in contanti.</p>

      <h3 style="margin-top:18px">Moduli</h3>
      <p class="muted">Attiva o disattiva le sezioni del menu. Di default sono tutte attive. I moduli fuori piano restano bloccati.</p>
      <div class="module-toggles">
        <?php
          $modules = is_array($modules ?? null) ? $modules : user_modules($authUser ?? null);
          $planModules = is_array($planModules ?? null) ? $planModules : plan_modules($authUser ?? null);
          $moduleLabels = is_array($moduleLabels ?? null) ? $moduleLabels : app_modules();
          foreach ($moduleLabels as $key => $label):
            $inPlan = !empty($planModules[$key]);
        ?>
          <?php if ($inPlan): ?>
            <label class="check">
              <input type="checkbox" name="module_<?= e($key) ?>" value="1" <?= !empty($modules[$key]) ? 'checked' : '' ?>>
              <?= e($label) ?>
            </label>
          <?php else: ?>
            <label class="check module-locked">
              <input type="checkbox" disabled>
              <span>
                <?= e($label) ?>
                <span class="muted module-locked-note"> — non incluso nel piano · <a href="/prezzi">Vedi i piani</a></span>
              </span>
            </label>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>

      <?php if (!empty($isOwner)): ?>
        <h3 style="margin-top:18px">Privacy aziendale</h3>
        <p class="muted">Testo privacy specifico della tua azienda (oltre all’informativa globale del sito).</p>
        <div class="field">
          <label for="privacy-text">Informativa privacy azienda</label>
          <textarea id="privacy-text" name="privacy_text" rows="6" placeholder="Descrivi come gestisci i dati dei colleghi e dei clienti…"><?= e((string) ($branding['privacy_text'] ?? '')) ?></textarea>
        </div>
      <?php endif; ?>

      <button class="btn btn-primary" type="submit"><?= icon('check', 'btn-icon') ?> Salva profilo</button>
    </form>
    <p class="muted" style="margin-top:14px">
      <a href="/privacy" target="_blank" rel="noopener">Privacy globale</a>
      · <a href="/cookie">Gestisci i cookie</a>
      · <a href="/app/azienda?tab=dati">Esporta o importa i tuoi dati</a>
    </p>
  </section>
  <section class="card">
    <h2>Azienda condivisa</h2>
    <p class="muted">Gli inviti si gestiscono da Azienda. Chi viene invitato deve accettare: solo allora calendario, spese e budget si sommano. Solo il referente può invitare o rimuovere qualcuno.</p>
    <p><a class="btn btn-accent" href="/app/azienda">Apri azienda</a></p>
    <div class="people" style="margin-top:18px">
      <?php foreach ($shared as $person):
        $parts = preg_split('/\s+/', (string) $person['name']) ?: [''];
        $initials = strtoupper(mb_substr((string) $parts[0], 0, 1) . mb_substr((string) ($parts[1] ?? ''), 0, 1));
      ?>
        <article class="person">
          <span class="avatar"><?= e($initials) ?></span>
          <div>
            <strong><?= e($person['name']) ?></strong>
            <p class="muted"><?= e($person['email']) ?><?= $person['role'] === 'owner' ? ' · referente' : '' ?></p>
          </div>
          <?php if (count($shared) > 1 && (int) $person['id'] === (int) ($authUser['id'] ?? 0)): ?>
            <form method="post" action="/app/profilo/condividi/<?= (int) $person['id'] ?>/rimuovi" data-confirm="Uscire dall'azienda condivisa?">
              <?= csrf_field() ?>
              <button class="btn btn-ghost btn-sm" type="submit">Esci</button>
            </form>
          <?php elseif ($isOwner && count($shared) > 1): ?>
            <form method="post" action="/app/profilo/condividi/<?= (int) $person['id'] ?>/rimuovi" data-confirm="Interrompere la condivisione con questo utente?">
              <?= csrf_field() ?>
              <button class="btn btn-ghost btn-sm" type="submit">Rimuovi</button>
            </form>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
  </section>
</div>
