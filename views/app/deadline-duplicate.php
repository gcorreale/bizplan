<?php
$deadline = $deadline ?? null;
$backTo = (string) ($backTo ?? '/app/scadenze');
$old = is_array($old ?? null) ? $old : [];
$defaultDue = (string) ($old['due_on'] ?? ($deadline['due_on'] ?? date('Y-m-d')));
?>
<section class="card">
  <p><a href="<?= e($backTo) ?>">← Indietro</a></p>
  <h2>Duplica scadenza</h2>
  <p class="muted">Copia «<?= e((string) ($deadline['title'] ?? '')) ?>» su una nuova data. Gli altri dati restano uguali.</p>
  <form class="form" method="post" action="/app/scadenze/<?= (int) ($deadline['id'] ?? 0) ?>/duplica">
    <?= csrf_field() ?>
    <?php if ($backTo !== '/app/scadenze'): ?>
      <input type="hidden" name="to" value="<?= e($backTo === '/app/avvenimenti' ? 'calendario' : $backTo) ?>">
    <?php endif; ?>
    <div class="field">
      <label>Nuova data scadenza</label>
      <input type="date" name="due_on" required value="<?= e($defaultDue) ?>">
      <?php if (!empty($errors['due_on'])): ?><span class="field-error"><?= e($errors['due_on']) ?></span><?php endif; ?>
    </div>
    <button class="btn btn-primary" type="submit"><?= icon('copy', 'btn-icon') ?> Duplica</button>
  </form>
</section>
