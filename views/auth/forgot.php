<div class="auth-shell">
  <div class="auth-visual">
    <div>
      <p class="eyebrow">FamilyPlan</p>
      <h1>Recupera l'accesso.</h1>
    </div>
    <p>Ti inviamo un link valido per un'ora. Non indichiamo se l'email è registrata.</p>
  </div>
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
