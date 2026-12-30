<?php
use App\Core\CountryNames;
use App\Core\UserAgent;
use App\Core\WorldMap;

$filters = $filters ?? [];
$report = $report ?? [];
$periods = [
    'oggi' => 'Oggi',
    '7' => '7 giorni',
    '30' => '30 giorni',
    'anno' => 'Quest’anno',
    'tutto' => 'Tutto',
];
$query = static function (array $override = []) use ($filters): string {
    $q = [
        'periodo' => $override['periodo'] ?? ($filters['periodo'] ?? '30'),
        'from' => $filters['from_input'] ?? '',
        'to' => $filters['to_input'] ?? '',
        'paese' => array_key_exists('paese', $override) ? $override['paese'] : ($filters['country'] ?? ''),
        'browser' => array_key_exists('browser', $override) ? $override['browser'] : ($filters['browser'] ?? ''),
        'dispositivo' => array_key_exists('dispositivo', $override) ? $override['dispositivo'] : ($filters['device'] ?? ''),
    ];
    $q = array_filter($q, static fn ($value) => $value !== '' && $value !== null);

    return '/admin/visite' . ($q === [] ? '' : '?' . http_build_query($q));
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
?>
<section class="card">
  <h2>Filtri</h2>
  <form class="visit-filters" method="get" action="/admin/visite">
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
      <a class="btn btn-ghost" href="/admin/visite">Azzera</a>
    </div>
  </form>
  <?php if ($active !== []): ?>
    <p class="visit-note">Filtro attivo: <b><?= e(implode(' · ', $active)) ?></b></p>
  <?php endif; ?>
</section>

<?php
$topBrowser = $report['browsers'][0] ?? null;
$topBrowserLabel = is_array($topBrowser) ? UserAgent::browser((string) $topBrowser['key']) : '—';
?>
<div class="grid-3" style="margin-top:18px">
  <article class="card stat"><span class="muted">Visite</span><b><?= (int) ($report['visits'] ?? 0) ?></b></article>
  <article class="card stat"><span class="muted">Visitatori</span><b><?= (int) ($report['unique'] ?? 0) ?></b></article>
  <article class="card stat"><span class="muted">Browser principale</span><b><?= e($topBrowserLabel) ?></b></article>
</div>

<section class="card" style="margin-top:18px">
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
      return $query(['paese' => $selected === $code ? '' : $code]);
  }); ?>
  <p class="visit-note">L’indirizzo IP è visibile in questa pagina solo all’amministrazione, per le visite nuove. Le visite già registrate senza IP mostrano un trattino e non si possono ricostruire. L’hash dell’IP resta per il conteggio dei visitatori. Il paese si ricava al momento della visita dai dati GeoIP locali. Dietro nginx/Cloudflare serve l’IP reale del visitatore (l’app usa già <code>X-Forwarded-For</code> / <code>CF-Connecting-IP</code> quando il proxy è locale). Le visite già registrate senza paese non si possono ricostruire.</p>
</section>

<div class="grid-2" style="margin-top:18px">
  <section class="card">
    <h2>Browser</h2>
    <?php $bars($report['browsers'] ?? [], static function (array $row): string {
        return UserAgent::browser((string) $row['key']);
    }, static function (array $row) use ($query, $filters): string {
        $key = (string) $row['key'];
        return $query(['browser' => ($filters['browser'] ?? '') === $key ? '' : $key]);
    }); ?>
  </section>
  <section class="card">
    <h2>Sistemi e dispositivi</h2>
    <?php $bars($report['systems'] ?? [], static function (array $row): string {
        return UserAgent::system((string) $row['key']);
    }, static fn (array $row): string => ''); ?>
    <div style="height:14px"></div>
    <?php $bars($report['devices'] ?? [], static function (array $row): string {
        return UserAgent::device((string) $row['key']);
    }, static function (array $row) use ($query, $filters): string {
        $key = (string) $row['key'];
        return $query(['dispositivo' => ($filters['device'] ?? '') === $key ? '' : $key]);
    }); ?>
  </section>
</div>

<section class="card" style="margin-top:18px">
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

<section class="card" style="margin-top:18px">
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

<section class="card" style="margin-top:18px">
  <h2>Visitatori</h2>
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
          <td><?= e(UserAgent::device((string) ($row['device'] ?? ''))) ?></td>
          <td><?= e((string) $host) ?></td>
          <td><?= e($ip !== '' ? $ip : '—') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</section>
