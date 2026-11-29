<?php if (!empty($flashes['success'])): ?>
  <div class="flash flash-success"><?= e($flashes['success']) ?></div>
<?php endif; ?>
<?php if (!empty($flashes['error'])): ?>
  <div class="flash flash-error"><?= e($flashes['error']) ?></div>
<?php endif; ?>
<?php if (!empty($flashes['warn'])): ?>
  <div class="flash flash-warn"><?= e((string) $flashes['warn']) ?></div>
<?php endif; ?>
