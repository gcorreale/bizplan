<section class="card">
  <p><a href="/app/movimenti">← Tutti i movimenti</a></p>
  <h2>Nuovo movimento</h2>
  <form class="form" method="post" action="/app/movimenti">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field">
        <label>Tipo</label>
        <select name="type">
          <option value="expense" <?= ($old['type'] ?? 'expense') === 'expense' ? 'selected' : '' ?>>Spesa</option>
          <option value="income" <?= ($old['type'] ?? '') === 'income' ? 'selected' : '' ?>>Incasso</option>
        </select>
      </div>
      <div class="field">
        <label>Importo</label>
        <input type="number" step="0.01" min="0" name="amount" required value="<?= e($old['amount'] ?? '') ?>">
        <?php if (!empty($errors['amount'])): ?><span class="field-error"><?= e($errors['amount']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label>Conto</label>
        <select name="account_id" required>
          <option value="">Seleziona</option>
          <?php foreach ($accounts as $account): ?>
            <option value="<?= (int) $account['id'] ?>" <?= (string) ($old['account_id'] ?? '') === (string) $account['id'] ? 'selected' : '' ?>><?= e($account['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if (!empty($errors['account_id'])): ?><span class="field-error"><?= e($errors['account_id']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label>Categoria</label>
        <select name="category_id">
          <option value="">—</option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= (int) $cat['id'] ?>" <?= (string) ($old['category_id'] ?? '') === (string) $cat['id'] ? 'selected' : '' ?>><?= e($cat['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Membro famiglia</label>
        <select name="member_id">
          <option value="">—</option>
          <?php foreach ($members as $member): ?>
            <option value="<?= (int) $member['id'] ?>" <?= (string) ($old['member_id'] ?? '') === (string) $member['id'] ? 'selected' : '' ?>><?= e($member['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label>Data</label><input type="date" name="occurred_on" required value="<?= e($old['occurred_on'] ?? date('Y-m-d')) ?>"></div>
      <div class="field"><label>Descrizione</label><input name="description" value="<?= e($old['description'] ?? '') ?>"></div>
    </div>
    <button class="btn btn-primary" type="submit">Registra</button>
  </form>
</section>
