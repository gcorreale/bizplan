<?php
use App\Core\Settings;
?>
<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex,nofollow">
    <title><?= e($title ?? 'Accesso') ?> — <?= e(Settings::get('site_name', 'FamilyPlan')) ?></title>
    <?php head_icons(); ?>
    <link rel="stylesheet" href="/assets/css/app.css?v=15">
    <?php require __DIR__ . '/../partials/theme.php'; ?>
</head>
<body>
<?= $content ?>
<script src="/assets/js/app.js?v=5"></script>
<?php require __DIR__ . '/../partials/cookie-bar.php'; ?>
</body>
</html>
