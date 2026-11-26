<?php
$deadline = $deadline ?? null;
$editing = $deadline !== null;
$old = is_array($old ?? null) ? $old : [];
$current = static function (string $key, mixed $fallback = '') use ($old, $deadline) {
    if (array_key_exists($key, $old)) {
        return $old[$key];
    }
    if ($deadline !== null && array_key_exists($key, $deadline) && $deadline[$key] !== null) {
        return $deadline[$key];
    }
    return $fallback;
};
?>
<section class="card">
  <p><a href="/app/scadenze">← Tutte le scadenze</a></p>
  <h2><?= $editing ? 'Modifica scadenza' : 'Nuova scadenza' ?></h2>
  <p class="muted">La scadenza compare nell’elenco e nel calendario. Puoi disattivarla senza eliminarla e silenziare il campanellino di allarme.</p>
  <form class="form" method="post" action="<?= $editing ? '/app/scadenze/' . (int) $deadline['id'] : '/app/scadenze' ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="is_active_present" value="1">
    <div class="grid-2">
      <div class="field">
        <label>Titolo</label>
        <input name="title" required maxlength="120" value="<?= e($current('title')) ?>">
        <?php if (!empty($errors['title'])): ?><span class="field-error"><?= e($errors['title']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label>Data scadenza</label>
        <input type="date" name="due_on" required value="<?= e($current('due_on', date('Y-m-d'))) ?>">
        <?php if (!empty($errors['due_on'])): ?><span class="field-error"><?= e($errors['due_on']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label>Importo (facoltativo)</label>
        <input type="number" step="0.01" min="0" name="amount" value="<?= e($current('amount')) ?>">
        <?php if (!empty($errors['amount'])): ?><span class="field-error"><?= e($errors['amount']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label>Colore</label>
        <input type="color" name="color" value="<?= e($current('color', '#C45C26')) ?>">
      </div>
      <div class="field field-span">
        <label>Note</label>
        <textarea name="description"><?= e($current('description')) ?></textarea>
      </div>
      <?php
        $remindValue = $current('remind_before_minutes', 0);
        $remindFieldId = 'deadline-remind';
        require __DIR__ . '/../partials/remind-before.php';
      ?>
    </div>
    <label class="check">
      <input type="checkbox" name="is_active" value="1" <?= (string) $current('is_active', '1') === '1' ? 'checked' : '' ?>>
      Attiva
    </label>
    <label class="check">
      <input type="checkbox" name="shared_with_family" value="1" <?= (string) $current('shared_with_family', '0') === '1' ? 'checked' : '' ?>>
      Condividi con la famiglia
    </label>
    <label class="check">
      <input type="checkbox" name="alert_muted" value="1" <?= (string) $current('alert_muted', '0') === '1' ? 'checked' : '' ?>>
      Allarme disattivato
    </label>
    <button class="btn btn-primary" type="submit"><?= icon('check', 'btn-icon') ?> <?= $editing ? 'Salva' : 'Crea' ?></button>
  </form>
</section>
