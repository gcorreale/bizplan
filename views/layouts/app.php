<?php
use App\Core\Settings;
$current = $view ?? '';
$links = [
    'app.dashboard' => ['/app', 'Dashboard', 'home'],
    'app.board' => ['/app/bacheca', 'Bacheca', 'sticky'],
    'app.board-form' => ['/app/bacheca', 'Bacheca', 'sticky'],
    'app.board-show' => ['/app/bacheca', 'Bacheca', 'sticky'],
    'app.contacts' => ['/app/rubrica', 'Rubrica', 'book'],
    'app.contact-form' => ['/app/rubrica', 'Rubrica', 'book'],
    'app.contact-show' => ['/app/rubrica', 'Rubrica', 'book'],
    'app.events' => ['/app/avvenimenti', 'Calendario', 'calendar'],
    'app.event-form' => ['/app/avvenimenti', 'Calendario', 'calendar'],
    'app.work-reports' => ['/app/rapportini', 'Rapportini', 'clipboard'],
    'app.work-report-show' => ['/app/rapportini', 'Rapportini', 'clipboard'],
    'app.work-report-form' => ['/app/rapportini', 'Rapportini', 'clipboard'],
    'app.files' => ['/app/file', 'Files', 'folder'],
    'app.deadlines' => ['/app/scadenze', 'Scadenze', 'bell'],
    'app.deadline-form' => ['/app/scadenze', 'Scadenze', 'bell'],
    'app.transactions' => ['/app/movimenti', 'Prima nota', 'wallet'],
    'app.transaction-form' => ['/app/movimenti', 'Prima nota', 'wallet'],
    'app.ledgers' => ['/app/schede-contabili', 'Schede contabili', 'book'],
    'app.ledger-form' => ['/app/schede-contabili', 'Schede contabili', 'book'],
    'app.previsioni' => ['/app/previsioni', 'Previsioni', 'budget'],
];
if ((int) ($authUser['piggy_enabled'] ?? 0) === 1) {
    $withPiggy = [];
    foreach ($links as $key => $link) {
        $withPiggy[$key] = $link;
        if ($key === 'app.ledger-form') {
            $withPiggy['app.piggy'] = ['/app/salvadanaio', 'Salvadanaio', 'piggy'];
        }
    }
    $links = $withPiggy;
}
$links += [
    'app.warehouse' => ['/app/magazzino', 'Magazzino', 'boxes'],
    'app.warehouse-product' => ['/app/magazzino', 'Magazzino', 'boxes'],
    'app.quotes' => ['/app/preventivi', 'Preventivi', 'invoice'],
    'app.commercial-docs' => ['/app/preventivi', 'Preventivi', 'invoice'],
    'app.commercial-doc-form' => ['/app/preventivi', 'Preventivi', 'invoice'],
    'app.orders' => ['/app/ordini', 'Ordini clienti', 'cart'],
    'app.invoices' => ['/app/fatture', 'Fatture', 'invoice'],
    'app.supplier-invoices' => ['/app/fatture-fornitori', 'Fatture fornitori', 'invoice'],
    'app.supplier-invoice-form' => ['/app/fatture-fornitori', 'Fatture fornitori', 'invoice'],
    'app.supplier-invoice-show' => ['/app/fatture-fornitori', 'Fatture fornitori', 'invoice'],
    'app.supplier-invoice-import' => ['/app/fatture-fornitori', 'Fatture fornitori', 'invoice'],
    'app.ddt' => ['/app/ddt', 'DDT', 'page'],
    'app.jobs' => ['/app/commesse', 'Commesse', 'clipboard'],
    'app.job-form' => ['/app/commesse', 'Commesse', 'clipboard'],
    'app.job-show' => ['/app/commesse', 'Commesse', 'clipboard'],
    'app.budgets' => ['/app/budget', 'Budget', 'budget'],
    'app.accounts' => ['/app/conti', 'Conti', 'bank'],
    'app.account-form' => ['/app/conti', 'Conti', 'bank'],
    'app.categories' => ['/app/categorie', 'Categorie', 'tags'],
    'app.category-form' => ['/app/categorie', 'Categorie', 'tags'],
    'app.members' => ['/app/azienda', 'Azienda', 'users'],
    'app.member-form' => ['/app/azienda', 'Azienda', 'users'],
    'app.member-person-form' => ['/app/azienda', 'Azienda', 'users'],
    'app.member-password-form' => ['/app/azienda', 'Azienda', 'users'],
    'app.household-role-form' => ['/app/azienda', 'Azienda', 'users'],
    'app.invite' => ['/app/azienda', 'Azienda', 'users'],
    'app.profile' => ['/app/profilo', 'Profilo', 'user'],
    'app.security' => ['/app/sicurezza', 'Sicurezza', 'shield'],
    'app.trash' => ['/app/cestino', 'Cestino', 'trash'],
];
$bottom = ['app.dashboard', 'app.board', 'app.events', 'app.work-reports', 'app.files'];
$bottomLabel = [
    'app.dashboard' => 'Dashboard',
    'app.board' => 'Bacheca',
    'app.events' => 'Calendario',
    'app.work-reports' => 'Rapportini',
    'app.files' => 'Files',
];
$navHints = [
    '/app' => 'Riepilogo di oggi',
    '/app/bacheca' => 'Post-it aziendali',
    '/app/rubrica' => 'Contatti e note',
    '/app/avvenimenti' => 'Calendario e promemoria',
    '/app/rapportini' => 'Ore e attività',
    '/app/file' => 'Allegati e foto',
    '/app/scadenze' => 'Promemoria e rate',
    '/app/movimenti' => 'Prima nota: entrate e uscite',
    '/app/schede-contabili' => 'Partitario per soggetto',
    '/app/previsioni' => 'Cassa, incassi e margini',
    '/app/salvadanaio' => 'Versamenti e prelievi',
    '/app/magazzino' => 'Prodotti, carichi e giacenze',
    '/app/preventivi' => 'Offerte ai clienti',
    '/app/ordini' => 'Ordini ricevuti',
    '/app/fatture' => 'Fatture emesse',
    '/app/fatture-fornitori' => 'Fatture ricevute dai fornitori',
    '/app/ddt' => 'Documenti di trasporto',
    '/app/commesse' => 'Cantieri, costi e documenti',
    '/app/budget' => 'Limiti di spesa',
    '/app/conti' => 'Saldi e tipologie',
    '/app/categorie' => 'Voci di entrata e uscita',
    '/app/azienda' => 'Componenti, documenti, turni, dati e ruoli',
    '/app/profilo' => 'Nome, moduli e preferenze',
    '/app/sicurezza' => 'Password e verifica',
    '/app/cestino' => 'Elementi eliminati',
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
    <link rel="stylesheet" href="/assets/css/app.css?v=170">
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
      $seen = [];
      $reqPath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '');
      $reqTab = (string) ($_GET['tab'] ?? '');
      foreach ($links as $key => [$href, $label, $iconName]):
        if (isset($seen[$href])) {
            continue;
        }
        $seen[$href] = true;
        $pathOnly = explode('?', $href, 2)[0];
        $section = \App\Models\HouseholdAccess::sectionForPath($pathOnly);
        if ($section !== null && !company_can($section, 'view')) {
            continue;
        }
        $moduleKey = module_for_path($pathOnly);
        if ($moduleKey !== null && !module_enabled($authUser ?? null, $moduleKey)) {
            continue;
        }
        if ($pathOnly === '/app/previsioni' && !empty($authUser['id'])
            && !\App\Services\CashForecast::canSeeFinances((int) $authUser['id'], $authUser)
        ) {
            continue;
        }
        $sameMappedHref = isset($links[$current]) && $links[$current][0] === $href
            && !in_array($current, ['app.commercial-docs', 'app.commercial-doc-form'], true);
        $active = ($current === $key)
            || $sameMappedHref
            || ($pathOnly === $reqPath && $pathOnly !== '/app/azienda')
            || ($pathOnly !== '/app' && $pathOnly !== '/app/azienda' && str_starts_with($reqPath, $pathOnly . '/'))
            || ($pathOnly === '/app/azienda' && (
                $reqPath === '/app/azienda'
                || str_starts_with($reqPath, '/app/documenti')
            ) && (
                $current === 'app.members'
                || str_starts_with((string) $current, 'app.member')
                || $current === 'app.household-role-form'
                || $current === 'app.invite'
                || $current === 'app.assets'
                || $current === 'app.assets-upload'
                || str_starts_with($reqPath, '/app/documenti')
            ));
      ?>
        <?php
          $navBadge = 0;
          $navBadgeLabel = '';
          if ($pathOnly === '/app/bacheca' && !empty($authUser['id']) && company_can('board', 'view')) {
              try {
                  $navBadge = \App\Models\BoardPost::unreadCountFor((int) $authUser['id']);
              } catch (Throwable) {
                  $navBadge = 0;
              }
              $navBadgeLabel = (int) $navBadge . ' post-it da leggere';
          } elseif ($pathOnly === '/app/file' && !empty($authUser['id']) && company_can('files', 'view')) {
              try {
                  $navBadge = \App\Models\CompanyAsset::unreadCountFor(\App\Models\CompanyAsset::KIND_FILE, (int) $authUser['id']);
              } catch (Throwable) {
                  $navBadge = 0;
              }
              $navBadgeLabel = (int) $navBadge . ' file da leggere';
          } elseif ($pathOnly === '/app/azienda' && !empty($authUser['id']) && company_can('documents', 'view')) {
              try {
                  $navBadge = \App\Models\CompanyAsset::unreadCountFor(\App\Models\CompanyAsset::KIND_DOCUMENT, (int) $authUser['id']);
              } catch (Throwable) {
                  $navBadge = 0;
              }
              $navBadgeLabel = (int) $navBadge . ' document' . ((int) $navBadge === 1 ? 'o' : 'i') . ' da leggere';
          } elseif ($pathOnly === '/app/cestino' && !empty($authUser['id'])) {
              try {
                  $navBadge = \App\Models\TrashItem::countForUser((int) $authUser['id']);
              } catch (Throwable) {
                  $navBadge = 0;
              }
              $navBadgeLabel = (int) $navBadge . ' element' . ((int) $navBadge === 1 ? 'o' : 'i') . ' nel cestino';
          }
        ?>
        <a class="<?= $active ? 'is-active' : '' ?>" href="<?= e($href) ?>">
          <span class="nav-icon-wrap">
            <?= icon($iconName) ?>
            <?php if ($navBadge > 0): ?>
              <span class="nav-badge" aria-label="<?= e($navBadgeLabel) ?>"><?= (int) $navBadge ?></span>
            <?php endif; ?>
          </span>
          <span class="nav-copy">
            <span class="nav-name"><?= e($label) ?></span>
            <?php if (($navHints[$href] ?? '') !== ''): ?><span class="nav-hint"><?= e($navHints[$href]) ?></span><?php endif; ?>
          </span>
        </a>
      <?php endforeach; ?>
    </nav>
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
    <?php foreach ($bottom as $key):
      [$href, $label, $iconName] = $links[$key];
      $pathOnly = explode('?', $href, 2)[0];
      $bottomSection = \App\Models\HouseholdAccess::sectionForPath($pathOnly);
      if ($bottomSection !== null && !company_can($bottomSection, 'view')) {
          continue;
      }
      $bottomModule = module_for_path($pathOnly);
      if ($bottomModule !== null && !module_enabled($authUser ?? null, $bottomModule)) {
          continue;
      }
      $bottomBadge = 0;
      $bottomBadgeLabel = '';
      if (!empty($authUser['id'])) {
          try {
              if ($pathOnly === '/app/bacheca' && company_can('board', 'view')) {
                  $bottomBadge = \App\Models\BoardPost::unreadCountFor((int) $authUser['id']);
                  $bottomBadgeLabel = (int) $bottomBadge . ' post-it da leggere';
              } elseif ($pathOnly === '/app/file' && company_can('files', 'view')) {
                  $bottomBadge = \App\Models\CompanyAsset::unreadCountFor(\App\Models\CompanyAsset::KIND_FILE, (int) $authUser['id']);
                  $bottomBadgeLabel = (int) $bottomBadge . ' file da leggere';
              }
          } catch (Throwable) {
              $bottomBadge = 0;
          }
      }
    ?>
      <a class="<?= ($current === $key || (isset($links[$current]) && $links[$current][0] === $href) || ($pathOnly !== '/app' && str_starts_with((string) (parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: ''), $pathOnly . '/'))) ? 'is-active' : '' ?>" href="<?= e($href) ?>">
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
<script src="/assets/js/app.js?v=101"></script>
<?php require __DIR__ . '/../partials/cookie-bar.php'; ?>
</body>
</html>
