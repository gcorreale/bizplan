<?php
$editing = is_array($account);
$account = is_array($account) ? $account : [];
$old = is_array($old ?? null) ? $old : [];
$types = [
    'checking' => 'Conto corrente',
    'savings' => 'Risparmio',
    'cash' => 'Contanti',
    'credit' => 'Carta',
    'other' => 'Altro',
];
$name = $old['name'] ?? ($account['name'] ?? '');
$type = $old['type'] ?? ($account['type'] ?? 'checking');
$opening = $old['opening_balance'] ?? ($account['opening_balance'] ?? '0');
$current = $old['current_balance'] ?? ($currentBalance ?? $opening);
$currency = $old['currency'] ?? ($account['currency'] ?? 'EUR');
$color = $old['color'] ?? ($account['color'] ?? '#1F5C45');
$archived = array_key_exists('is_archived', $old) ? $old['is_archived'] !== '' : (int) ($account['is_archived'] ?? 0) === 1;
$amountValue = static function (mixed $value): string {
    return is_numeric($value) ? number_format((float) $value, 2, '.', '') : '0.00';
};
?>
<section class="card">
  <p><a href="/app/conti">← Tutti i conti</a></p>
  <h2><?= $editing ? 'Modifica conto' : 'Nuovo conto' ?></h2>
  <form class="form" method="post" action="<?= $editing ? '/app/conti/' . (int) $account['id'] : '/app/conti' ?>">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field">
        <label>Nome</label>
        <input name="name" required value="<?= e($name) ?>">
        <?php if (!empty($errors['name'])): ?><span class="field-error"><?= e($errors['name']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label>Tipo</label>
        <select name="type">
          <?php foreach ($types as $value => $label): ?>
            <option value="<?= e($value) ?>" <?= $type === $value ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Saldo iniziale</label>
        <input type="number" step="0.01" name="opening_balance" required value="<?= e($amountValue($opening)) ?>">
        <span class="muted">Prima dei movimenti.</span>
        <?php if (!empty($errors['opening_balance'])): ?><span class="field-error"><?= e($errors['opening_balance']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label>Saldo corrente</label>
        <input type="number" step="0.01" name="current_balance" required value="<?= e($amountValue($current)) ?>">
        <span class="muted">Quello di oggi. I movimenti già inseriti restano.</span>
        <?php if (!empty($errors['current_balance'])): ?><span class="field-error"><?= e($errors['current_balance']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label>Valuta</label>
        <input name="currency" value="<?= e($currency) ?>" maxlength="3">
      </div>
      <div class="field">
        <label>Colore</label>
        <input type="color" name="color" value="<?= e(preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $color) ? $color : '#1F5C45') ?>">
      </div>
      <?php if ($editing): ?>
      <div class="field"><label><input type="checkbox" name="is_archived" value="1" <?= $archived ? 'checked' : '' ?>> Archiviato</label></div>
      <?php endif; ?>
    </div>
    <p class="muted">Saldo iniziale e saldo corrente si salvano così come li scrivi. Se non tornano con i movimenti, il conto si allinea al saldo corrente senza aggiungere un movimento nuovo.</p>
    <button class="btn btn-primary" type="submit"><?= icon($editing ? 'check' : 'plus', 'btn-icon') ?> <?= $editing ? 'Salva' : 'Aggiungi conto' ?></button>
  </form>
</section>
