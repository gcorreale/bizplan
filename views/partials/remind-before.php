<?php
$remindValue = remind_before_normalize($remindValue ?? 0);
$remindFieldId = $remindFieldId ?? 'remind-before';
?>
<div class="field">
  <label for="<?= e($remindFieldId) ?>">Ricorda</label>
  <select id="<?= e($remindFieldId) ?>" name="remind_before_minutes">
    <?php foreach (remind_before_options() as $minutes => $label): ?>
      <option value="<?= (int) $minutes ?>" <?= $remindValue === (int) $minutes ? 'selected' : '' ?>><?= e($label) ?></option>
    <?php endforeach; ?>
  </select>
</div>
