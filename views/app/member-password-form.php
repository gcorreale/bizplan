<?php
use App\Models\HouseholdPerson;

$person = is_array($person ?? null) ? $person : [];
$name = HouseholdPerson::displayName($person);
?>
<section class="card">
  <p><a href="/app/azienda">← Azienda</a></p>
  <div class="section-head">
    <h2>Reset password</h2>
  </div>
  <p class="muted">Imposta una password temporanea per <strong><?= e($name) ?></strong> (<?= e((string) ($person['email'] ?? '')) ?>). Al prossimo accesso dovrà sceglierne una nuova.</p>
  <form class="form" method="post" action="/app/azienda/componenti/<?= (int) $person['id'] ?>/password">
    <?= csrf_field() ?>
    <div class="grid-2 deadline-form-grid">
      <div class="field">
        <label for="reset-password">Nuova password</label>
        <input id="reset-password" type="password" name="password" minlength="10" required autocomplete="new-password">
      </div>
      <div class="field">
        <label for="reset-password2">Conferma password</label>
        <input id="reset-password2" type="password" name="password_confirmation" minlength="10" required autocomplete="new-password">
      </div>
    </div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit">Salva password</button>
      <a class="btn btn-ghost" href="/app/azienda">Annulla</a>
    </div>
  </form>
</section>
