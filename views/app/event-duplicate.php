<?php
$event = $event ?? null;
$old = is_array($old ?? null) ? $old : [];
$start = (string) ($event['start_at'] ?? date('Y-m-d'));
$defaultDue = (string) ($old['due_on'] ?? date('Y-m-d', strtotime($start) ?: time()));
?>
<section class="card">
  <p><a href="/app/avvenimenti">← Calendario</a></p>
  <h2>Duplica evento</h2>
  <p class="muted">Copia «<?= e((string) ($event['title'] ?? '')) ?>» su una nuova data. Orario, luogo e altri dettagli restano uguali.</p>
  <form class="form" method="post" action="/app/avvenimenti/<?= (int) ($event['id'] ?? 0) ?>/duplica">
    <?= csrf_field() ?>
    <div class="field">
      <label>Nuova data</label>
      <input type="date" name="due_on" required value="<?= e($defaultDue) ?>">
      <?php if (!empty($errors['due_on'])): ?><span class="field-error"><?= e($errors['due_on']) ?></span><?php endif; ?>
    </div>
    <button class="btn btn-primary" type="submit"><?= icon('copy', 'btn-icon') ?> Duplica</button>
  </form>
</section>
