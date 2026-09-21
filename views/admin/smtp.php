<section class="card">
  <form class="form" method="post" action="/admin/smtp">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field"><label>Host</label><input name="smtp_host" value="<?= e(setting('smtp_host')) ?>"></div>
      <div class="field"><label>Porta</label><input name="smtp_port" value="<?= e(setting('smtp_port')) ?>"></div>
      <div class="field"><label>Utente</label><input name="smtp_user" value="<?= e(setting('smtp_user')) ?>" autocomplete="off"></div>
      <div class="field"><label>Password (lascia vuoto per non cambiare)</label><input type="password" name="smtp_pass" autocomplete="new-password"></div>
      <div class="field">
        <label>Cifratura</label>
        <select name="smtp_encryption">
          <?php foreach (['tls','ssl','none'] as $enc): ?>
            <option value="<?= e($enc) ?>" <?= setting('smtp_encryption') === $enc ? 'selected' : '' ?>><?= e($enc) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label>From email</label><input type="email" name="smtp_from_email" value="<?= e(setting('smtp_from_email')) ?>"></div>
      <div class="field"><label>From name</label><input name="smtp_from_name" value="<?= e(setting('smtp_from_name')) ?>"></div>
    </div>
    <button class="btn btn-primary" type="submit">Salva SMTP</button>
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
