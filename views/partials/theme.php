<?php
use App\Core\Settings;
$fh = Settings::get('font_heading', 'Literata');
$fb = Settings::get('font_body', 'Outfit');
$fontQuery = 'family=' . str_replace('%20', '+', rawurlencode($fh)) . ':wght@500;600;700&family=' . str_replace('%20', '+', rawurlencode($fb)) . ':wght@400;500;600;700&display=swap';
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
    --font-serif: "<?= e($fh) ?>", Georgia, serif;
    --font-sans: "<?= e($fb) ?>", "Segoe UI", sans-serif;
  }
</style>
