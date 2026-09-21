<?php
use App\Core\Settings;
use App\Models\Page;
$pages = Page::published();
$logo = Settings::get('logo_path');
$favicon = Settings::get('favicon_path');
$primary = Settings::get('color_primary', '#1F5C45');
$accent = Settings::get('color_accent', '#D4784A');
$bg = Settings::get('color_bg', '#FBF8F3');
$ink = Settings::get('color_ink', '#14221C');
$muted = Settings::get('color_muted', '#5C6B63');
$fh = Settings::get('font_heading', 'Fraunces');
$fb = Settings::get('font_body', 'Sora');
$titleFull = ($title ?? Settings::get('site_name')) . ' — ' . Settings::get('seo_title_suffix', 'FamilyPlan');
$desc = $metaDescription ?? Settings::get('seo_default_description');
$keys = $metaKeywords ?? Settings::get('seo_default_keywords');
$robots = Settings::get('seo_robots', 'index,follow');
?>
<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($titleFull) ?></title>
    <meta name="description" content="<?= e($desc) ?>">
    <meta name="keywords" content="<?= e($keys) ?>">
    <meta name="robots" content="<?= e($robots) ?>">
    <meta property="og:title" content="<?= e($titleFull) ?>">
    <meta property="og:description" content="<?= e($desc) ?>">
    <meta property="og:type" content="website">
    <meta property="og:url" content="<?= e(url($_SERVER['REQUEST_URI'] ?? '/')) ?>">
    <?php if (Settings::get('seo_og_image')): ?>
        <meta property="og:image" content="<?= e(Settings::get('seo_og_image')) ?>">
    <?php endif; ?>
    <link rel="icon" href="<?= e($favicon ?: '/assets/img/logo.svg') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=<?= e(str_replace(' ', '+', $fh)) ?>:wght@500;600;700&family=<?= e(str_replace(' ', '+', $fb)) ?>:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/app.css">
    <style>
      :root {
        --pine: <?= e($primary) ?>;
        --clay: <?= e($accent) ?>;
        --paper: <?= e($bg) ?>;
        --ink: <?= e($ink) ?>;
        --muted: <?= e($muted) ?>;
        --font-serif: "<?= e($fh) ?>", Georgia, serif;
        --font-sans: "<?= e($fb) ?>", "Segoe UI", sans-serif;
      }
    </style>
</head>
<body>
<header>
  <div class="wrap site-header">
    <a class="brand" href="/">
      <?php if ($logo): ?>
        <img class="logo-preview" src="<?= e($logo) ?>" alt="">
      <?php else: ?>
        <span class="brand-mark">F</span>
      <?php endif; ?>
      <span><?= e(Settings::get('site_name', 'FamilyPlan')) ?></span>
    </a>
    <nav class="nav">
      <?php foreach ($pages as $navPage): if (!empty($navPage['is_home'])) continue; ?>
        <a href="/<?= e($navPage['slug']) ?>"><?= e($navPage['title']) ?></a>
      <?php endforeach; ?>
      <?php if ($authUser): ?>
        <a class="btn btn-primary btn-sm" href="/app">La mia famiglia</a>
      <?php else: ?>
        <a href="/login">Accedi</a>
        <a class="btn btn-primary btn-sm" href="/register">Registrati</a>
      <?php endif; ?>
    </nav>
  </div>
</header>
<main>
  <?php require __DIR__ . '/../partials/flashes.php'; ?>
  <?= $content ?>
</main>
<footer>
  <div class="wrap site-footer">
    <span>© <?= date('Y') ?> <?= e(Settings::get('site_name', 'FamilyPlan')) ?></span>
    <span><?= e(Settings::get('site_tagline')) ?></span>
  </div>
</footer>
<script src="/assets/js/app.js"></script>
</body>
</html>
