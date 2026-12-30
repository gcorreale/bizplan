<?php
$jobOptions = is_array($jobOptions ?? null) ? $jobOptions : [];
if ($jobOptions === [] && !empty($authUser['id'])) {
    $jobOptions = \App\Models\Job::options((int) $authUser['id']);
}
$jobSelected = (int) ($jobSelected ?? 0);
$jobFieldName = (string) ($jobFieldName ?? 'job_id');
$jobFieldId = (string) ($jobFieldId ?? 'job-id');
if ($jobOptions === []) {
    return;
}
?>
<div class="field">
  <label for="<?= e($jobFieldId) ?>">Commessa</label>
  <select id="<?= e($jobFieldId) ?>" name="<?= e($jobFieldName) ?>">
    <option value="0">Nessuna</option>
    <?php foreach ($jobOptions as $opt): ?>
      <option value="<?= (int) $opt['id'] ?>" <?= $jobSelected === (int) $opt['id'] ? 'selected' : '' ?>><?= e((string) $opt['label']) ?></option>
    <?php endforeach; ?>
  </select>
</div>
