<?php
use App\Core\CountryNames;
use App\Core\UserAgent;
use App\Core\WorldMap;
use App\Models\Visit;

$filters = $filters ?? [];
$report = $report ?? [];
$tab = (string) ($filters['tab'] ?? 'riepilogo');
if (!isset(Visit::TABS[$tab])) {
    $tab = 'riepilogo';
}
$periods = [
    'oggi' => 'Oggi',
    '7' => '7 giorni',
    '30' => '30 giorni',
    'anno' => 'Quest’anno',
    'tutto' => 'Tutto',
];
$perPage = (int) ($report['per_page'] ?? ($filters['per_page'] ?? 25));
$page = max(1, (int) ($report['page'] ?? ($filters['page'] ?? 1)));
$totalPages = max(1, (int) ($report['total_pages'] ?? 1));
$totalRows = (int) ($report['latest_total'] ?? 0);
$queryParams = static function (array $override = []) use ($filters, $tab, $perPage, $page): array {
    $q = [
        'tab' => array_key_exists('tab', $override) ? $override['tab'] : $tab,
        'periodo' => $override['periodo'] ?? ($filters['periodo'] ?? '30'),
        'from' => array_key_exists('from', $override) ? $override['from'] : ($filters['from_input'] ?? ''),
        'to' => array_key_exists('to', $override) ? $override['to'] : ($filters['to_input'] ?? ''),
        'paese' => array_key_exists('paese', $override) ? $override['paese'] : ($filters['country'] ?? ''),
        'browser' => array_key_exists('browser', $override) ? $override['browser'] : ($filters['browser'] ?? ''),
        'dispositivo' => array_key_exists('dispositivo', $override) ? $override['dispositivo'] : ($filters['device'] ?? ''),
        'pagina' => array_key_exists('pagina', $override) ? $override['pagina'] : ($filters['path'] ?? ''),
        'sorgente' => array_key_exists('sorgente', $override) ? $override['sorgente'] : ($filters['source'] ?? ''),
        'ip' => array_key_exists('ip', $override) ? $override['ip'] : ($filters['ip'] ?? ''),
        'per_page' => array_key_exists('per_page', $override) ? $override['per_page'] : $perPage,
        'page' => array_key_exists('page', $override) ? $override['page'] : $page,
    ];
    if (($q['tab'] ?? '') === 'riepilogo') {
        $q['tab'] = '';
    }
    if ((string) ($q['periodo'] ?? '') === '30') {
        $q['periodo'] = '';
    }
    if ((int) ($q['per_page'] ?? 25) === 25) {
        $q['per_page'] = '';
    }
    if ((int) ($q['page'] ?? 1) <= 1) {
        $q['page'] = '';
    }

    return array_filter($q, static fn ($value) => $value !== '' && $value !== null);
};
$query = static function (array $override = []) use ($queryParams): string {
    $q = $queryParams($override);

    return '/admin/visite' . ($q === [] ? '' : '?' . http_build_query($q));
};
$tabHref = static function (string $key) use ($query): string {
    return $query(['tab' => $key, 'page' => 1]);
};
$bars = static function (array $rows, callable $label, callable $href): void {
    if ($rows === []) {
        echo '<p class="muted">Nessun dato in questo periodo.</p>';
        return;
    }
    $max = 1;
    foreach ($rows as $row) {
        $max = max($max, (int) $row['total']);
    }
    echo '<ul class="visit-bars">';
    foreach ($rows as $row) {
        $total = (int) $row['total'];
        $pct = max(4, (int) round(($total / $max) * 100));
        $name = $label($row);
        $link = $href($row);
        $nameHtml = $link !== '' ? '<a href="' . e($link) . '">' . e($name) . '</a>' : '<span>' . e($name) . '</span>';
        echo '<li>' . $nameHtml;
        echo '<span class="visit-track" role="img" aria-label="' . e($name . ': ' . $total) . '"><span class="' . ($total === $max ? 'is-peak' : '') . '" style="width: ' . $pct . '%"></span></span>';
        echo '<b>' . $total . '</b></li>';
    }
    echo '</ul>';
};
$mapCounts = [];
foreach ($report['countries'] ?? [] as $row) {
    if (($row['key'] ?? '') !== 'xx') {
        $mapCounts[(string) $row['key']] = (int) $row['total'];
    }
}
$selected = (string) ($filters['country'] ?? '');
$active = [];
if ($selected !== '') {
    $active[] = CountryNames::label($selected);
}
if (($filters['browser'] ?? '') !== '') {
    $active[] = UserAgent::browser((string) $filters['browser']);
}
if (($filters['device'] ?? '') !== '') {
    $active[] = UserAgent::device((string) $filters['device']);
}
$listActive = $active;
if (($filters['path'] ?? '') !== '') {
    $listActive[] = 'Pagina: ' . (string) $filters['path'];
}
if (($filters['source'] ?? '') !== '') {
    $listActive[] = 'Sorgente: ' . (string) $filters['source'];
}
if (($filters['ip'] ?? '') !== '') {
    $listActive[] = 'IP: ' . (string) $filters['ip'];
}
if (($filters['from_input'] ?? '') !== '' || ($filters['to_input'] ?? '') !== '') {
    $listActive[] = 'Data: ' . trim(($filters['from_input'] ?? '') . ' → ' . ($filters['to_input'] ?? ''), ' →');
}
$pageHref = static function (int $target) use ($query): string {
    return $query(['page' => $target, 'tab' => 'visitatori']);
};
$hiddenKeep = static function (array $keys) use ($filters, $tab, $perPage): void {
    $map = [
        'tab' => $tab,
        'periodo' => (string) ($filters['periodo'] ?? '30'),
        'from' => (string) ($filters['from_input'] ?? ''),
        'to' => (string) ($filters['to_input'] ?? ''),
        'paese' => (string) ($filters['country'] ?? ''),
        'browser' => (string) ($filters['browser'] ?? ''),
        'dispositivo' => (string) ($filters['device'] ?? ''),
        'pagina' => (string) ($filters['path'] ?? ''),
        'sorgente' => (string) ($filters['source'] ?? ''),
        'ip' => (string) ($filters['ip'] ?? ''),
        'per_page' => $perPage !== 25 ? (string) $perPage : '',
    ];
    foreach ($keys as $key) {
        $value = $map[$key] ?? '';
        if ($value === '' || ($key === 'periodo' && $value === '30') || ($key === 'tab' && $value === 'riepilogo')) {
            continue;
        }
        echo '<input type="hidden" name="' . e($key) . '" value="' . e((string) $value) . '">';
    }
};
?>
<?php if ($tab !== 'visitatori'): ?>
<section class="card">
  <h2>Filtri</h2>
  <form class="visit-filters" method="get" action="/admin/visite">
    <?php $hiddenKeep(['tab', 'pagina', 'sorgente', 'ip', 'per_page']); ?>
    <div class="pills">
      <?php foreach ($periods as $value => $label): $value = (string) $value; ?>
        <label class="pill <?= ($filters['periodo'] ?? '') === $value ? 'is-on' : '' ?>">
          <input type="radio" name="periodo" value="<?= e($value) ?>" <?= ($filters['periodo'] ?? '') === $value ? 'checked' : '' ?>>
          <?= e($label) ?>
        </label>
      <?php endforeach; ?>
    </div>
    <div class="grid-2">
      <div class="field"><label for="visit-from">Dal</label><input id="visit-from" type="date" name="from" value="<?= e((string) ($filters['from_input'] ?? '')) ?>"></div>
      <div class="field"><label for="visit-to">Al</label><input id="visit-to" type="date" name="to" value="<?= e((string) ($filters['to_input'] ?? '')) ?>"></div>
      <div class="field">
        <label for="visit-country">Paese</label>
        <select id="visit-country" name="paese">
          <option value="">Tutti i paesi</option>
          <option value="xx" <?= $selected === 'xx' ? 'selected' : '' ?>>Non disponibile</option>
          <?php foreach ($report['countries'] ?? [] as $row): if (($row['key'] ?? '') === 'xx') continue; ?>
            <option value="<?= e((string) $row['key']) ?>" <?= $selected === (string) $row['key'] ? 'selected' : '' ?>><?= e(CountryNames::label((string) $row['key'])) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="visit-browser">Browser</label>
        <select id="visit-browser" name="browser">
          <option value="">Tutti i browser</option>
          <?php foreach (UserAgent::BROWSERS as $key => $label): ?>
            <option value="<?= e($key) ?>" <?= ($filters['browser'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="visit-device">Dispositivo</label>
        <select id="visit-device" name="dispositivo">
          <option value="">Tutti i dispositivi</option>
          <?php foreach (UserAgent::DEVICES as $key => $label): ?>
            <option value="<?= e($key) ?>" <?= ($filters['device'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="cookie-actions">
      <button class="btn btn-primary" type="submit" name="applica" value="1">Applica</button>
      <a class="btn btn-ghost" href="<?= e($query(['periodo' => '30', 'from' => '', 'to' => '', 'paese' => '', 'browser' => '', 'dispositivo' => '', 'page' => 1])) ?>">Azzera</a>
    </div>
  </form>
  <?php if ($active !== []): ?>
    <p class="visit-note">Filtro attivo: <b><?= e(implode(' · ', $active)) ?></b></p>
  <?php endif; ?>
</section>
<?php endif; ?>

<nav class="data-io-tabs" role="tablist" aria-label="Sezioni visite">
  <?php foreach (Visit::TABS as $key => $label): ?>
    <a
      class="data-io-tab<?= $tab === $key ? ' is-active' : '' ?>"
      href="<?= e($tabHref($key)) ?>"
      role="tab"
      aria-selected="<?= $tab === $key ? 'true' : 'false' ?>"
    ><?= e($label) ?></a>
  <?php endforeach; ?>
</nav>

<?php if ($tab === 'riepilogo'): ?>
<?php
$topBrowser = $report['browsers'][0] ?? null;
$topBrowserLabel = is_array($topBrowser) ? UserAgent::browser((string) $topBrowser['key']) : '—';
?>
<div class="grid-3">
  <article class="card stat"><span class="muted">Visite</span><b><?= (int) ($report['visits'] ?? 0) ?></b></article>
  <article class="card stat"><span class="muted">Visitatori</span><b><?= (int) ($report['unique'] ?? 0) ?></b></article>
  <article class="card stat"><span class="muted">Browser principale</span><b><?= e($topBrowserLabel) ?></b></article>
</div>
<?php elseif ($tab === 'provenienza'): ?>
<section class="card">
  <h2>Provenienza</h2>
  <p class="muted">Clicca un paese sulla mappa per vedere solo quei visitatori. Un secondo clic toglie il filtro.</p>
  <div class="visit-map">
    <?= WorldMap::html($mapCounts, $selected === 'xx' ? '' : $selected, $query(['paese' => ''])) ?>
  </div>
  <p class="visit-map-credit">Mappa di Al MacDonald e Fritz Lekschas, CC BY-SA 3.0. Paesi da <a href="https://db-ip.com" rel="noopener">DB-IP</a>.</p>
  <?php $bars($report['countries'] ?? [], static function (array $row): string {
      return CountryNames::label((string) $row['key']);
  }, static function (array $row) use ($query, $selected): string {
      $code = (string) $row['key'];
      return $query(['paese' => $selected === $code ? '' : $code, 'page' => 1]);
  }); ?>
  <p class="visit-note">L’indirizzo IP è visibile in questa pagina solo all’amministrazione, per le visite nuove. Le visite già registrate senza IP mostrano un trattino e non si possono ricostruire. L’hash dell’IP resta per il conteggio dei visitatori. Il paese si ricava al momento della visita dai dati GeoIP locali. Dietro nginx/Cloudflare serve l’IP reale del visitatore (l’app usa già <code>X-Forwarded-For</code> / <code>CF-Connecting-IP</code> quando il proxy è locale). Le visite già registrate senza paese non si possono ricostruire.</p>
</section>
<?php elseif ($tab === 'browser'): ?>
<section class="card">
  <h2>Browser</h2>
  <?php $bars($report['browsers'] ?? [], static function (array $row): string {
      return UserAgent::browser((string) $row['key']);
  }, static function (array $row) use ($query, $filters): string {
      $key = (string) $row['key'];
      return $query(['browser' => ($filters['browser'] ?? '') === $key ? '' : $key, 'page' => 1]);
  }); ?>
</section>
<?php elseif ($tab === 'dispositivi'): ?>
<section class="card">
  <h2>Sistemi e dispositivi</h2>
  <?php $bars($report['systems'] ?? [], static function (array $row): string {
      return UserAgent::system((string) $row['key']);
  }, static fn (array $row): string => ''); ?>
  <?php $bars($report['devices'] ?? [], static function (array $row): string {
      return UserAgent::device((string) $row['key']);
  }, static function (array $row) use ($query, $filters): string {
      $key = (string) $row['key'];
      return $query(['dispositivo' => ($filters['device'] ?? '') === $key ? '' : $key, 'page' => 1]);
  }); ?>
</section>
<?php elseif ($tab === 'giorni'): ?>
<section class="card">
  <h2>Per giorno</h2>
  <?php
    $days = $report['days'] ?? [];
    if ($days === []) {
        echo '<p class="muted">Nessuna visita in questo periodo.</p>';
    } else {
        $max = 1;
        foreach ($days as $row) {
            $max = max($max, (int) $row['total']);
        }
        $months = [1 => 'gen', 2 => 'feb', 3 => 'mar', 4 => 'apr', 5 => 'mag', 6 => 'giu', 7 => 'lug', 8 => 'ago', 9 => 'set', 10 => 'ott', 11 => 'nov', 12 => 'dic'];
        echo '<ul class="visit-rows">';
        foreach ($days as $row) {
            $total = (int) $row['total'];
            $pct = max(4, (int) round(($total / $max) * 100));
            $stamp = strtotime((string) $row['day']) ?: time();
            $label = date('j', $stamp) . ' ' . ($months[(int) date('n', $stamp)] ?? '');
            echo '<li><span class="visit-day">' . e($label) . '</span><span class="visit-track"><span class="' . ($total === $max ? 'is-peak' : '') . '" style="width: ' . $pct . '%"></span></span><b>' . $total . '</b></li>';
        }
        echo '</ul>';
    }
  ?>
</section>
<?php elseif ($tab === 'pagine'): ?>
<section class="card">
  <h2>Pagine</h2>
  <?php if (($report['pages'] ?? []) === []): ?>
    <p class="muted">Nessuna pagina in questo periodo.</p>
  <?php else: ?>
    <ol class="page-rank">
      <?php
        $pageMax = 1;
        foreach ($report['pages'] as $row) {
            $pageMax = max($pageMax, (int) $row['total']);
        }
        foreach ($report['pages'] as $row):
          $total = (int) $row['total'];
          $pct = max(4, (int) round(($total / $pageMax) * 100));
      ?>
        <li>
          <span class="page-path" title="<?= e($row['path']) ?>"><?= e($row['path']) ?></span>
          <span class="visit-track"><span style="width: <?= $pct ?>%"></span></span>
          <b><?= $total ?></b>
        </li>
      <?php endforeach; ?>
    </ol>
  <?php endif; ?>
</section>
<?php else: ?>
<section class="card">
  <h2>Visitatori</h2>
  <form class="visit-filters" method="get" action="/admin/visite">
    <input type="hidden" name="tab" value="visitatori">
    <div class="pills">
      <?php foreach ($periods as $value => $label): $value = (string) $value; ?>
        <label class="pill <?= ($filters['periodo'] ?? '') === $value ? 'is-on' : '' ?>">
          <input type="radio" name="periodo" value="<?= e($value) ?>" <?= ($filters['periodo'] ?? '') === $value ? 'checked' : '' ?>>
          <?= e($label) ?>
        </label>
      <?php endforeach; ?>
    </div>
    <div class="grid-2">
      <div class="field"><label for="visit-list-from">Dal</label><input id="visit-list-from" type="date" name="from" value="<?= e((string) ($filters['from_input'] ?? '')) ?>"></div>
      <div class="field"><label for="visit-list-to">Al</label><input id="visit-list-to" type="date" name="to" value="<?= e((string) ($filters['to_input'] ?? '')) ?>"></div>
      <div class="field">
        <label for="visit-list-path">Pagina</label>
        <input id="visit-list-path" type="search" name="pagina" value="<?= e((string) ($filters['path'] ?? '')) ?>" placeholder="/privacy" autocomplete="off">
      </div>
      <div class="field">
        <label for="visit-list-country">Paese</label>
        <select id="visit-list-country" name="paese">
          <option value="">Tutti i paesi</option>
          <option value="xx" <?= $selected === 'xx' ? 'selected' : '' ?>>Non disponibile</option>
          <?php foreach ($report['countries'] ?? [] as $row): if (($row['key'] ?? '') === 'xx') continue; ?>
            <option value="<?= e((string) $row['key']) ?>" <?= $selected === (string) $row['key'] ? 'selected' : '' ?>><?= e(CountryNames::label((string) $row['key'])) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="visit-list-browser">Browser</label>
        <select id="visit-list-browser" name="browser">
          <option value="">Tutti i browser</option>
          <?php foreach (UserAgent::BROWSERS as $key => $label): ?>
            <option value="<?= e($key) ?>" <?= ($filters['browser'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="visit-list-device">Dispositivo</label>
        <select id="visit-list-device" name="dispositivo">
          <option value="">Tutti i dispositivi</option>
          <?php foreach (UserAgent::DEVICES as $key => $label): ?>
            <option value="<?= e($key) ?>" <?= ($filters['device'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="visit-list-source">Sorgente</label>
        <input id="visit-list-source" type="search" name="sorgente" value="<?= e((string) ($filters['source'] ?? '')) ?>" placeholder="Diretto o dominio" autocomplete="off">
      </div>
      <div class="field">
        <label for="visit-list-ip">IP</label>
        <input id="visit-list-ip" type="search" name="ip" value="<?= e((string) ($filters['ip'] ?? '')) ?>" placeholder="127.0.0.1" autocomplete="off">
      </div>
      <div class="field">
        <label for="visit-per-page">Risultati per pagina</label>
        <select id="visit-per-page" name="per_page">
          <?php foreach (per_page_choices() as $n): ?>
            <option value="<?= $n ?>" <?= $perPage === $n ? 'selected' : '' ?>><?= e(per_page_label($n)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="cookie-actions">
      <button class="btn btn-primary" type="submit" name="applica" value="1">Applica</button>
      <a class="btn btn-ghost" href="/admin/visite?tab=visitatori">Azzera</a>
    </div>
  </form>
  <?php if ($listActive !== []): ?>
    <p class="visit-note">Filtro attivo: <b><?= e(implode(' · ', $listActive)) ?></b></p>
  <?php endif; ?>
  <p class="muted">
    <?php if ($totalRows > 0): ?>
      <?= $totalRows ?> risultat<?= $totalRows === 1 ? 'o' : 'i' ?>
      <?php if ($totalPages > 1): ?> · pagina <?= $page ?>/<?= $totalPages ?><?php endif; ?>
    <?php else: ?>
      Nessuna visita con questi filtri.
    <?php endif; ?>
  </p>
  <?php if (($report['latest'] ?? []) === []): ?>
    <p class="muted">Nessuna visita con questi filtri.</p>
  <?php else: ?>
    <table class="table">
      <thead><tr><th>Quando</th><th>Pagina</th><th>Paese</th><th>Browser</th><th>Dispositivo</th><th>Sorgente</th><th>IP</th></tr></thead>
      <tbody>
      <?php foreach ($report['latest'] as $row):
        $stamp = strtotime((string) $row['visited_at']);
        $when = $stamp ? date('d/m/Y H:i', $stamp) : (string) $row['visited_at'];
        $ref = trim((string) ($row['referer'] ?? ''));
        $host = $ref !== '' ? (parse_url($ref, PHP_URL_HOST) ?: $ref) : 'Diretto';
        $ip = trim((string) ($row['ip'] ?? ''));
      ?>
        <tr>
          <td><?= e($when) ?></td>
          <td><?= e((string) $row['path']) ?></td>
          <td><?= e(CountryNames::label((string) ($row['country'] ?? ''))) ?></td>
          <td><?= e(UserAgent::browser((string) ($row['browser'] ?? ''))) ?> · <?= e(UserAgent::system((string) ($row['os'] ?? ''))) ?></td>
          <td><?= e(UserAgent::device((string) $row['device'] ?? '')) ?></td>
          <td><?= e((string) $host) ?></td>
          <td><?= e($ip !== '' ? $ip : '—') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php if ($totalPages > 1): ?>
      <nav class="deadline-pager" aria-label="Paginazione visitatori">
        <?php if ($page > 1): ?>
          <a class="btn btn-ghost btn-sm" href="<?= e($pageHref($page - 1)) ?>">Precedente</a>
        <?php endif; ?>
        <span class="muted">Pagina <?= $page ?> di <?= $totalPages ?></span>
        <?php if ($page < $totalPages): ?>
          <a class="btn btn-ghost btn-sm" href="<?= e($pageHref($page + 1)) ?>">Successiva</a>
        <?php endif; ?>
        <form class="deadline-pager-goto" method="get" action="/admin/visite">
          <?php foreach ($queryParams(['page' => '', 'tab' => 'visitatori']) as $key => $value): ?>
            <input type="hidden" name="<?= e((string) $key) ?>" value="<?= e((string) $value) ?>">
          <?php endforeach; ?>
          <label class="deadline-pager-label" for="visit-page-goto">Vai</label>
          <input class="deadline-pager-input" id="visit-page-goto" type="number" name="page" min="1" max="<?= $totalPages ?>" value="<?= $page ?>">
          <button class="btn btn-ghost btn-sm" type="submit">Vai</button>
        </form>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</section>
<?php endif; ?>
