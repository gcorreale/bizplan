<?php
use App\Core\Settings;

$panel = (string) ($authPanel ?? 'login');
if (!in_array($panel, ['login', 'register', 'forgot'], true)) {
    $panel = 'login';
}
$defaults = Settings::defaults();
$eyebrow = trim(Settings::get('auth_' . $panel . '_eyebrow', (string) ($defaults['auth_' . $panel . '_eyebrow'] ?? 'BizPlan')));
$title = trim(Settings::get('auth_' . $panel . '_title', (string) ($defaults['auth_' . $panel . '_title'] ?? '')));
$text = trim(Settings::get('auth_' . $panel . '_text', (string) ($defaults['auth_' . $panel . '_text'] ?? '')));
$image = trim(Settings::get('auth_visual_image', ''));
$showBanner = !empty($authShowBanner);
$classes = 'auth-visual' . ($image !== '' ? ' has-image' : '');
$style = $image !== '' ? ' style="--auth-image: url(\'' . e($image) . '\')"' : '';
?>
<div class="<?= e($classes) ?>"<?= $style ?>>
  <div>
    <?php if ($eyebrow !== ''): ?><p class="eyebrow"><?= e($eyebrow) ?></p><?php endif; ?>
    <?php if ($title !== ''): ?><h1><?= e($title) ?></h1><?php endif; ?>
  </div>
  <?php if ($text !== ''): ?><p><?= e($text) ?></p><?php endif; ?>
  <?php if ($showBanner): ?><?php banner_slot('auth_side'); ?><?php endif; ?>
</div>
