<section class="card">
  <p class="lede">Logo, icona e colori si impostano in <a href="/admin/aspetto">Aspetto</a> e valgono per tutti.</p>
  <form class="form" method="post" action="/admin/impostazioni">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field"><label>Nome sito</label><input name="site_name" value="<?= e(setting('site_name')) ?>"></div>
      <div class="field"><label>Tagline</label><input name="site_tagline" value="<?= e(setting('site_tagline')) ?>"></div>
      <div class="field"><label>Email contatto</label><input type="email" name="contact_email" value="<?= e(setting('contact_email')) ?>"></div>
      <div class="field"><label>Timezone</label><input name="timezone" value="<?= e(setting('timezone')) ?>"></div>
    </div>
    <label><input type="checkbox" name="registration_open" <?= setting('registration_open') === '1' ? 'checked' : '' ?>> Registrazioni aperte</label>
    <label><input type="checkbox" name="force_2fa" <?= setting('force_2fa') === '1' ? 'checked' : '' ?>> Forza 2FA per gli utenti</label>
    <label><input type="checkbox" name="analytics_enabled" <?= setting('analytics_enabled') === '1' ? 'checked' : '' ?>> Traccia le visite pubbliche</label>
    <label><input type="checkbox" name="maintenance" <?= setting('maintenance') === '1' ? 'checked' : '' ?>> Manutenzione (flag)</label>
    <button class="btn btn-primary" type="submit">Salva parametri</button>
  </form>
</section>
