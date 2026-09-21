<section class="card">
  <form class="form" method="post" action="/app/profilo">
    <?= csrf_field() ?>
    <div class="field"><label>Nome</label><input name="name" required value="<?= e($authUser['name'] ?? '') ?>"></div>
    <div class="field"><label>Email</label><input type="email" name="email" required value="<?= e($authUser['email'] ?? '') ?>"></div>
    <div class="field"><label>Nuova password (opzionale)</label><input type="password" name="password" minlength="10" autocomplete="new-password"></div>
    <div class="field"><label>Conferma password</label><input type="password" name="password_confirmation" autocomplete="new-password"></div>
    <button class="btn btn-primary" type="submit">Salva profilo</button>
  </form>
</section>
