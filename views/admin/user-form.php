<section class="card">
  <p><a href="/admin/utenti">← Tutti gli utenti</a></p>
  <h2>Nuovo utente</h2>
  <p class="lede">L'account è subito attivo e ha le categorie iniziali. La persona entra da Accedi con questi dati.</p>
  <form class="form" method="post" action="/admin/utenti">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field">
        <label>Nome</label>
        <input name="name" required value="<?= e($old['name'] ?? '') ?>" autocomplete="name">
        <?php if (!empty($errors['name'])): ?><span class="field-error"><?= e($errors['name']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label>Email</label>
        <input type="email" name="email" required value="<?= e($old['email'] ?? '') ?>" autocomplete="off">
        <?php if (!empty($errors['email'])): ?><span class="field-error"><?= e($errors['email']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label>Password</label>
        <input type="password" name="password" required minlength="10" autocomplete="new-password">
        <?php if (!empty($errors['password'])): ?><span class="field-error"><?= e($errors['password']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label>Conferma password</label>
        <input type="password" name="password_confirmation" required minlength="10" autocomplete="new-password">
      </div>
    </div>
    <button class="btn btn-primary" type="submit">Crea utente</button>
  </form>
</section>
