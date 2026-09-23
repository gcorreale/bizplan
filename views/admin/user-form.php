<?php $editing = isset($user); ?>
<section class="card">
  <p><a href="/admin/utenti">← Tutti gli utenti</a></p>
  <h2><?= $editing ? 'Modifica utente' : 'Nuovo utente' ?></h2>
  <p class="lede"><?= $editing
    ? 'Puoi cambiare nome ed email. Se imposti una nuova password, al prossimo accesso la persona dovrà sceglierne un\'altra.'
    : 'L\'account è subito attivo e ha le categorie iniziali. Al primo accesso dovrà scegliere una nuova password.' ?></p>
  <form class="form" method="post" action="<?= $editing ? '/admin/utenti/' . (int) $user['id'] : '/admin/utenti' ?>">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field">
        <label>Nome</label>
        <input name="name" required value="<?= e($old['name'] ?? ($user['name'] ?? '')) ?>" autocomplete="name">
        <?php if (!empty($errors['name'])): ?><span class="field-error"><?= e($errors['name']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label>Email</label>
        <input type="email" name="email" required value="<?= e($old['email'] ?? ($user['email'] ?? '')) ?>" autocomplete="off">
        <?php if (!empty($errors['email'])): ?><span class="field-error"><?= e($errors['email']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label><?= $editing ? 'Nuova password' : 'Password' ?></label>
        <input type="password" name="password" <?= $editing ? '' : 'required' ?> minlength="10" autocomplete="new-password" placeholder="<?= $editing ? 'Lascia vuoto per non cambiarla' : '' ?>">
        <?php if (!empty($errors['password'])): ?><span class="field-error"><?= e($errors['password']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label>Conferma password</label>
        <input type="password" name="password_confirmation" <?= $editing ? '' : 'required' ?> minlength="10" autocomplete="new-password">
      </div>
    </div>
    <button class="btn btn-primary" type="submit"><?= $editing ? 'Salva modifiche' : 'Crea utente' ?></button>
  </form>
</section>
