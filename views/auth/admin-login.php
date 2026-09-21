<div class="auth-shell">
  <div class="auth-visual">
    <div>
      <p class="eyebrow">Amministrazione</p>
      <h1>Pannello di controllo.</h1>
    </div>
    <p>Accesso riservato. Cambia subito la password predefinita e attiva la 2FA.</p>
  </div>
  <div class="auth-form">
    <div class="auth-card">
      <h2>Admin login</h2>
      <?php require dirname(__DIR__) . '/partials/flashes.php'; ?>
      <form class="form" method="post" action="/admin/login">
        <?= csrf_field() ?>
        <div class="field">
          <label for="email">Email</label>
          <input id="email" type="email" name="email" required value="<?= e($old['email'] ?? '') ?>">
        </div>
        <div class="field">
          <label for="password">Password</label>
          <input id="password" type="password" name="password" required>
        </div>
        <button class="btn btn-primary" type="submit">Entra</button>
      </form>
    </div>
  </div>
</div>
