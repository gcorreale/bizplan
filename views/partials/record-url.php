<?php
$urlFieldId = (string) ($urlFieldId ?? 'record-url');
$urlValue = trim((string) ($urlValue ?? ''));
$urlReadOnly = !empty($urlReadOnly);
$urlError = (string) ($urlError ?? '');
$urlHref = record_url_href($urlValue);
?>
<div class="field field-span">
  <label for="<?= e($urlFieldId) ?>">URL <span class="muted">(opzionale)</span></label>
  <input id="<?= e($urlFieldId) ?>" type="url" name="url" maxlength="500" value="<?= e($urlValue) ?>" placeholder="https://…"<?= $urlReadOnly ? ' readonly' : '' ?>>
  <?php if ($urlError !== ''): ?><span class="field-error"><?= e($urlError) ?></span><?php endif; ?>
  <?php if ($urlHref !== ''): ?>
    <p class="muted field-hint"><a href="<?= e($urlHref) ?>" target="_blank" rel="noopener noreferrer"><?= e($urlHref) ?></a></p>
  <?php endif; ?>
</div>
