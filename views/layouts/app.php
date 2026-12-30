<?php
use App\Core\Settings;
use App\Services\AppMenu;
$current = $view ?? '';
$menuState = AppMenu::editorState($authUser ?? null);
$menuItems = AppMenu::visibleItems($authUser ?? null);
$menuByKey = [];
foreach ($menuState['items'] as $menuItem) {
    $menuByKey[(string) $menuItem['key']] = $menuItem;
}
$bottom = ['dashboard', 'board', 'events', 'work_reports', 'files'];
$bottomLabel = [
    'dashboard' => 'Dashboard',
    'board' => 'Bacheca',
    'events' => 'Calendario',
    'work_reports' => 'Rapportini',
    'files' => 'Files',
];
?>
<!doctype html>
<html lang="it"<?= theme_choice() !== '' ? ' data-theme="' . e(theme_choice()) . '"' : '' ?>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex,nofollow">
    <meta name="theme-color" content="<?= e(Settings::get('color_primary', '#1F5C45')) ?>">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <title><?= e($title ?? 'Area personale') ?> — <?= e(Settings::get('site_name', 'BizPlan')) ?></title>
    <?php head_icons(); ?>
    <link rel="stylesheet" href="/assets/css/app.css?v=171">
    <?php require __DIR__ . '/../partials/theme.php'; ?>
