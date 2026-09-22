<?php
$filters = $filters ?? ['type' => '', 'from' => '', 'to' => '', 'user_id' => 0, 'q' => ''];
$shownIncome = 0.0;
$shownExpense = 0.0;
foreach ($items as $tx) {
    if ($tx['type'] === 'income') {
        $shownIncome += (float) $tx['amount'];
    } elseif ($tx['type'] === 'expense') {
        $shownExpense += (float) $tx['amount'];
    }
}
?>
<section class="card">
  <div class="section-head">
    <h2>Filtra movimenti condivisi</h2>
    <p class="muted">Incassi <?= e(money($shownIncome)) ?> · Spese <?= e(money($shownExpense)) ?></p>
  </div>
  <form class="filters" method="get" action="/app/movimenti">
    <div class="pills">
      <?php foreach (['' => 'Tutti', 'income' => 'Incassi', 'expense' => 'Spese'] as $value => $label): ?>
        <label class="pill <?= ($filters['type'] ?? '') === $value ? 'is-on' : '' ?>">
          <input type="radio" name="type" value="<?= e($value) ?>" <?= ($filters['type'] ?? '') === $value ? 'checked' : '' ?>>
          <?= e($label) ?>
        </label>
      <?php endforeach; ?>
    </div>
    <div class="grid-2">
      <div class="field"><label>Dal</label><input type="date" name="from" value="<?= e($filters['from'] ?? '') ?>"></div>
      <div class="field"><label>Al</label><input type="date" name="to" value="<?= e($filters['to'] ?? '') ?>"></div>
      <div class="field">
        <label>Componente</label>
        <select name="user_id">
          <option value="0">Tutti</option>
          <?php foreach ($shared as $person): ?>
            <option value="<?= (int) $person['id'] ?>" <?= (int) ($filters['user_id'] ?? 0) === (int) $person['id'] ? 'selected' : '' ?>><?= e($person['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label>Cerca</label><input name="q" value="<?= e($filters['q'] ?? '') ?>" placeholder="Descrizione"></div>
    </div>
    <div class="row-actions">
      <button class="btn btn-primary btn-sm" type="submit">Applica filtri</button>
      <a class="btn btn-ghost btn-sm" href="/app/movimenti">Azzera</a>
    </div>
  </form>
</section>

<section class="card" id="movement-form" style="margin-top:18px" <?= empty($errors) ? 'hidden' : '' ?>>
  <div class="section-head">
    <h2>Nuovo movimento</h2>
    <button class="btn btn-ghost btn-sm" type="button" data-close-movement>Chiudi</button>
  </div>
  <form class="form" method="post" action="/app/movimenti">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field">
        <label>Tipo</label>
        <select name="type">
          <option value="expense">Spesa</option>
          <option value="income">Incasso</option>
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
        <label>Membro famiglia</label>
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
  <div class="section-head">
    <h2>Movimenti</h2>
    <button class="btn btn-primary" type="button" data-new-movement>Nuovo movimento</button>
  </div>
  <?php if (empty($items)): ?>
    <p class="muted">Nessun movimento con questi filtri.</p>
  <?php else: ?>
  <table class="table">
    <thead><tr><th>Data</th><th>Descrizione</th><th>Chi</th><th>Conto</th><th>Importo</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($items as $tx): ?>
      <tr>
        <td><?= e($tx['occurred_on']) ?></td>
        <td><?= e($tx['description'] ?: $tx['category_name'] ?: '') ?></td>
        <td><?= e($tx['owner_name'] ?? '') ?></td>
        <td><?= e($tx['account_name'] ?? '') ?></td>
        <td class="<?= $tx['type'] === 'income' ? 'amt-in' : 'amt-out' ?>"><?= $tx['type'] === 'income' ? '+' : '−' ?><?= e(money((float) $tx['amount'])) ?></td>
        <td>
          <?php if ((int) $tx['user_id'] === (int) ($authUser['id'] ?? 0)): ?>
          <form method="post" action="/app/movimenti/<?= (int) $tx['id'] ?>/elimina" data-confirm="Eliminare il movimento?">
            <?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Elimina</button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>
