<div class="auth-shell">
  <div class="auth-visual">
    <div>
      <p class="eyebrow">BizPlan</p>
      <h1>Bentornato nella tua casa digitale.</h1>
    </div>
    <p>Ogni dato resta visibile solo a te. Attiva la 2FA per un livello in più.</p>
    <?php banner_slot('auth_side'); ?>
  </div>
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
