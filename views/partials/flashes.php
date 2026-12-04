<?php if (!empty($flashes['success'])): ?>
  <div class="flash flash-success">
    <?= e((string) $flashes['success']) ?>
    <?php
      $successLink = is_array($flashes['success_link'] ?? null) ? $flashes['success_link'] : null;
      $successHref = is_array($successLink) ? trim((string) ($successLink['href'] ?? '')) : '';
      $successLabel = is_array($successLink) ? trim((string) ($successLink['label'] ?? 'Vai alla radice')) : '';
      if ($successHref !== '' && $successLabel !== ''):
    ?>
      <span class="flash-sep" aria-hidden="true">·</span>
      <a href="<?= e($successHref) ?>"><?= e($successLabel) ?></a>
    <?php endif; ?>
  </div>
<?php endif; ?>
<?php if (!empty($flashes['error'])): ?>
  <div class="flash flash-error"><?= e($flashes['error']) ?></div>
<?php endif; ?>
<?php if (!empty($flashes['warn'])): ?>
  <div class="flash flash-warn"><?= e((string) $flashes['warn']) ?></div>
<?php endif; ?>