</head>
<body class="has-app-nav">
<?php
$deadlineAlerts = [];
$eventAlerts = [];
if (!empty($authUser['id']) && company_can('deadlines', 'view')) {
    try {
        $deadlineAlerts = \App\Models\Deadline::alerting(
            \App\Models\HouseholdAccess::visibleMemberIds((int) $authUser['id'], 'deadlines'),
            (int) $authUser['id'],
            date('Y-m-d')
        );
    } catch (Throwable) {
        $deadlineAlerts = [];
    }
}
if (!empty($authUser['id']) && company_can('events', 'view')) {
    try {
        $eventAlerts = \App\Models\Event::alerting(
            \App\Models\HouseholdAccess::visibleMemberIds((int) $authUser['id'], 'events'),
            (int) $authUser['id'],
            date('Y-m-d')
        );
    } catch (Throwable) {
        $eventAlerts = [];
    }
}
$alertCount = count($deadlineAlerts) + count($eventAlerts);
$alertPayload = array_merge(
    array_map(static function (array $row): array {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'title' => (string) ($row['title'] ?? ''),
            'due_on' => (string) ($row['due_on'] ?? ''),
            'kind' => 'deadline',
        ];
    }, $deadlineAlerts),
    array_map(static function (array $row): array {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'title' => (string) ($row['title'] ?? ''),
            'due_on' => substr((string) ($row['start_at'] ?? ''), 0, 10),
            'kind' => 'event',
        ];
    }, $eventAlerts)
);
?>
<div class="app-shell">
  <header class="mobile-bar">
    <button class="icon-btn" type="button" data-menu-open aria-label="Apri menu"><?= icon('menu') ?></button>
    <?= brand_html('/app') ?>
    <div class="mobile-bar-actions">
      <?php if ($alertCount > 0): ?>
        <form method="post" action="/app/scadenze/silenzia" class="alert-bell-form">
          <?= csrf_field() ?>
          <input type="hidden" name="to" value="<?= e($_SERVER['REQUEST_URI'] ?? '/app') ?>">
          <button class="icon-btn alert-bell is-ringing" type="submit" title="Disattiva allarmi" aria-label="Disattiva allarmi (<?= (int) $alertCount ?>)">
            <?= icon('bell') ?>
            <span class="alert-count"><?= (int) $alertCount ?></span>
          </button>
        </form>
        <button class="icon-btn alert-sound-toggle is-on" type="button" data-deadline-sound-toggle aria-pressed="true" title="Disattiva suono campanellino" aria-label="Disattiva suono campanellino">
          <?= icon('bell-off') ?>
        </button>
      <?php endif; ?>
      <a class="icon-btn" href="/app/profilo" aria-label="Profilo"><?= icon('user') ?></a>
    </div>
  </header>

  <div class="sidebar-backdrop" data-menu-close hidden></div>
  <aside class="sidebar" id="app-menu">
    <div class="sidebar-head">
      <?= brand_html('/app') ?>
      <button class="icon-btn sidebar-close" type="button" data-menu-close aria-label="Chiudi menu"><?= icon('close') ?></button>
    </div>
    <nav class="side-nav">
      <?php
      $reqPath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '');
      $renderNavItem = static function (array $item) use ($current, $reqPath, $authUser): void {
          $href = (string) $item['href'];
          $label = (string) $item['label'];
          $iconName = (string) $item['icon'];
          $hint = (string) ($item['hint'] ?? '');
          $active = AppMenu::isActive($item, (string) $current, $reqPath);
          $navBadge = 0;
          $navBadgeLabel = '';
          if (!empty($authUser['id'])) {
              [$navBadge, $navBadgeLabel] = AppMenu::badge($item, (int) $authUser['id']);
          }
          ?>
        <a class="<?= $active ? 'is-active' : '' ?>" href="<?= e($href) ?>" data-menu-key="<?= e((string) $item['key']) ?>">
          <span class="nav-icon-wrap">
            <?= icon($iconName) ?>
            <?php if ($navBadge > 0): ?>
              <span class="nav-badge" aria-label="<?= e($navBadgeLabel) ?>"><?= (int) $navBadge ?></span>
            <?php endif; ?>
          </span>
          <span class="nav-copy">
            <span class="nav-name"><?= e($label) ?></span>
            <?php if ($hint !== ''): ?><span class="nav-hint"><?= e($hint) ?></span><?php endif; ?>
          </span>
        </a>
          <?php
      };
      if (!empty($menuState['grouped'])):
          foreach ($menuState['groups'] as $groupIndex => $group):
              $groupItems = array_values(array_filter(
                  $group['items'],
                  static fn (array $item): bool => empty($item['hidden'])
              ));
              if ($groupItems === []) {
                  continue;
              }
      ?>
        <div class="nav-group nav-group-<?= (int) (($groupIndex % 3) + 1) ?>" data-menu-group="<?= e((string) $group['key']) ?>">
          <?php foreach ($groupItems as $item) {
              $renderNavItem($item);
          } ?>
        </div>
      <?php
          endforeach;
      else:
          foreach ($menuItems as $item) {
              $renderNavItem($item);
          }
      endif;
      ?>
    </nav>
    <button class="btn btn-ghost btn-sm menu-customize-open" type="button" data-menu-customize-open>
      <?= icon('sliders') ?><span>Personalizza menu</span>
    </button>
    <?php require __DIR__ . '/../partials/install-app.php'; ?>
    <form class="sidebar-logout" method="post" action="/logout"><?= csrf_field() ?>
      <button class="btn btn-ghost btn-sm nav-logout" type="submit"><?= icon('logout') ?><span>Esci</span></button>
    </form>
    <div class="sidebar-foot">
      <?php $appVersion = trim(setting('app_version')); ?>
      <?php if ($appVersion !== ''): ?><span><?= e($appVersion) ?></span><?php endif; ?>
      <a class="<?= ($current === 'app.about') ? 'is-active' : '' ?>" href="/app/about">About</a>
      <a href="/privacy" target="_blank" rel="noopener">Privacy</a>
      <a href="/cookie">Cookie</a>
    </div>
  </aside>
  <?php require __DIR__ . '/../partials/menu-customize.php'; ?>

  <div class="main">
    <div class="topbar">
      <div>
        <p class="eyebrow"><?= e($authUser['name'] ?? '') ?></p>
        <h1><?= e($title ?? '') ?></h1>
      </div>
      <div class="topbar-actions">
        <?php if ($alertCount > 0): ?>
          <form method="post" action="/app/scadenze/silenzia" class="alert-bell-form">
            <?= csrf_field() ?>
            <input type="hidden" name="to" value="<?= e($_SERVER['REQUEST_URI'] ?? '/app') ?>">
            <button class="alert-bell is-ringing" type="submit" title="Disattiva allarmi" aria-label="Disattiva allarmi (<?= (int) $alertCount ?>)">
              <?= icon('bell', 'nav-icon') ?>
              <span class="alert-count"><?= (int) $alertCount ?></span>
            </button>
          </form>
          <button class="alert-sound-toggle is-on" type="button" data-deadline-sound-toggle aria-pressed="true" title="Disattiva suono campanellino" aria-label="Disattiva suono campanellino">
            <?= icon('bell-off', 'nav-icon') ?>
            <span class="alert-sound-label">Suono</span>
          </button>
        <?php endif; ?>
        <?php require __DIR__ . '/../partials/theme-toggle.php'; ?>
      </div>
    </div>
    <?php banner_slot('app_top'); ?>
    <?php
    if (!empty($authUser['id'])) {
        $subUid = (int) $authUser['id'];
        $subReadOnly = \App\Services\Subscription::isReadOnly($subUid);
        $subTrialLeft = \App\Services\Subscription::trialDaysLeft($subUid);
        if ($subReadOnly): ?>
          <div class="subscription-banner is-expired" role="status">
            <p><strong>La prova è terminata:</strong> scegli un piano per continuare a salvare dati.</p>
            <a class="btn btn-accent btn-sm" href="/prezzi">Vedi i piani</a>
          </div>
        <?php elseif ($subTrialLeft !== null): ?>
          <div class="subscription-banner" role="status">
            <p>Prova gratuita: <strong><?= (int) $subTrialLeft ?></strong> giorn<?= (int) $subTrialLeft === 1 ? 'o' : 'i' ?> rimanenti.</p>
            <a class="btn btn-ghost btn-sm" href="/prezzi">Confronta i piani</a>
          </div>
        <?php endif;
    }
    $appSurvey = null;
    if (!empty($authUser['id']) && \App\Core\Consent::allows('profiling')) {
        $appSurvey = \App\Models\Survey::pendingFor((int) $authUser['id']);
    }
    ?>
    <?php if ($appSurvey !== null): ?>
      <section class="card survey-box">
        <h2><?= e($appSurvey['title']) ?></h2>
        <form class="form" method="post" action="/app/sondaggio">
          <?= csrf_field() ?>
          <?php $survey = $appSurvey; $questions = $appSurvey['questions']; require __DIR__ . '/../partials/survey-fields.php'; ?>
          <div class="cookie-actions">
            <button class="btn btn-primary" type="submit">Invia risposte</button>
          </div>
        </form>
        <?php if ((int) $appSurvey['is_required'] !== 1): ?>
          <form method="post" action="/app/sondaggio/dopo"><?= csrf_field() ?>
            <button class="btn btn-ghost btn-sm" type="submit">Non ora</button>
          </form>
        <?php endif; ?>
      </section>
    <?php endif; ?>
    <?php if (!empty($authUser['must_change_password'])): ?>
      <div class="warn-banner">Per continuare scegli una nuova password. Quella attuale è stata impostata da un amministratore.</div>
    <?php endif; ?>
    <?php require __DIR__ . '/../partials/flashes.php'; ?>
    <?php if ($alertCount > 0): ?>
      <div class="alert-notify-bar" data-deadline-notify hidden>
        <div>
          <strong>Allarmi</strong>
          <p class="muted">Attiva le notifiche del browser e il campanellino (ogni 5 minuti finché non silenzi).</p>
        </div>
        <div class="alert-notify-actions">
          <button class="btn btn-primary btn-sm" type="button" data-deadline-notify-enable>Attiva</button>
          <button class="btn btn-ghost btn-sm" type="button" data-deadline-sound-off>Senza suono</button>
          <button class="btn btn-ghost btn-sm" type="button" data-deadline-notify-dismiss>Non ora</button>
        </div>
      </div>
    <?php endif; ?>
    <?= $content ?>
  </div>

  <?php require __DIR__ . '/../partials/record-detail-dialog.php'; ?>

  <nav class="bottom-nav" aria-label="Navigazione principale">
    <?php
    $bottomReqPath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '');
    foreach ($bottom as $key):
      $item = $menuByKey[$key] ?? null;
      if ($item === null || !empty($item['hidden'])) {
          continue;
      }
      $href = (string) $item['href'];
      $label = (string) $item['label'];
      $iconName = (string) $item['icon'];
      $bottomBadge = 0;
      $bottomBadgeLabel = '';
      if (!empty($authUser['id'])) {
          [$bottomBadge, $bottomBadgeLabel] = AppMenu::badge($item, (int) $authUser['id']);
      }
      $bottomActive = AppMenu::isActive($item, (string) $current, $bottomReqPath);
    ?>
      <a class="<?= $bottomActive ? 'is-active' : '' ?>" href="<?= e($href) ?>">
        <span class="bottom-icon-wrap">
          <?= icon($iconName) ?>
          <?php if ($bottomBadge > 0): ?>
            <span class="nav-badge" aria-label="<?= e($bottomBadgeLabel) ?>"><?= (int) $bottomBadge ?></span>
          <?php endif; ?>
        </span>
        <span><?= e($bottomLabel[$key] ?? $label) ?></span>
      </a>
    <?php endforeach; ?>
    <button class="bottom-more" type="button" data-menu-open aria-label="Altre voci">
      <?= icon('more') ?>
      <span>Altro</span>
    </button>
  </nav>
</div>
<?php require __DIR__ . '/../partials/ai-assistant.php'; ?>
<script type="application/json" id="fp-deadline-alerts"><?= json_encode($alertPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<script src="/assets/js/app.js?v=102"></script>
<?php require __DIR__ . '/../partials/cookie-bar.php'; ?>
</body>
</html>
