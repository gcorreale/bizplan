<section class="card">
  <p class="lede">Logo, icona e colori si impostano in <a href="/admin/aspetto">Aspetto</a> e valgono per tutti.</p>
  <form class="form" method="post" action="/admin/impostazioni">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field"><label>Nome sito</label><input name="site_name" value="<?= e(setting('site_name')) ?>"></div>
      <div class="field"><label>Tagline</label><input name="site_tagline" value="<?= e(setting('site_tagline')) ?>"></div>
      <div class="field"><label>Email contatto</label><input type="email" name="contact_email" value="<?= e(setting('contact_email')) ?>"></div>
      <div class="field"><label>Timezone</label><input name="timezone" value="<?= e(setting('timezone')) ?>"></div>
      <div class="field">
        <label for="app-version">Versione</label>
        <input id="app-version" name="app_version" maxlength="24" value="<?= e(setting('app_version')) ?>" placeholder="V. 1.1">
      </div>
    </div>
    <p class="muted">La versione compare in fondo al menu dell'area personale, per esempio V. 1.1.</p>
    <div class="field">
      <label for="about-text">Pagina About</label>
      <textarea id="about-text" name="about_text" rows="8" maxlength="4000"><?= e(setting('about_text')) ?></textarea>
    </div>
    <p class="muted">È il testo della pagina aperta dal link About, in fondo al menu. Una riga vuota inizia un nuovo paragrafo.</p>
    <label><input type="checkbox" name="registration_open" <?= setting('registration_open') === '1' ? 'checked' : '' ?>> Registrazioni aperte</label>
    <label><input type="checkbox" name="force_2fa" <?= setting('force_2fa') === '1' ? 'checked' : '' ?>> Forza 2FA per gli utenti</label>
    <label><input type="checkbox" name="analytics_enabled" <?= setting('analytics_enabled') === '1' ? 'checked' : '' ?>> Traccia le visite pubbliche</label>
    <label><input type="checkbox" name="maintenance" <?= setting('maintenance') === '1' ? 'checked' : '' ?>> Manutenzione (flag)</label>
    <h2 style="margin-top:22px">SMTP</h2>
    <div class="grid-2">
      <div class="field"><label>Host</label><input name="smtp_host" value="<?= e(setting('smtp_host')) ?>"></div>
      <div class="field"><label>Porta</label><input name="smtp_port" value="<?= e(setting('smtp_port')) ?>"></div>
      <div class="field"><label>Utente</label><input name="smtp_user" value="<?= e(setting('smtp_user')) ?>" autocomplete="off"></div>
      <div class="field"><label>Password (lascia vuoto per non cambiare)</label><input type="password" name="smtp_pass" autocomplete="new-password"></div>
      <div class="field">
        <label>Cifratura</label>
        <select name="smtp_encryption">
          <?php foreach (['tls', 'ssl', 'none'] as $enc): ?>
            <option value="<?= e($enc) ?>" <?= setting('smtp_encryption') === $enc ? 'selected' : '' ?>><?= e($enc) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label>From email</label><input type="email" name="smtp_from_email" value="<?= e(setting('smtp_from_email')) ?>"></div>
      <div class="field"><label>From name</label><input name="smtp_from_name" value="<?= e(setting('smtp_from_name')) ?>"></div>
    </div>
    <button class="btn btn-primary" type="submit">Salva parametri</button>
  </form>
</section>
<section class="card" style="margin-top:18px">
  <h2>Invio di prova</h2>
  <form class="form inline" method="post" action="/admin/smtp/test">
    <?= csrf_field() ?>
    <div class="field"><label>Destinatario</label><input type="email" name="to" value="<?= e(setting('contact_email')) ?>"></div>
    <button class="btn btn-accent" type="submit">Invia test</button>
  </form>
</section>
