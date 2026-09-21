<section class="card">
  <table class="table">
    <thead><tr><th>Nome</th><th>Email</th><th>2FA</th><th>Stato</th><th>Ultimo accesso</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($users as $user): ?>
      <tr>
        <td><?= e($user['name']) ?></td>
        <td><?= e($user['email']) ?></td>
        <td><?= (int)$user['twofa_enabled'] ? 'sì' : 'no' ?></td>
        <td><?= (int)$user['status'] ? 'attivo' : 'sospeso' ?></td>
        <td><?= e($user['last_login_at'] ?? '—') ?></td>
        <td>
          <form method="post" action="/admin/utenti/<?= (int) $user['id'] ?>/stato"><?= csrf_field() ?>
            <button class="btn btn-ghost btn-sm" type="submit"><?= (int)$user['status'] ? 'Sospendi' : 'Riattiva' ?></button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
