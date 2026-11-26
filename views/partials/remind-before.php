<?php
$remindValue = remind_before_normalize($remindValue ?? 0);
$remindFieldId = $remindFieldId ?? 'remind-before';
$remindOptions = remind_before_options();
?>
<div class="field field-span remind-field">
  <label id="<?= e($remindFieldId) ?>-label">Ricorda</label>
  <p class="remind-hint muted">Quando vuoi il campanellino prima della data.</p>
  <div class="remind-pills" role="radiogroup" aria-labelledby="<?= e($remindFieldId) ?>-label">
    <?php foreach ($remindOptions as $minutes => $label):
      $optionId = $remindFieldId . '-' . (int) $minutes;
      $short = match ((int) $minutes) {
          0 => '0 min',
          5 => '5 min',
          60 => '1 h',
          120 => '2 h',
          360 => '6 h',
          720 => '12 h',
          1440 => '24 h',
          default => $label,
      };
    ?>
      <label class="remind-pill<?= $remindValue === (int) $minutes ? ' is-on' : '' ?>" for="<?= e($optionId) ?>" title="<?= e($label) ?>">
        <input
          type="radio"
          id="<?= e($optionId) ?>"
          name="remind_before_minutes"
          value="<?= (int) $minutes ?>"
          <?= $remindValue === (int) $minutes ? 'checked' : '' ?>
        >
        <span class="remind-pill-main"><?= e($short) ?></span>
        <span class="remind-pill-sub">prima</span>
      </label>
    <?php endforeach; ?>
  </div>
</div>
