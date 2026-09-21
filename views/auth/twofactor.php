<div class="auth-shell">
  <div class="auth-visual">
    <div>
      <p class="eyebrow">Sicurezza</p>
      <h1>Secondo fattore.</h1>
    </div>
    <p>Inserisci il codice a 6 cifre dell'app authenticator, oppure un codice di recupero.</p>
  </div>
  <div class="auth-form">
    <div class="auth-card">
      <h2>Verifica 2FA</h2>
      <?php require dirname(__DIR__) . '/partials/flashes.php'; ?>
      <form class="form" method="post" action="/login/2fa">
        <?= csrf_field() ?>
        <div class="field">
          <label for="code">Codice</label>
          <input id="code" type="text" name="code" required inputmode="numeric" autocomplete="one-time-code" maxlength="16">
        </div>
        <button class="btn btn-primary" type="submit">Conferma</button>
      </form>
    </div>
  </div>
</div>
