<?php
/** @var string $chartKey */
$chartKey = (string) ($chartKey ?? 'charts');
$chartToggleId = 'chart-toggle-' . preg_replace('/[^a-z0-9_-]+/i', '-', $chartKey);
?>
<button
  type="button"
  class="chart-toggle"
  id="<?= e($chartToggleId) ?>"
  data-chart-visibility
  data-chart-key="<?= e($chartKey) ?>"
  aria-expanded="true"
  aria-controls="chart-body-<?= e($chartKey) ?>"
  title="Mostra o nascondi andamento"
  aria-label="Mostra o nascondi andamento"
>
  <?= icon('chevron-down', 'nav-icon chart-toggle-icon') ?>
</button>
