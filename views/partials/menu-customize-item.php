<?php
$itemKey = (string) ($item['key'] ?? '');
$locked = !empty($item['locked']);
$hidden = !empty($item['hidden']);
?>
<li class="menu-customize-item<?= $hidden ? ' is-hidden-item' : '' ?>" data-menu-key="<?= e($itemKey) ?>" draggable="true">
  <input type="hidden" name="order[]" value="<?= e($itemKey) ?>">
  <span class="menu-customize-handle" aria-hidden="true"><?= icon('list') ?></span>
  <span class="menu-customize-label"><?= e((string) ($item['label'] ?? $itemKey)) ?></span>
  <span class="menu-customize-move">
    <button class="icon-btn menu-customize-step" type="button" data-menu-move="up" aria-label="Sposta <?= e((string) ($item['label'] ?? $itemKey)) ?> su"><?= icon('chevron-up') ?></button>
    <button class="icon-btn menu-customize-step" type="button" data-menu-move="down" aria-label="Sposta <?= e((string) ($item['label'] ?? $itemKey)) ?> giù"><?= icon('chevron-down') ?></button>
  </span>
  <?php if ($locked): ?>
    <span class="menu-customize-locked">Sempre visibile</span>
    <input type="hidden" name="visible[<?= e($itemKey) ?>]" value="1">
  <?php else: ?>
    <label class="switch switch-sm">
      <input type="checkbox" name="visible[<?= e($itemKey) ?>]" value="1"<?= $hidden ? '' : ' checked' ?> data-menu-visible>
      <span class="switch-ui" aria-hidden="true"></span>
      <span class="switch-label">Mostra</span>
    </label>
  <?php endif; ?>
</li>
