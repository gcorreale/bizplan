<?php
use App\Models\Survey;
/** @var list<array<string, mixed>> $questions */
$required = (int) ($survey['is_required'] ?? 0) === 1;
$posted = $old['survey'] ?? [];
if (!is_array($posted)) {
    $posted = [];
}
?>
<?php if (!empty($survey['intro'])): ?><p class="muted"><?= e($survey['intro']) ?></p><?php endif; ?>
<?php foreach ($questions as $question):
    $id = (int) $question['id'];
    $value = is_string($posted[$id] ?? null) ? $posted[$id] : '';
    $options = $question['kind'] === 'single' ? Survey::options((string) $question['options']) : [];
?>
  <fieldset class="survey-q">
    <legend><?= e($question['prompt']) ?></legend>
    <?php if ($question['kind'] === 'single'): ?>
      <?php foreach ($options as $option): ?>
        <label class="check"><input type="radio" name="survey[<?= $id ?>]" value="<?= e($option) ?>" <?= $value === $option ? 'checked' : '' ?> <?= $required ? 'required' : '' ?>> <?= e($option) ?></label>
      <?php endforeach; ?>
    <?php else: ?>
      <input name="survey[<?= $id ?>]" value="<?= e($value) ?>" maxlength="500" <?= $required ? 'required' : '' ?>>
    <?php endif; ?>
    <?php if (!empty($errors['survey_' . $id])): ?><span class="field-error"><?= e($errors['survey_' . $id]) ?></span><?php endif; ?>
  </fieldset>
<?php endforeach; ?>
