<?php
$current = $view ?? '';
$links = [
    'admin.dashboard' => ['/admin', 'Dashboard', 'grid'],
    'admin.stats' => ['/admin/statistiche', 'Statistiche', 'budget'],
    'admin.settings' => ['/admin/impostazioni', 'Parametri', 'sliders'],
    'admin.sdi' => ['/admin/sdi', 'SDI', 'invoice'],
    'admin.appearance' => ['/admin/aspetto', 'Aspetto', 'palette'],
    'admin.newsletter' => ['/admin/newsletter', 'Newsletter', 'mail'],
    'admin.newsletter-show' => ['/admin/newsletter', 'Newsletter', 'mail'],
    'admin.pages' => ['/admin/pagine', 'Pagine', 'page'],
    'admin.page-form' => ['/admin/pagine', 'Pagine', 'page'],
    'admin.page-edit' => ['/admin/pagine', 'Pagine', 'page'],
    'admin.templates' => ['/admin/template', 'Template', 'layout'],
    'admin.template-form' => ['/admin/template', 'Template', 'layout'],
    'admin.template-edit' => ['/admin/template', 'Template', 'layout'],
    'admin.seo' => ['/admin/seo', 'SEO', 'search'],
    'admin.banners' => ['/admin/banner', 'Banner', 'banner'],
    'admin.banner-form' => ['/admin/banner', 'Banner', 'banner'],
    'admin.visits' => ['/admin/visite', 'Visite', 'visits'],
    'admin.surveys' => ['/admin/sondaggi', 'Sondaggi', 'clipboard'],
    'admin.survey-form' => ['/admin/sondaggi', 'Sondaggi', 'clipboard'],
    'admin.cookies' => ['/admin/cookie', 'Cookie', 'shield'],
    'admin.users' => ['/admin/utenti', 'Utenti', 'users'],
    'admin.user-form' => ['/admin/utenti', 'Utenti', 'users'],
    'admin.user-edit' => ['/admin/utenti', 'Utenti', 'users'],
    'admin.account-profiles' => ['/admin/profili', 'Profili commerciali', 'budget'],
    'admin.account-profile-form' => ['/admin/profili', 'Profili commerciali', 'budget'],
    'admin.profile' => ['/admin/account', 'Account', 'badge'],
];
$bottomKeys = ['admin.dashboard', 'admin.pages', 'admin.users', 'admin.visits'];
?>
<!doctype html>
<html lang="it"<?= theme_choice() !== '' ? ' data-theme="' . e(theme_choice()) . '"' : '' ?>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex,nofollow">
    <meta name="theme-color" content="<?= e(setting('color_primary', '#1F5C45')) ?>">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <title>Admin — <?= e($title ?? 'BizPlan') ?></title>
    <?php head_icons(); ?>
    <link rel="stylesheet" href="/assets/css/app.css?v=171">
    <?php require __DIR__ . '/../partials/theme.php'; ?>
</head>
<body class="has-app-nav">
<div class="admin-shell">
  <header class="mobile-bar">
    <button class="icon-btn" type="button" data-menu-open aria-label="Apri menu"><?= icon('menu') ?></button>
    <?= brand_html('/admin') ?>
    <a class="icon-btn" href="/admin/account" aria-label="Account"><?= icon('badge') ?></a>
  </header>

  <div class="sidebar-backdrop" data-menu-close hidden></div>
  <aside class="sidebar" id="app-menu">
    <div class="sidebar-head">
      <?= brand_html('/admin') ?>
      <button class="icon-btn sidebar-close" type="button" data-menu-close aria-label="Chiudi menu"><?= icon('close') ?></button>
    </div>
    <nav class="side-nav">
      <?php
      $groups = [
          1 => ['admin.dashboard', 'admin.visits', 'admin.seo', 'admin.users', 'admin.account-profiles', 'admin.stats', 'admin.surveys', 'admin.newsletter'],
          2 => ['admin.banners', 'admin.pages', 'admin.templates', 'admin.cookies'],
          3 => ['admin.appearance', 'admin.settings', 'admin.sdi', 'admin.profile'],
      ];
      foreach ($groups as $group => $keys):
      ?>
        <div class="nav-group nav-group-<?= (int) $group ?>">
          <?php foreach ($keys as $key):
            [$href, $label, $iconName] = $links[$key];
            $active = ($current === $key) || (isset($links[$current]) && $links[$current][0] === $href);
          ?>
            <a class="<?= $active ? 'is-active' : '' ?>" href="<?= e($href) ?>">
              <span class="nav-icon-wrap"><?= icon($iconName) ?></span>
              <span><?= e($label) ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </nav>
    <?php require __DIR__ . '/../partials/install-app.php'; ?>
    <form class="sidebar-logout" method="post" action="/admin/logout"><?= csrf_field() ?>
      <button class="btn btn-ghost btn-sm nav-logout" type="submit"><?= icon('logout') ?><span>Esci</span></button>
    </form>
  </aside>

  <div class="main">
    <div class="topbar">
      <h1><?= e($title ?? '') ?></h1>
      <?php require __DIR__ . '/../partials/theme-toggle.php'; ?>
    </div>
    <?php require __DIR__ . '/../partials/flashes.php'; ?>
    <?= $content ?>
  </div>

  <nav class="bottom-nav" aria-label="Navigazione admin">
    <?php
    $seenBottom = [];
    foreach ($bottomKeys as $key):
      [$href, $label, $iconName] = $links[$key];
      if (isset($seenBottom[$href])) continue;
      $seenBottom[$href] = true;
      $active = ($current === $key) || (isset($links[$current]) && $links[$current][0] === $href);
    ?>
      <a class="<?= $active ? 'is-active' : '' ?>" href="<?= e($href) ?>">
        <?= icon($iconName) ?>
        <span><?= e($label) ?></span>
      </a>
    <?php endforeach; ?>
    <button class="bottom-more" type="button" data-menu-open aria-label="Altre voci">
      <?= icon('more') ?>
      <span>Altro</span>
    </button>
  </nav>
</div>
<script src="/assets/js/app.js?v=102"></script>
<?php require __DIR__ . '/../partials/cookie-bar.php'; ?>
</body>
</html>
