<section class="card">
  <h2>Nuovo movimento</h2>
  <form class="form" method="post" action="/app/movimenti">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field">
        <label>Tipo</label>
        <select name="type">
          <option value="expense">Spesa</option>
          <option value="income">Entrata</option>
        </select>
      </div>
      <div class="field"><label>Importo</label><input type="number" step="0.01" min="0" name="amount" required></div>
      <div class="field">
        <label>Conto</label>
        <select name="account_id" required>
          <option value="">Seleziona</option>
          <?php foreach ($accounts as $account): ?>
            <option value="<?= (int) $account['id'] ?>"><?= e($account['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Categoria</label>
        <select name="category_id">
          <option value="">—</option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= (int) $cat['id'] ?>"><?= e($cat['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Membro</label>
        <select name="member_id">
          <option value="">—</option>
          <?php foreach ($members as $member): ?>
            <option value="<?= (int) $member['id'] ?>"><?= e($member['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label>Data</label><input type="date" name="occurred_on" required value="<?= e(date('Y-m-d')) ?>"></div>
      <div class="field"><label>Descrizione</label><input name="description"></div>
    </div>
    <button class="btn btn-primary" type="submit">Registra</button>
  </form>
</section>

<section class="card" style="margin-top:18px">
  <h2>Movimenti</h2>
  <table class="table">
    <thead><tr><th>Data</th><th>Descrizione</th><th>Conto</th><th>Importo</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($items as $tx): ?>
      <tr>
        <td><?= e($tx['occurred_on']) ?></td>
        <td><?= e($tx['description'] ?: $tx['category_name'] ?: '') ?></td>
        <td><?= e($tx['account_name'] ?? '') ?></td>
        <td><?= $tx['type'] === 'income' ? '+' : '-' ?><?= e(money((float) $tx['amount'])) ?></td>
        <td>
          <form method="post" action="/app/movimenti/<?= (int) $tx['id'] ?>/elimina" data-confirm="Eliminare il movimento?">
            <?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Elimina</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
