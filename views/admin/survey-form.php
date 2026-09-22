<?php
use App\Models\Survey;
$isNew = (int) ($survey['id'] ?? 0) === 0;
$action = $isNew ? '/admin/sondaggi' : '/admin/sondaggi/' . (int) $survey['id'];
$placement = $old['placement'] ?? ($survey['placement'] ?? 'register');
$active = array_key_exists('is_active', $old) ? $old['is_active'] : ($survey['is_active'] ?? 1);
$required = array_key_exists('is_required', $old) ? $old['is_required'] : ($survey['is_required'] ?? 0);
$slots = 5;
?>
<section class="stack">
  <section class="card">
    <p><a href="/admin/sondaggi">← Tutti i sondaggi</a></p>
    <h2><?= $isNew ? 'Nuovo sondaggio' : 'Modifica sondaggio' ?></h2>
    <form class="form" method="post" action="<?= e($action) ?>">
      <?= csrf_field() ?>
      <div class="grid-2">
        <div class="field">
          <label>Titolo</label>
          <input name="title" required value="<?= e($old['title'] ?? ($survey['title'] ?? '')) ?>">
          <?php if (!empty($errors['title'])): ?><span class="field-error"><?= e($errors['title']) ?></span><?php endif; ?>
        </div>
        <div class="field">
          <label>Quando</label>
          <select name="placement">
            <?php foreach (Survey::placements() as $key => $label): ?>
              <option value="<?= e($key) ?>" <?= $placement === $key ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="field">
        <label>Introduzione</label>
        <textarea name="intro"><?= e($old['intro'] ?? ($survey['intro'] ?? '')) ?></textarea>
      </div>
      <?php for ($i = 0; $i < $slots; $i++):
        $question = $questions[$i] ?? ['id' => 0, 'prompt' => '', 'kind' => 'single', 'options' => ''];
      ?>
        <fieldset class="survey-q">
          <legend>Domanda <?= $i + 1 ?></legend>
          <input type="hidden" name="q_id[]" value="<?= (int) $question['id'] ?>">
          <div class="field"><label>Testo</label><input name="q_prompt[]" value="<?= e($question['prompt']) ?>" maxlength="180"></div>
          <div class="grid-2">
            <div class="field">
              <label>Tipo</label>
              <select name="q_kind[]">
                <option value="single" <?= ($question['kind'] ?? '') !== 'text' ? 'selected' : '' ?>>Scelta singola</option>
                <option value="text" <?= ($question['kind'] ?? '') === 'text' ? 'selected' : '' ?>>Risposta breve</option>
              </select>
            </div>
            <div class="field">
              <label>Opzioni, una per riga</label>
              <textarea name="q_options[]"><?= e($question['options'] ?? '') ?></textarea>
            </div>
          </div>
        </fieldset>
      <?php endfor; ?>
      <label class="check"><input type="checkbox" name="is_active" <?= $active ? 'checked' : '' ?>> Attivo</label>
      <label class="check"><input type="checkbox" name="is_required" <?= $required ? 'checked' : '' ?>> Obbligatorio in registrazione</label>
      <button class="btn btn-primary" type="submit"><?= $isNew ? 'Crea sondaggio' : 'Salva sondaggio' ?></button>
    </form>
  </section>
  <?php if (!$isNew && $breakdowns !== []): ?>
    <section class="card">
      <h2>Risposte</h2>
      <?php foreach ($questions as $question):
        $rows = $breakdowns[(int) $question['id']] ?? [];
      ?>
        <h3><?= e($question['prompt']) ?></h3>
        <?php if ($rows === []): ?><p class="muted">Nessuna risposta.</p><?php endif; ?>
        <?php if ($rows !== []): ?>
          <table class="table">
            <?php foreach ($rows as $row): ?>
              <tr><td><?= e($row['answer']) ?></td><td><?= (int) $row['total'] ?></td></tr>
            <?php endforeach; ?>
          </table>
        <?php endif; ?>
      <?php endforeach; ?>
    </section>
  <?php endif; ?>
</section>
