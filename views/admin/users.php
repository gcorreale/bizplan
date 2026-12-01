<section class="card">
  <div class="section-head">
    <h2>Utenti</h2>
    <a class="btn btn-primary" href="/admin/utenti/nuovo">Nuovo utente</a>
  </div>
  <table class="table">
    <thead><tr><th>Nome</th><th>Email</th><th>2FA</th><th>Stato</th><th>Ultimo accesso</th><th></th></tr></thead>
    <tbody>
    <?php if ($users === []): ?>
      <tr><td colspan="6" class="muted">Nessun utente registrato.</td></tr>
    <?php endif; ?>
    <?php foreach ($users as $user): ?>
      <tr>
        <td><?= e($user['name']) ?></td>
        <td><?= e($user['email']) ?></td>
        <td><?= (int) $user['twofa_enabled'] ? 'sì' : 'no' ?></td>
          <td><?= (int) $user['status'] ? 'attivo' : 'disattivato' ?></td>
        <td><?= e($user['last_login_at'] ?? '—') ?></td>
        <td class="row-actions">
          <a class="btn btn-ghost btn-sm" href="/admin/utenti/<?= (int) $user['id'] ?>">Modifica</a>
          <form method="post" action="/admin/utenti/<?= (int) $user['id'] ?>/stato"><?= csrf_field() ?>
            <button class="btn btn-ghost btn-sm" type="submit"><?= (int) $user['status'] ? 'Disattiva' : 'Riattiva' ?></button>
          </form>
          <form method="post" action="/admin/utenti/<?= (int) $user['id'] ?>/elimina" data-confirm="Eliminare definitivamente <?= e((string) $user['name']) ?>? L'account e i suoi dati operativi verranno cancellati."><?= csrf_field() ?>
            <button class="btn btn-ghost btn-sm" type="submit">Elimina</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
