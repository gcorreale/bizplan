<div class="auth-shell">
  <?php $authPanel = 'forgot'; $authShowBanner = false; require dirname(__DIR__) . '/partials/auth-visual.php'; ?>
  <div class="auth-form">
    <div class="auth-card">
      <h2>Password dimenticata</h2>
      <?php require dirname(__DIR__) . '/partials/flashes.php'; ?>
      <form class="form" method="post" action="/password-dimenticata">
        <?= csrf_field() ?>
        <div class="field">
          <label for="email">Email</label>
          <input id="email" type="email" name="email" required value="<?= e($old['email'] ?? '') ?>" autocomplete="username">
        </div>
        <button class="btn btn-primary" type="submit">Invia il link</button>
      </form>
      <p class="muted"><a href="/login">Torna all'accesso</a></p>
    </div>
  </div>
</div>
