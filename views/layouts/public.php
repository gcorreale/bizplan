<?php
use App\Core\Settings;
use App\Models\Page;
$pages = Page::published();
$primary = Settings::get('color_primary', '#1F5C45');
$titleFull = ($title ?? Settings::get('site_name')) . ' — ' . Settings::get('seo_title_suffix', 'BizPlan');
$desc = $metaDescription ?? Settings::get('seo_default_description');
$keys = $metaKeywords ?? Settings::get('seo_default_keywords');
$robots = Settings::get('seo_robots', 'index,follow');
?>
<!doctype html>
<html lang="it"<?= theme_choice() !== '' ? ' data-theme="' . e(theme_choice()) . '"' : '' ?>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="<?= e($primary) ?>">
    <meta name="apple-mobile-web-app-capable" content="yes">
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
    <?php head_icons(); ?>
    <link rel="stylesheet" href="/assets/css/app.css?v=163">
    <?php require __DIR__ . '/../partials/theme.php'; ?>
</head>
<body>
<header>
  <div class="wrap site-header">
    <?= brand_html('/') ?>
    <div class="header-end">
      <?php require __DIR__ . '/../partials/theme-toggle.php'; ?>
      <button class="icon-btn nav-toggle" type="button" data-menu-open aria-label="Apri menu"><?= icon('menu') ?></button>
    <div class="sidebar-backdrop" data-menu-close hidden></div>
    <nav class="nav" id="public-nav">
      <button class="icon-btn nav-close" type="button" data-menu-close aria-label="Chiudi menu"><?= icon('close') ?></button>
      <?php foreach ($pages as $navPage): if (!empty($navPage['is_home'])) continue; ?>
        <a href="/<?= e($navPage['slug']) ?>"><?= e($navPage['title']) ?></a>
      <?php endforeach; ?>
      <?php if ($authUser): ?>
        <a class="btn btn-primary btn-sm" href="/app"><?= icon('users', 'nav-icon nav-icon-sm') ?> La mia azienda</a>
      <?php else: ?>
        <a href="/login"><?= icon('login', 'nav-icon nav-icon-sm') ?> Accedi</a>
        <a class="btn btn-primary btn-sm" href="/register">Registrati</a>
      <?php endif; ?>
    </nav>
    </div>
  </div>
</header>
<?php banner_slot('public_top'); ?>
<main>
  <?php require __DIR__ . '/../partials/flashes.php'; ?>
  <?= $content ?>
</main>
<?php banner_slot('public_bottom'); ?>
<footer>
  <div class="wrap site-footer">
    <?php require __DIR__ . '/../partials/install-app.php'; ?>
    <p class="site-footer-meta">
      <span>© <?= date('Y') ?> <?= e(Settings::get('site_name', 'BizPlan')) ?></span>
      <span aria-hidden="true">·</span>
      <a href="/privacy">Privacy</a>
      <span aria-hidden="true">·</span>
      <a href="/cookie">Cookie</a>
    </p>
  </div>
</footer>
<?php require __DIR__ . '/../partials/cookie-bar.php'; ?>
<script src="/assets/js/app.js?v=100"></script>
</body>
</html>
