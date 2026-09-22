<section class="card">
  <h2>Aggiungi utente</h2>
  <p class="muted">Puoi aggiungere solo un account già registrato. Da quel momento incassi e spese si sommano per tutti i componenti.</p>
  <form class="form" method="post" action="/app/famiglia">
    <?= csrf_field() ?>
    <div class="field">
      <label for="member-email">Email dell'utente</label>
      <input id="member-email" type="email" name="email" required placeholder="nome@email.it" value="<?= e($old['email'] ?? '') ?>">
    </div>
    <button class="btn btn-primary" type="submit">Aggiungi</button>
  </form>
</section>
<section class="card" style="margin-top:18px">
  <table class="table">
    <thead><tr><th>Nome</th><th>Email</th><th>Ruolo</th><th></th></tr></thead>
    <tbody>
    <?php if ($members === []): ?>
      <tr><td colspan="4" class="muted">Nessun componente.</td></tr>
    <?php endif; ?>
    <?php foreach ($members as $person): ?>
      <tr>
        <td><?= e($person['name']) ?></td>
        <td><?= e($person['email']) ?></td>
        <td><?= $person['role'] === 'owner' ? 'referente' : 'componente' ?></td>
        <td class="row-actions">
          <?php if (count($members) > 1 && (int) $person['id'] !== (int) ($authUser['id'] ?? 0)): ?>
            <form method="post" action="/app/famiglia/<?= (int) $person['id'] ?>/elimina" data-confirm="Interrompere la condivisione con questo utente?">
              <?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Rimuovi</button>
            </form>
          <?php elseif (count($members) > 1): ?>
            <form method="post" action="/app/famiglia/<?= (int) $person['id'] ?>/elimina" data-confirm="Uscire dalla famiglia condivisa?">
              <?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Esci</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
