<?php
use App\Core\Settings;
$fh = Settings::get('font_heading', 'Fraunces');
$fb = Settings::get('font_body', 'Sora');
?>
<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= e($title ?? 'Accesso') ?> — <?= e(Settings::get('site_name', 'FamilyPlan')) ?></title>
    <link rel="icon" href="<?= e(Settings::get('favicon_path') ?: '/assets/img/logo.svg') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600&family=Sora:wght@400;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/app.css">
    <style>
      :root {
        --pine: <?= e(Settings::get('color_primary', '#1F5C45')) ?>;
        --clay: <?= e(Settings::get('color_accent', '#D4784A')) ?>;
        --font-serif: "<?= e($fh) ?>", Georgia, serif;
        --font-sans: "<?= e($fb) ?>", sans-serif;
      }
    </style>
</head>
<body>
<?= $content ?>
<script src="/assets/js/app.js"></script>
</body>
</html>
