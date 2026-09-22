<div class="auth-shell">
  <div class="auth-visual">
    <div>
      <p class="eyebrow">FamilyPlan</p>
      <h1>Crea lo spazio della tua famiglia.</h1>
    </div>
    <p>Registrazione gratuita. Potrai attivare l'autenticazione a due fattori dal primo accesso.</p>
    <?php banner_slot('auth_side'); ?>
  </div>
  <div class="auth-form">
    <div class="auth-card">
      <h2>Registrati</h2>
      <?php require dirname(__DIR__) . '/partials/flashes.php'; ?>
      <form class="form" method="post" action="/register">
        <?= csrf_field() ?>
        <div class="honeypot"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
        <div class="field">
          <label for="name">Nome</label>
          <input id="name" type="text" name="name" required value="<?= e($old['name'] ?? '') ?>">
          <?php if (!empty($errors['name'])): ?><span class="field-error"><?= e($errors['name']) ?></span><?php endif; ?>
        </div>
        <div class="field">
          <label for="email">Email</label>
          <input id="email" type="email" name="email" required value="<?= e($old['email'] ?? '') ?>" autocomplete="username">
          <?php if (!empty($errors['email'])): ?><span class="field-error"><?= e($errors['email']) ?></span><?php endif; ?>
        </div>
        <div class="field">
          <label for="password">Password (min. 10 caratteri)</label>
          <input id="password" type="password" name="password" required minlength="10" autocomplete="new-password">
          <?php if (!empty($errors['password'])): ?><span class="field-error"><?= e($errors['password']) ?></span><?php endif; ?>
        </div>
        <div class="field">
          <label for="password_confirmation">Conferma password</label>
          <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password">
        </div>
        <label class="check">
          <input type="checkbox" name="newsletter" value="1" <?= !empty($old['newsletter']) ? 'checked' : '' ?>>
          Voglio ricevere la newsletter periodica
        </label>
        <p class="muted">Facoltativo. Puoi attivarla o disattivarla in seguito dal profilo.</p>
        <?php if (!empty($survey['questions'])): ?>
          <div class="survey-box">
            <h3><?= e($survey['title']) ?></h3>
            <?php $questions = $survey['questions']; require dirname(__DIR__) . '/partials/survey-fields.php'; ?>
          </div>
        <?php endif; ?>
        <button class="btn btn-primary" type="submit">Crea account</button>
      </form>
      <p class="muted">Hai già un account? <a href="/login">Accedi</a></p>
    </div>
  </div>
</div>
