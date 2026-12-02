<?php
use App\Core\Settings;
$fh = Settings::get('font_heading', 'Plus Jakarta Sans');
$fb = Settings::get('font_body', 'Plus Jakarta Sans');
$family = static function (string $name, string $weights): string {
    return 'family=' . str_replace('%20', '+', rawurlencode($name)) . ':wght@' . $weights;
};
$logoHeight = (int) Settings::get('logo_height', '32');
if ($logoHeight < 24 || $logoHeight > 150) {
    $logoHeight = 32;
}
$authFrom = trim(Settings::get('auth_visual_from', ''));
if ($authFrom === '' || !preg_match('/^#[0-9A-Fa-f]{6}$/', $authFrom)) {
    $authFrom = Settings::get('color_primary', '#1F5C45');
}
$authTo = trim(Settings::get('auth_visual_to', '#0e2b20'));
if ($authTo === '' || !preg_match('/^#[0-9A-Fa-f]{6}$/', $authTo)) {
    $authTo = '#0e2b20';
}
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
    --btn-ink: <?= e(Settings::get('color_button_text', '#FFFFFF')) ?>;
    --clay: <?= e(Settings::get('color_accent', '#D4784A')) ?>;
    --paper: <?= e(Settings::get('color_bg', '#FBF8F3')) ?>;
    --ink: <?= e(Settings::get('color_ink', '#14221C')) ?>;
    --muted: <?= e(Settings::get('color_muted', '#5C6B63')) ?>;
    --sand: color-mix(in srgb, var(--paper) 78%, var(--pine));
    --line: color-mix(in srgb, var(--ink) 12%, transparent);
    --logo-height: <?= $logoHeight ?>px;
    --auth-from: <?= e($authFrom) ?>;
    --auth-to: <?= e($authTo) ?>;
    --font-serif: "<?= e($fh) ?>", "Segoe UI", sans-serif;
    --font-sans: "<?= e($fb) ?>", "Segoe UI", sans-serif;
  }
  html[data-theme="dark"] {
    --paper: #101614;
    --ink: #e8f0eb;
    --muted: #a9b9b0;
    --card: #1a2620;
    --sand: color-mix(in srgb, #101614 68%, var(--pine));
    --line: color-mix(in srgb, #ffffff 14%, transparent);
    --shadow: 0 1px 2px rgba(0, 0, 0, 0.35), 0 16px 40px rgba(0, 0, 0, 0.4);
    color-scheme: dark;
  }
  @media (prefers-color-scheme: dark) {
    html:not([data-theme="light"]) {
      --paper: #101614;
      --ink: #e8f0eb;
      --muted: #a9b9b0;
      --card: #1a2620;
      --sand: color-mix(in srgb, #101614 68%, var(--pine));
      --line: color-mix(in srgb, #ffffff 14%, transparent);
      --shadow: 0 1px 2px rgba(0, 0, 0, 0.35), 0 16px 40px rgba(0, 0, 0, 0.4);
      color-scheme: dark;
    }
  }
</style>
