<?php
use App\Core\Settings;
?>
<!doctype html>
<html lang="it"<?= theme_choice() !== '' ? ' data-theme="' . e(theme_choice()) . '"' : '' ?>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex,nofollow">
    <title><?= e($title ?? 'Accesso') ?> — <?= e(Settings::get('site_name', 'FamilyPlan')) ?></title>
    <?php head_icons(); ?>
    <link rel="stylesheet" href="/assets/css/app.css?v=44">
    <?php require __DIR__ . '/../partials/theme.php'; ?>
</head>
<body>
<?php require __DIR__ . '/../partials/theme-toggle.php'; ?>
<?= $content ?>
<?php require __DIR__ . '/../partials/install-app.php'; ?>
<script src="/assets/js/app.js?v=29"></script>
<?php require __DIR__ . '/../partials/cookie-bar.php'; ?>
</body>
</html>
