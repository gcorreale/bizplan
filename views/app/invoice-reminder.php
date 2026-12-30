<?php
$doc = is_array($doc ?? null) ? $doc : [];
$basePath = (string) ($basePath ?? '/app/fatture');
?>
<section class="card">
  <p><a href="<?= e($basePath . '/' . (int) ($doc['id'] ?? 0)) ?>">← Fattura</a></p>
  <h2>Anteprima sollecito</h2>
  <p class="muted">Controlla destinatario e testo, poi invia. L’invio è manuale.</p>
  <form class="form" method="post" action="<?= e($basePath . '/' . (int) ($doc['id'] ?? 0) . '/sollecito') ?>">
    <?= csrf_field() ?>
    <div class="field">
      <label for="rem-email">Destinatario</label>
      <input id="rem-email" type="email" name="email" required value="<?= e((string) ($to ?? '')) ?>">
    </div>
    <div class="field">
      <label for="rem-subject">Oggetto</label>
      <input id="rem-subject" name="subject" maxlength="200" value="<?= e((string) ($subject ?? '')) ?>">
    </div>
    <div class="field">
      <label for="rem-body">Testo</label>
      <textarea id="rem-body" name="body" rows="8"><?= e((string) ($body ?? '')) ?></textarea>
    </div>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit">Invia sollecito</button>
    </div>
  </form>
</section>
