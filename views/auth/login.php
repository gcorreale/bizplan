<div class="auth-shell">
  <?php $authPanel = 'login'; $authShowBanner = true; require dirname(__DIR__) . '/partials/auth-visual.php'; ?>
  <div class="auth-form">
    <div class="auth-card">
      <div class="auth-brand"><?= brand_html('/') ?></div>
      <h2>Accedi</h2>
      <?php require dirname(__DIR__) . '/partials/flashes.php'; ?>
      <form class="form" method="post" action="/login">
        <?= csrf_field() ?>
        <div class="field">
          <label for="email">Email o nome utente</label>
          <input id="email" type="text" name="email" required value="<?= e($old['email'] ?? '') ?>" autocomplete="username">
        </div>
        <div class="field">
          <label for="password">Password</label>
          <input id="password" type="password" name="password" required autocomplete="current-password">
        </div>
        <button class="btn btn-primary" type="submit">Entra</button>
      </form>
      <p class="muted"><a href="/password-dimenticata">Password dimenticata?</a></p>
      <p class="muted">Non hai un account? <a href="/register">Registrati gratis</a></p>
    </div>
  </div>
</div>
