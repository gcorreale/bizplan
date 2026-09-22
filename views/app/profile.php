<div class="grid-2">
  <section class="card">
    <h2>I tuoi dati</h2>
    <form class="form" method="post" action="/app/profilo">
      <?= csrf_field() ?>
      <div class="field"><label>Nome</label><input name="name" required value="<?= e($authUser['name'] ?? '') ?>"></div>
      <div class="field"><label>Email</label><input type="email" name="email" required value="<?= e($authUser['email'] ?? '') ?>"></div>
      <div class="field"><label>Nuova password (opzionale)</label><input type="password" name="password" minlength="10" autocomplete="new-password"></div>
      <div class="field"><label>Conferma password</label><input type="password" name="password_confirmation" autocomplete="new-password"></div>
      <label class="check">
        <input type="checkbox" name="newsletter" value="1" <?= (int) ($authUser['newsletter_opt_in'] ?? 0) === 1 ? 'checked' : '' ?>>
        Voglio ricevere la newsletter periodica
      </label>
      <button class="btn btn-primary" type="submit">Salva profilo</button>
    </form>
    <p class="muted" style="margin-top:14px"><a href="/cookie">Gestisci i cookie</a></p>
  </section>
  <section class="card">
    <h2>Condividi la famiglia</h2>
    <p class="muted">Aggiungi un utente già registrato. Da quel momento incassi e spese si sommano per tutti i componenti.</p>
    <form class="form" method="post" action="/app/profilo/condividi">
      <?= csrf_field() ?>
      <div class="field"><label>Email dell'utente</label><input type="email" name="email" required placeholder="nome@email.it"></div>
      <button class="btn btn-accent" type="submit">Aggiungi componente</button>
    </form>
    <div class="people" style="margin-top:18px">
      <?php foreach ($shared as $person):
        $parts = preg_split('/\s+/', (string) $person['name']) ?: [''];
        $initials = strtoupper(mb_substr((string) $parts[0], 0, 1) . mb_substr((string) ($parts[1] ?? ''), 0, 1));
      ?>
        <article class="person">
          <span class="avatar"><?= e($initials) ?></span>
          <div>
            <strong><?= e($person['name']) ?></strong>
            <p class="muted"><?= e($person['email']) ?><?= $person['role'] === 'owner' ? ' · referente' : '' ?></p>
          </div>
          <?php if (count($shared) > 1 && ((int) $person['id'] !== (int) ($authUser['id'] ?? 0) || $person['role'] !== 'owner' || count($shared) > 1)): ?>
            <?php if ((int) $person['id'] !== (int) ($authUser['id'] ?? 0)): ?>
            <form method="post" action="/app/profilo/condividi/<?= (int) $person['id'] ?>/rimuovi" data-confirm="Interrompere la condivisione con questo utente?">
              <?= csrf_field() ?>
              <button class="btn btn-ghost btn-sm" type="submit">Rimuovi</button>
            </form>
            <?php elseif (count($shared) > 1): ?>
            <form method="post" action="/app/profilo/condividi/<?= (int) $person['id'] ?>/rimuovi" data-confirm="Uscire dalla famiglia condivisa?">
              <?= csrf_field() ?>
              <button class="btn btn-ghost btn-sm" type="submit">Esci</button>
            </form>
            <?php endif; ?>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
  </section>
</div>
