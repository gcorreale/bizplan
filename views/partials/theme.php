<?php
use App\Core\Settings;
$fh = Settings::get('font_heading', 'Plus Jakarta Sans');
$fb = Settings::get('font_body', 'Plus Jakarta Sans');
$family = static function (string $name, string $weights): string {
    return 'family=' . str_replace('%20', '+', rawurlencode($name)) . ':wght@' . $weights;
};
$fontQuery = $fh === $fb
    ? $family($fh, '400;500;600;700') . '&display=swap'
    : $family($fh, '500;600;700') . '&' . $family($fb, '400;500;600;700') . '&display=swap';
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?<?= e($fontQuery) ?>" rel="stylesheet">
<style>
  :root {
    --pine: <?= e(Settings::get('color_primary', '#1F5C45')) ?>;
    --clay: <?= e(Settings::get('color_accent', '#D4784A')) ?>;
    --paper: <?= e(Settings::get('color_bg', '#FBF8F3')) ?>;
    --ink: <?= e(Settings::get('color_ink', '#14221C')) ?>;
    --muted: <?= e(Settings::get('color_muted', '#5C6B63')) ?>;
    --sand: color-mix(in srgb, var(--paper) 78%, var(--pine));
    --line: color-mix(in srgb, var(--ink) 12%, transparent);
    --font-serif: "<?= e($fh) ?>", "Segoe UI", sans-serif;
    --font-sans: "<?= e($fb) ?>", "Segoe UI", sans-serif;
  }
</style>
