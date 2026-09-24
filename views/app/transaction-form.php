<?php
$transaction = $transaction ?? null;
$old = is_array($old ?? null) ? $old : [];
$editing = $transaction !== null;
$planned = !$editing && !empty($planned);
$current = static function (string $key, mixed $fallback = '') use ($old, $transaction) {
    if (array_key_exists($key, $old)) {
        return $old[$key];
    }
    if ($transaction !== null && array_key_exists($key, $transaction) && $transaction[$key] !== null) {
        return $transaction[$key];
    }
    return $fallback;
};
?>
<section class="card">
  <p><a href="/app/movimenti">← Tutti i movimenti</a></p>
  <h2><?= $editing ? 'Modifica movimento' : ($planned ? 'Spesa futura' : 'Nuovo movimento') ?></h2>
  <p class="muted">Se la data è successiva a oggi, il movimento non entra nel saldo dei conti e compare nella previsione della panoramica.</p>
  <form class="form" method="post" action="<?= $editing ? '/app/movimenti/' . (int) $transaction['id'] : '/app/movimenti' ?>">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field">
        <label>Tipo</label>
        <select name="type">
          <option value="expense" <?= (string) $current('type', 'expense') === 'expense' ? 'selected' : '' ?>>Spesa</option>
          <option value="income" <?= (string) $current('type', '') === 'income' ? 'selected' : '' ?>>Incasso</option>
        </select>
      </div>
      <div class="field">
        <label>Importo</label>
        <input type="number" step="0.01" min="0" name="amount" required value="<?= e($current('amount')) ?>">
        <?php if (!empty($errors['amount'])): ?><span class="field-error"><?= e($errors['amount']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label>Conto</label>
        <select name="account_id" required>
          <option value="">Seleziona</option>
          <?php foreach ($accounts as $account): ?>
            <option value="<?= (int) $account['id'] ?>" <?= (string) $current('account_id') === (string) $account['id'] ? 'selected' : '' ?>><?= e($account['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if (!empty($errors['account_id'])): ?><span class="field-error"><?= e($errors['account_id']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label>Categoria</label>
        <select name="category_id">
          <option value="">—</option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= (int) $cat['id'] ?>" <?= (string) $current('category_id') === (string) $cat['id'] ? 'selected' : '' ?>><?= e($cat['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Persona collegata</label>
        <select name="member_id">
          <option value="">—</option>
          <?php foreach ($members as $member): ?>
            <option value="<?= (int) $member['id'] ?>" <?= (string) $current('member_id') === (string) $member['id'] ? 'selected' : '' ?>><?= e($member['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label>Data</label><input type="date" name="occurred_on" required value="<?= e($current('occurred_on', $planned ? ($plannedDate ?? date('Y-m-d')) : date('Y-m-d'))) ?>"></div>
      <div class="field"><label>Descrizione</label><input name="description" value="<?= e($current('description')) ?>"></div>
    </div>
    <button class="btn btn-primary" type="submit"><?= icon('check', 'btn-icon') ?> <?= $editing ? 'Salva' : 'Registra' ?></button>
  </form>
</section>
