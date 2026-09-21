<?php
use App\Core\Settings;
$current = $view ?? '';
$links = [
    'app.dashboard' => ['/app', 'Panoramica'],
    'app.events' => ['/app/avvenimenti', 'Avvenimenti'],
    'app.transactions' => ['/app/movimenti', 'Spese'],
    'app.budgets' => ['/app/budget', 'Budget'],
    'app.accounts' => ['/app/conti', 'Conti'],
    'app.categories' => ['/app/categorie', 'Categorie'],
    'app.members' => ['/app/famiglia', 'Famiglia'],
    'app.profile' => ['/app/profilo', 'Profilo'],
    'app.security' => ['/app/sicurezza', 'Sicurezza'],
];
?>
<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= e($title ?? 'Area personale') ?> — FamilyPlan</title>
    <link rel="stylesheet" href="/assets/css/app.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600&family=Sora:wght@400;600&display=swap" rel="stylesheet">
    <style>
      :root {
        --pine: <?= e(Settings::get('color_primary', '#1F5C45')) ?>;
        --clay: <?= e(Settings::get('color_accent', '#D4784A')) ?>;
      }
    </style>
</head>
<body>
<div class="app-shell">
  <aside class="sidebar">
    <a class="brand" href="/app"><span class="brand-mark">F</span><span><?= e(Settings::get('site_name', 'FamilyPlan')) ?></span></a>
    <nav class="side-nav">
      <?php foreach ($links as $key => [$href, $label]): ?>
        <a class="<?= $current === $key ? 'is-active' : '' ?>" href="<?= e($href) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>
    <form method="post" action="/logout"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Esci</button></form>
  </aside>
  <div class="main">
    <div class="topbar">
      <div>
        <p class="eyebrow"><?= e($authUser['name'] ?? '') ?></p>
        <h1><?= e($title ?? '') ?></h1>
      </div>
    </div>
    <?php require __DIR__ . '/../partials/flashes.php'; ?>
    <?= $content ?>
  </div>
</div>
<script src="/assets/js/app.js"></script>
</body>
</html>
