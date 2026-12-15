<?php
$remindAllowRange = !empty($remindAllowRange);
$remindValue = remind_before_normalize($remindValue ?? 0);
if (!$remindAllowRange && $remindValue === remind_before_range_minutes()) {
    $remindValue = 0;
}
$remindFieldId = $remindFieldId ?? 'remind-before';
$remindOptions = remind_before_options();
if (!$remindAllowRange) {
    unset($remindOptions[remind_before_range_minutes()]);
}
$remindRange = $remindAllowRange && $remindValue === remind_before_range_minutes();
$remindAllDay = array_key_exists('remindAllDay', get_defined_vars())
    ? (bool) $remindAllDay
    : true;
$remindFrom = (string) ($remindFrom ?? '');
$remindTo = (string) ($remindTo ?? '');
$remindFromDate = '';
$remindFromTime = '';
$remindToDate = '';
$remindToTime = '';
if (preg_match('/^(\d{4}-\d{2}-\d{2})(?:[ T](\d{2}):(\d{2}))?/', $remindFrom, $m) === 1) {
    $remindFromDate = $m[1];
    $remindFromTime = isset($m[2], $m[3]) ? ($m[2] . ':' . $m[3]) : '';
}
if (preg_match('/^(\d{4}-\d{2}-\d{2})(?:[ T](\d{2}):(\d{2}))?/', $remindTo, $m) === 1) {
    $remindToDate = $m[1];
    $remindToTime = isset($m[2], $m[3]) ? ($m[2] . ':' . $m[3]) : '';
}
$showRemindAllDay = !empty($showRemindAllDay);
?>
<div class="field field-span remind-field" data-remind-field>
  <label id="<?= e($remindFieldId) ?>-label">Ricorda</label>
  <p class="remind-hint muted">Quando vuoi il campanellino prima della data.</p>
  <div class="remind-pills" role="radiogroup" aria-labelledby="<?= e($remindFieldId) ?>-label">
    <?php foreach ($remindOptions as $minutes => $label):
      $optionId = $remindFieldId . '-' . ((int) $minutes === remind_before_range_minutes() ? 'range' : (int) $minutes);
      $isRange = (int) $minutes === remind_before_range_minutes();
      $short = match ((int) $minutes) {
          0 => '0 min',
          5 => '5 min',
          60 => '1 h',
          120 => '2 h',
          360 => '6 h',
          720 => '12 h',
          1440 => '24 h',
          remind_before_range_minutes() => 'Dal..al',
          default => $label,
      };
    ?>
      <label class="remind-pill<?= $remindValue === (int) $minutes ? ' is-on' : '' ?>" for="<?= e($optionId) ?>" title="<?= e($label) ?>">
        <input
          type="radio"
          id="<?= e($optionId) ?>"
          name="remind_before_minutes"
          value="<?= (int) $minutes ?>"
          data-remind-choice<?= $isRange ? ' data-remind-range-choice' : '' ?>
          <?= $remindValue === (int) $minutes ? 'checked' : '' ?>
        >
        <span class="remind-pill-main"><?= e($short) ?></span>
        <span class="remind-pill-sub"><?= $isRange ? 'intervallo' : 'prima' ?></span>
      </label>
    <?php endforeach; ?>
  </div>
  <?php if ($remindAllowRange): ?>
    <div class="remind-range<?= $remindRange ? '' : ' is-hidden' ?>" data-remind-range>
      <div class="grid-2 deadline-form-grid">
        <div class="field" style="margin:0">
          <label for="<?= e($remindFieldId) ?>-from-date">Dal</label>
          <input id="<?= e($remindFieldId) ?>-from-date" type="date" name="remind_from_date" value="<?= e($remindFromDate) ?>" data-remind-from-date>
          <?php if (!empty($errors['remind_from'])): ?><span class="field-error"><?= e($errors['remind_from']) ?></span><?php endif; ?>
        </div>
        <div class="field remind-time-field<?= $remindAllDay ? ' is-hidden' : '' ?>" style="margin:0" data-remind-from-time-wrap>
          <label for="<?= e($remindFieldId) ?>-from-time">Ora inizio</label>
          <input id="<?= e($remindFieldId) ?>-from-time" type="time" name="remind_from_time" value="<?= e($remindFromTime) ?>" data-remind-from-time>
        </div>
        <div class="field" style="margin:0">
          <label for="<?= e($remindFieldId) ?>-to-date">Al</label>
          <input id="<?= e($remindFieldId) ?>-to-date" type="date" name="remind_to_date" value="<?= e($remindToDate) ?>" data-remind-to-date>
          <?php if (!empty($errors['remind_to'])): ?><span class="field-error"><?= e($errors['remind_to']) ?></span><?php endif; ?>
        </div>
        <div class="field remind-time-field<?= $remindAllDay ? ' is-hidden' : '' ?>" style="margin:0" data-remind-to-time-wrap>
          <label for="<?= e($remindFieldId) ?>-to-time">Ora fine</label>
          <input id="<?= e($remindFieldId) ?>-to-time" type="time" name="remind_to_time" value="<?= e($remindToTime) ?>" data-remind-to-time>
        </div>
      </div>
    </div>
  <?php endif; ?>
  <?php if ($showRemindAllDay): ?>
    <input type="hidden" name="remind_all_day_present" value="1">
    <label class="check remind-all-day" style="margin-top:10px">
      <input type="checkbox" name="remind_all_day" value="1" data-remind-all-day <?= $remindAllDay ? 'checked' : '' ?>>
      Ricorda tutto il giorno
    </label>
    <p class="muted remind-hint" style="margin-top:4px">Se attivo, il promemoria vale per l’intera giornata (o per ogni giorno dell’intervallo).</p>
  <?php endif; ?>
</div>
