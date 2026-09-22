<div class="auth-shell">
  <div class="auth-visual">
    <div>
      <p class="eyebrow">FamilyPlan</p>
      <h1>Scegli una password nuova.</h1>
    </div>
    <p>Almeno 10 caratteri. Il link usato qui non funziona una seconda volta.</p>
  </div>
  <div class="auth-form">
    <div class="auth-card">
      <h2>Nuova password</h2>
      <?php require dirname(__DIR__) . '/partials/flashes.php'; ?>
      <form class="form" method="post" action="/password/reimposta">
        <?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <div class="field">
          <label for="password">Password</label>
          <input id="password" type="password" name="password" required minlength="10" autocomplete="new-password">
          <?php if (!empty($errors['password'])): ?><span class="field-error"><?= e($errors['password']) ?></span><?php endif; ?>
        </div>
        <div class="field">
          <label for="password_confirmation">Conferma password</label>
          <input id="password_confirmation" type="password" name="password_confirmation" required minlength="10" autocomplete="new-password">
        </div>
        <button class="btn btn-primary" type="submit">Salva password</button>
      </form>
    </div>
  </div>
</div>
