<div class="auth-shell">
  <div class="auth-visual">
    <div>
      <p class="eyebrow">Admin</p>
      <h1>Verifica in due passaggi.</h1>
    </div>
    <p>Codice authenticator o codice di recupero.</p>
  </div>
  <div class="auth-form">
    <div class="auth-card">
      <h2>2FA amministratore</h2>
      <?php require dirname(__DIR__) . '/partials/flashes.php'; ?>
      <form class="form" method="post" action="/admin/login/2fa">
        <?= csrf_field() ?>
        <div class="field">
          <label for="code">Codice</label>
          <input id="code" type="text" name="code" required autocomplete="one-time-code">
        </div>
        <button class="btn btn-primary" type="submit">Conferma</button>
      </form>
    </div>
  </div>
</div>
