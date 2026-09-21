<?php
$current = $view ?? '';
$links = [
    'admin.dashboard' => ['/admin', 'Pannello'],
    'admin.settings' => ['/admin/impostazioni', 'Parametri'],
    'admin.appearance' => ['/admin/aspetto', 'Colori'],
    'admin.smtp' => ['/admin/smtp', 'SMTP'],
    'admin.pages' => ['/admin/pagine', 'Pagine'],
    'admin.page-edit' => ['/admin/pagine', 'Pagine'],
    'admin.templates' => ['/admin/template', 'Template'],
    'admin.template-edit' => ['/admin/template', 'Template'],
    'admin.seo' => ['/admin/seo', 'SEO'],
    'admin.visits' => ['/admin/visite', 'Visite'],
    'admin.users' => ['/admin/utenti', 'Utenti'],
    'admin.profile' => ['/admin/account', 'Account'],
];
?>
<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Admin — <?= e($title ?? 'FamilyPlan') ?></title>
    <link rel="stylesheet" href="/assets/css/app.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600&family=Sora:wght@400;600&display=swap" rel="stylesheet">
</head>
<body>
<div class="admin-shell">
  <aside class="sidebar">
    <a class="brand" href="/admin"><span class="brand-mark">A</span><span>Admin</span></a>
    <nav class="side-nav">
      <?php
      $seen = [];
      foreach ($links as $key => [$href, $label]):
        if (isset($seen[$href])) continue;
        $seen[$href] = true;
        $active = ($current === $key) || (isset($links[$current]) && $links[$current][0] === $href);
      ?>
        <a class="<?= $active ? 'is-active' : '' ?>" href="<?= e($href) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>
    <form method="post" action="/admin/logout"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Esci</button></form>
  </aside>
  <div class="main">
    <div class="topbar"><h1><?= e($title ?? '') ?></h1></div>
    <?php require __DIR__ . '/../partials/flashes.php'; ?>
    <?= $content ?>
  </div>
</div>
<script src="/assets/js/app.js"></script>
</body>
</html>
