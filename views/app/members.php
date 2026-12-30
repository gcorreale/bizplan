<?php
use App\Models\CompanyAsset;
use App\Models\HouseholdPerson;

$initialsOf = static function (string $name): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [''];
    $first = mb_substr((string) $parts[0], 0, 1);
    $second = mb_substr((string) ($parts[1] ?? ''), 0, 1);
    $initials = strtoupper($first . $second);

    return $initials !== '' ? $initials : '?';
};
$tabRaw = (string) ($tab ?? 'componenti');
$tab = in_array($tabRaw, ['dati-fiscali', 'componenti', 'ruoli', 'documenti', 'turni', 'parametri', 'configurazione', 'dati'], true) ? $tabRaw : 'componenti';
$filters = is_array($filters ?? null) ? $filters : [];
$q = (string) ($filters['q'] ?? '');
$stato = (string) ($filters['stato'] ?? '');
$ruolo = (int) ($filters['ruolo'] ?? 0);
$perPage = (int) ($filters['per_page'] ?? 25);
$page = (int) ($filters['page'] ?? 1);
$totalRows = (int) ($totalRows ?? 0);
$totalPages = (int) ($totalPages ?? 1);
$people = is_array($people ?? null) ? $people : [];
$roles = is_array($roles ?? null) ? $roles : [];
$roleOptions = is_array($roleOptions ?? null) ? $roleOptions : [];
$shifts = is_array($shifts ?? null) ? $shifts : [];
$shiftGrid = is_array($shiftGrid ?? null) ? $shiftGrid : [];
$shiftWeek = is_array($shiftWeek ?? null) ? $shiftWeek : \App\Models\WorkShift::weekMeta(date('Y-m-d'));
$shiftMonth = (string) ($shiftMonth ?? substr((string) ($shiftWeek['start'] ?? date('Y-m-d')), 0, 7));
$shiftVista = in_array((string) ($shiftVista ?? 'griglia'), ['griglia', 'collega'], true)
    ? (string) $shiftVista
    : 'griglia';
$shiftColleagueId = (int) ($shiftColleagueId ?? 0);
$shiftColleague = is_array($shiftColleague ?? null) ? $shiftColleague : null;
$shiftColleagueDays = is_array($shiftColleagueDays ?? null) ? $shiftColleagueDays : [];
$shiftColleagueTitle = (string) ($shiftColleagueTitle ?? '');
$printUrl = (string) ($printUrl ?? '/app/azienda?stampa=1');
$isOwner = !empty($isOwner);
$canEditShifts = !empty($canEditShifts);
$hasFilters = $q !== '' || $stato !== '' || ($tab === 'componenti' && $ruolo > 0);
$weekStart = (string) ($shiftWeek['start'] ?? date('Y-m-d'));
$queryBase = static function (array $extra = []) use ($tab, $q, $stato, $ruolo, $perPage, $weekStart, $shiftVista, $shiftMonth, $shiftColleagueId): string {
    $params = array_filter([
        'tab' => $tab !== 'componenti' ? $tab : null,
        'q' => $q !== '' ? $q : null,
        'stato' => $stato !== '' ? $stato : null,
        'ruolo' => ($tab === 'componenti' && $ruolo > 0) ? $ruolo : null,
        'per_page' => $perPage !== 25 ? $perPage : null,
        'vista' => $tab === 'turni' && $shiftVista === 'collega' ? 'collega' : null,
        'mese' => $tab === 'turni' && $shiftVista === 'collega' ? $shiftMonth : null,
        'collega' => $tab === 'turni' && $shiftVista === 'collega' && $shiftColleagueId > 0 ? $shiftColleagueId : null,
        'settimana' => $tab === 'turni' && $shiftVista !== 'collega' ? $weekStart : null,
        ...$extra,
    ], static fn ($v) => $v !== null && $v !== '');

    return $params === [] ? '/app/azienda' : '/app/azienda?' . http_build_query($params);
};
$prevWeek = (new DateTimeImmutable($weekStart))->modify('-7 days')->format('Y-m-d');
$nextWeek = (new DateTimeImmutable($weekStart))->modify('+7 days')->format('Y-m-d');
$weekLabel = (new DateTimeImmutable((string) ($shiftWeek['start'] ?? $weekStart)))->format('d/m/Y')
    . ' – '
    . (new DateTimeImmutable((string) ($shiftWeek['end'] ?? $weekStart)))->format('d/m/Y');
$fmtHours = static function (float $hours): string {
    if ($hours <= 0) {
        return '—';
    }
    $h = (int) floor($hours);
    $m = (int) round(($hours - $h) * 60);
    if ($m === 60) {
        $h++;
        $m = 0;
    }

    return $m > 0 ? sprintf('%d:%02d', $h, $m) : (string) $h;
};
?>
<div class="stack">
  <nav class="data-io-tabs" role="tablist" aria-label="Sezioni azienda">
    <a class="data-io-tab<?= $tab === 'dati-fiscali' ? ' is-active' : '' ?>" href="/app/azienda?tab=dati-fiscali" role="tab" aria-selected="<?= $tab === 'dati-fiscali' ? 'true' : 'false' ?>">Dati fiscali</a>
    <a class="data-io-tab<?= $tab === 'componenti' ? ' is-active' : '' ?>" href="/app/azienda?tab=componenti" role="tab" aria-selected="<?= $tab === 'componenti' ? 'true' : 'false' ?>">Componenti</a>
    <a class="data-io-tab<?= $tab === 'ruoli' ? ' is-active' : '' ?>" href="/app/azienda?tab=ruoli" role="tab" aria-selected="<?= $tab === 'ruoli' ? 'true' : 'false' ?>">Ruoli</a>
    <?php if (company_can('documents', 'view')): ?>
      <a class="data-io-tab<?= $tab === 'documenti' ? ' is-active' : '' ?>" href="/app/documenti" role="tab" aria-selected="<?= $tab === 'documenti' ? 'true' : 'false' ?>">Documenti aziendali</a>
    <?php endif; ?>
    <?php if (company_can('shifts', 'view')): ?>
      <a class="data-io-tab<?= $tab === 'turni' ? ' is-active' : '' ?>" href="/app/azienda?tab=turni" role="tab" aria-selected="<?= $tab === 'turni' ? 'true' : 'false' ?>">Turni</a>
    <?php endif; ?>
    <a class="data-io-tab<?= $tab === 'parametri' ? ' is-active' : '' ?>" href="/app/azienda?tab=parametri" role="tab" aria-selected="<?= $tab === 'parametri' ? 'true' : 'false' ?>">Parametri</a>
    <a class="data-io-tab<?= $tab === 'configurazione' ? ' is-active' : '' ?>" href="/app/azienda?tab=configurazione" role="tab" aria-selected="<?= $tab === 'configurazione' ? 'true' : 'false' ?>">Configurazione</a>
    <a class="data-io-tab<?= $tab === 'dati' ? ' is-active' : '' ?>" href="/app/azienda?tab=dati" role="tab" aria-selected="<?= $tab === 'dati' ? 'true' : 'false' ?>">I miei dati</a>
  </nav>

  <?php if ($tab === 'dati-fiscali'): ?>
    <?php
      $fiscal = is_array($fiscal ?? null) ? $fiscal : [];
      $canEditFiscal = !empty($canEditFiscal);
      require __DIR__ . '/azienda-anagrafica-fiscale.php';
    ?>
  <?php elseif ($tab === 'configurazione'): ?>
    <?php require __DIR__ . '/azienda-configurazione.php'; ?>
  <?php elseif ($tab === 'parametri'): ?>
    <?php require __DIR__ . '/azienda-parametri.php'; ?>
  <?php elseif ($tab === 'dati'): ?>
    <?php
      $aziendaTab = $tab;
      $tab = (string) ($dataTab ?? 'esporta');
      require __DIR__ . '/data-portability.php';
      $tab = $aziendaTab;
    ?>
  <?php elseif ($tab === 'documenti'): ?>
    <?php
      $kind = CompanyAsset::KIND_DOCUMENT;
      $basePath = '/app/azienda?tab=documenti';
      $items = is_array($items ?? null) ? $items : [];
      $members = is_array($members ?? null) ? $members : [];
      $currentUserId = (int) ($currentUserId ?? 0);
      $canEditShared = !empty($canEditShared);
      require __DIR__ . '/assets.php';
    ?>
  <?php elseif ($tab === 'turni'): ?>
    <section class="card shifts-board">
      <div class="section-head">
        <div>
          <p class="eyebrow">Programmazione personale</p>
          <h2>Turni<?= $shiftVista === 'collega' ? '' : ' · ' . e($weekLabel) ?></h2>
          <p class="muted">
            <?= $shiftVista === 'collega'
              ? 'Vista mensile per collega: lun–ven, domeniche e festivi italiani; ore presenza e descrizione modificabili.'
              : 'Griglia settimanale per dipendente: inizio, fine e ore (come nello storico turni).' ?>
          </p>
        </div>
        <div class="row-actions board-vista-toggle" role="group" aria-label="Vista turni">
          <a class="btn btn-sm<?= $shiftVista === 'griglia' ? ' btn-primary' : ' btn-ghost' ?>"
             href="<?= e($queryBase(['vista' => null, 'mese' => null, 'collega' => null, 'settimana' => $weekStart, 'page' => null])) ?>">
            <?= icon('grid', 'btn-icon') ?> Griglia
          </a>
          <a class="btn btn-sm<?= $shiftVista === 'collega' ? ' btn-primary' : ' btn-ghost' ?>"
             href="<?= e($queryBase(['vista' => 'collega', 'mese' => $shiftMonth, 'collega' => $shiftColleagueId > 0 ? $shiftColleagueId : null, 'settimana' => null, 'page' => null])) ?>">
            <?= icon('user', 'btn-icon') ?> Per collega
          </a>
        </div>
      </div>

      <?php if ($people === []): ?>
        <p class="muted">Aggiungi prima i componenti attivi per pianificare i turni.</p>
      <?php elseif ($shiftVista === 'collega'):
        $prevMonth = (new DateTimeImmutable($shiftMonth . '-01'))->modify('-1 month')->format('Y-m');
        $nextMonth = (new DateTimeImmutable($shiftMonth . '-01'))->modify('+1 month')->format('Y-m');
      ?>
        <form id="shifts-colleague-filters" class="form filters shifts-colleague-filters" method="get" action="/app/azienda">
          <input type="hidden" name="tab" value="turni">
          <input type="hidden" name="vista" value="collega">
          <div class="shifts-colleague-toolbar">
            <div class="shifts-colleague-fields">
              <div class="field" style="margin:0">
                <label for="shifts-mese">Mese</label>
                <input id="shifts-mese" type="month" name="mese" value="<?= e($shiftMonth) ?>">
              </div>
              <div class="field shifts-colleague-collega" style="margin:0">
                <label for="shifts-collega">Collega</label>
                <select id="shifts-collega" name="collega">
                  <?php foreach ($people as $person): ?>
                    <option value="<?= (int) $person['id'] ?>" <?= $shiftColleagueId === (int) $person['id'] ? 'selected' : '' ?>>
                      <?= e(HouseholdPerson::displayName($person)) ?>
                      <?php if (trim((string) ($person['role_code'] ?? '')) !== ''): ?>
                        (<?= e((string) $person['role_code']) ?>)
                      <?php endif; ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
            <div class="shifts-colleague-actions">
              <button class="btn btn-ghost btn-sm" type="submit"><?= icon('search', 'btn-icon') ?> Mostra</button>
              <a class="btn btn-ghost btn-sm" href="<?= e($queryBase(['mese' => $prevMonth, 'page' => null])) ?>">← Prec</a>
              <a class="btn btn-ghost btn-sm" href="<?= e($queryBase(['mese' => date('Y-m'), 'page' => null])) ?>">Questo mese</a>
              <a class="btn btn-ghost btn-sm" href="<?= e($queryBase(['mese' => $nextMonth, 'page' => null])) ?>">Succ →</a>
              <a class="btn btn-ghost btn-sm" href="<?= e($printUrl) ?>" data-print-sheet data-print-form="#shifts-colleague-filters"><?= icon('print', 'btn-icon') ?> Stampa</a>
              <?php if ($canEditShifts): ?>
                <button class="btn btn-primary btn-sm" type="button" data-shift-open="new"><?= icon('plus', 'btn-icon') ?> Aggiungi</button>
              <?php endif; ?>
            </div>
          </div>
        </form>

        <div class="shifts-colleague-sheet">
          <h3 class="shifts-colleague-heading"><?= e($shiftColleagueTitle) ?></h3>
          <?php if ($shiftColleagueDays === []): ?>
            <p class="muted">Nessun giorno in questo mese.</p>
          <?php else: ?>
            <div class="shifts-colleague-wrap">
              <table class="shifts-colleague-table">
                <thead>
                  <tr>
                    <th>Data</th>
                    <th>Ore presenza</th>
                    <th>Descrizione</th>
                    <?php if ($canEditShifts): ?><th class="shifts-colleague-actions-col">Azioni</th><?php endif; ?>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($shiftColleagueDays as $day):
                    $absent = (float) ($day['hours'] ?? 0) <= 0;
                    $special = !empty($day['is_special']);
                    $holiday = trim((string) ($day['holiday_name'] ?? ''));
                    $shiftRow = is_array($day['shift'] ?? null) ? $day['shift'] : null;
                    $startVal = is_array($shiftRow) ? substr((string) ($shiftRow['start_time'] ?? ''), 0, 5) : '';
                    $endVal = is_array($shiftRow) ? substr((string) ($shiftRow['end_time'] ?? ''), 0, 5) : '';
                    $shiftId = is_array($shiftRow) ? (int) ($shiftRow['id'] ?? 0) : 0;
                    $rowClass = trim(($absent ? 'is-absent' : '') . ($special ? ' is-special' : ''));
                  ?>
                    <tr class="<?= e($rowClass) ?>"
                        <?php if ($canEditShifts): ?>
                          data-shift-edit
                          data-date="<?= e((string) ($day['date'] ?? '')) ?>"
                          data-start="<?= e($startVal) ?>"
                          data-end="<?= e($endVal) ?>"
                          data-label="<?= e((string) ($day['description'] ?? '')) ?>"
                          data-shift-id="<?= $shiftId ?>"
                          data-absent="<?= $absent ? '1' : '0' ?>"
                          tabindex="0"
                          role="button"
                          aria-label="Modifica turno <?= e((string) ($day['date_label'] ?? '')) ?>"
                        <?php endif; ?>>
                      <td class="shifts-colleague-date">
                        <strong><?= e((string) ($day['date_label'] ?? '')) ?></strong>
                        <span class="muted"><?= e((string) ($day['weekday'] ?? '')) ?></span>
                        <?php if ($holiday !== ''): ?>
                          <span class="shifts-day-badge is-holiday"><?= e($holiday) ?></span>
                        <?php elseif (!empty($day['is_sunday'])): ?>
                          <span class="shifts-day-badge is-sunday">Domenica</span>
                        <?php endif; ?>
                      </td>
                      <td class="shifts-colleague-hours<?= $absent ? ' is-absent' : '' ?>">
                        <?php if ($absent): ?>
                          <span class="shifts-absent-pill">ASSENTE</span>
                        <?php else: ?>
                          <?= e((string) ($day['hours_label'] ?? '')) ?>
                        <?php endif; ?>
                      </td>
                      <td class="shifts-colleague-desc"><?= e((string) ($day['description'] ?? '')) ?></td>
                      <?php if ($canEditShifts): ?>
                        <td class="shifts-colleague-actions-col">
                          <button class="btn btn-ghost btn-sm" type="button" data-shift-edit-btn><?= icon('pencil', 'btn-icon') ?> Modifica</button>
                        </td>
                      <?php endif; ?>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>

        <?php if ($canEditShifts): ?>
          <dialog class="shift-colleague-dialog" id="shift-colleague-dialog" aria-labelledby="shift-colleague-dialog-title">
            <form class="form" method="post" action="/app/azienda/turni" id="shift-colleague-form">
              <?= csrf_field() ?>
              <input type="hidden" name="return_vista" value="collega">
              <input type="hidden" name="return_mese" value="<?= e($shiftMonth) ?>">
              <input type="hidden" name="return_collega" value="<?= (int) $shiftColleagueId ?>">
              <input type="hidden" name="person_id" value="<?= (int) $shiftColleagueId ?>">
              <input type="hidden" name="color" value="#1F5C45">
              <div class="shift-colleague-dialog-head">
                <h3 id="shift-colleague-dialog-title">Modifica turno</h3>
                <button class="btn btn-ghost btn-sm" type="button" data-shift-close aria-label="Chiudi"><?= icon('close', 'btn-icon') ?></button>
              </div>
              <div class="shift-colleague-dialog-grid">
                <div class="field">
                  <label for="shift-dialog-date">Data</label>
                  <input id="shift-dialog-date" type="date" name="shift_date" required>
                </div>
                <div class="field">
                  <label class="check" for="shift-dialog-absent">
                    <input id="shift-dialog-absent" type="checkbox" name="absent" value="1">
                    ASSENTE
                  </label>
                  <p class="muted field-hint">Se attivo, cancella il turno del giorno.</p>
                </div>
                <div class="field" data-shift-time-fields>
                  <label for="shift-dialog-start">Inizio</label>
                  <input id="shift-dialog-start" type="time" name="start_time" value="09:00">
                </div>
                <div class="field" data-shift-time-fields>
                  <label for="shift-dialog-end">Fine</label>
                  <input id="shift-dialog-end" type="time" name="end_time" value="18:00">
                </div>
                <div class="field" style="grid-column:1 / -1">
                  <label for="shift-dialog-label">Descrizione</label>
                  <input id="shift-dialog-label" type="text" name="label" maxlength="160" placeholder="Luogo / attività">
                </div>
              </div>
              <div class="form-actions shift-colleague-dialog-actions">
                <button class="btn btn-primary" type="submit"><?= icon('check', 'btn-icon') ?> Salva</button>
                <button class="btn btn-ghost" type="button" data-shift-close>Annulla</button>
                <button class="btn btn-ghost" type="submit" name="absent" value="1" form="shift-colleague-form" data-shift-mark-absent><?= icon('trash', 'btn-icon') ?> Segna ASSENTE</button>
              </div>
            </form>
          </dialog>
        <?php endif; ?>
      <?php else: ?>
        <div class="shifts-grid-toolbar">
          <div class="shifts-grid-nav">
            <a class="btn btn-ghost btn-sm" href="<?= e($queryBase(['settimana' => $prevWeek, 'page' => null])) ?>">← Prec</a>
            <a class="btn btn-ghost btn-sm" href="<?= e($queryBase(['settimana' => \App\Models\WorkShift::mondayOf(date('Y-m-d')), 'page' => null])) ?>">Oggi</a>
            <a class="btn btn-ghost btn-sm" href="<?= e($queryBase(['settimana' => $nextWeek, 'page' => null])) ?>">Succ →</a>
          </div>
          <a class="btn btn-ghost btn-sm" href="<?= e($printUrl) ?>" data-print-sheet><?= icon('print', 'btn-icon') ?> Stampa</a>
        </div>
        <form class="form" method="post" action="/app/azienda/turni/settimana">
          <?= csrf_field() ?>
          <input type="hidden" name="week_start" value="<?= e($weekStart) ?>">
          <div class="shifts-week-wrap">
            <table class="shifts-week-table">
              <thead>
                <tr>
                  <th class="shifts-week-name" rowspan="2">Dipendente</th>
                  <?php foreach ($shiftWeek['labels'] as $i => $dayLabel):
                    $d = (string) ($shiftWeek['dates'][$i] ?? '');
                    $dayNum = $d !== '' ? (new DateTimeImmutable($d))->format('d/m') : '';
                  ?>
                    <th colspan="3"><?= e($dayLabel) ?><span class="muted"> · <?= e($dayNum) ?></span></th>
                  <?php endforeach; ?>
                  <th rowspan="2">Totali</th>
                </tr>
                <tr>
                  <?php for ($i = 0; $i < 7; $i++): ?>
                    <th>Inizio</th>
                    <th>Fine</th>
                    <th>Ore</th>
                  <?php endfor; ?>
                </tr>
              </thead>
              <tbody>
                <?php
                  $dayTotals = array_fill(0, 7, 0.0);
                  $grand = 0.0;
                ?>
                <?php foreach ($people as $person):
                  $pid = (int) $person['id'];
                  $rowTotal = 0.0;
                ?>
                  <tr>
                    <th scope="row" class="shifts-week-name"><?= e(HouseholdPerson::displayName($person)) ?></th>
                    <?php foreach ($shiftWeek['dates'] as $di => $date):
                      $cell = $shiftGrid[$pid][$date] ?? null;
                      $startVal = is_array($cell) ? substr((string) ($cell['start_time'] ?? ''), 0, 5) : '';
                      $endVal = is_array($cell) ? substr((string) ($cell['end_time'] ?? ''), 0, 5) : '';
                      $hrs = ($startVal !== '' && $endVal !== '') ? \App\Models\WorkShift::hoursBetween($startVal, $endVal) : 0.0;
                      $rowTotal += $hrs;
                      $dayTotals[$di] += $hrs;
                    ?>
                      <td>
                        <?php if ($canEditShifts): ?>
                          <input class="shifts-week-input" type="time" name="start[<?= $pid ?>][<?= e($date) ?>]" value="<?= e($startVal) ?>" aria-label="Inizio <?= e($date) ?>">
                        <?php else: ?>
                          <?= e($startVal !== '' ? $startVal : '—') ?>
                        <?php endif; ?>
                      </td>
                      <td>
                        <?php if ($canEditShifts): ?>
                          <input class="shifts-week-input" type="time" name="end[<?= $pid ?>][<?= e($date) ?>]" value="<?= e($endVal) ?>" aria-label="Fine <?= e($date) ?>">
                        <?php else: ?>
                          <?= e($endVal !== '' ? $endVal : '—') ?>
                        <?php endif; ?>
                      </td>
                      <td class="shifts-week-hours"><?= e($fmtHours($hrs)) ?></td>
                    <?php endforeach; ?>
                    <td class="shifts-week-hours"><strong><?= e($fmtHours($rowTotal)) ?></strong></td>
                  </tr>
                  <?php $grand += $rowTotal; ?>
                <?php endforeach; ?>
              </tbody>
              <tfoot>
                <tr>
                  <th scope="row">Ore totali</th>
                  <?php foreach ($dayTotals as $tot): ?>
                    <td colspan="2"></td>
                    <td class="shifts-week-hours"><strong><?= e($fmtHours($tot)) ?></strong></td>
                  <?php endforeach; ?>
                  <td class="shifts-week-hours"><strong><?= e($fmtHours($grand)) ?></strong></td>
                </tr>
              </tfoot>
            </table>
          </div>
          <?php if ($canEditShifts): ?>
            <div class="form-actions" style="margin-top:14px">
              <button class="btn btn-primary" type="submit"><?= icon('check', 'btn-icon') ?> Salva settimana</button>
            </div>
          <?php endif; ?>
        </form>
      <?php endif; ?>
    </section>
  <?php elseif ($tab === 'componenti' || $tab === 'ruoli'): ?>

  <?php if (!empty($incoming)): ?>
    <section class="card">
      <h2>Inviti ricevuti</h2>
      <div class="family-list">
        <?php foreach ($incoming as $invite): ?>
          <article class="family-card is-invite">
            <span class="avatar" aria-hidden="true"><?= e($initialsOf((string) ($invite['inviter_name'] ?? 'F'))) ?></span>
            <div class="family-main">
              <div class="family-title">
                <strong><?= e($invite['inviter_name'] ?? 'Un collega') ?></strong>
                <span class="family-role is-owner">Invito</span>
              </div>
              <p class="muted">Vuole condividere con te calendario, spese e budget. Scade il <?= e((string) $invite['expires_at']) ?>.</p>
            </div>
            <div class="family-actions">
              <form method="post" action="/app/azienda/invito/accetta">
                <?= csrf_field() ?>
                <input type="hidden" name="invite_id" value="<?= (int) $invite['id'] ?>">
                <button class="btn btn-primary btn-sm" type="submit"><?= icon('check', 'btn-icon') ?> Accetta</button>
              </form>
              <form method="post" action="/app/azienda/invito/rifiuta">
                <?= csrf_field() ?>
                <input type="hidden" name="invite_id" value="<?= (int) $invite['id'] ?>">
                <button class="btn btn-ghost btn-sm" type="submit"><?= icon('close', 'btn-icon') ?> Rifiuta</button>
              </form>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>

  <section class="card">
    <form id="azienda-filters" class="form filters" method="get" action="/app/azienda">
      <input type="hidden" name="tab" value="<?= e($tab) ?>">
      <div class="deadline-search-row">
        <div class="field" style="margin:0;flex:1;min-width:160px">
          <label for="azienda-q">Cerca</label>
          <input id="azienda-q" type="search" name="q" value="<?= e($q) ?>" placeholder="<?= $tab === 'ruoli' ? 'Nome ruolo…' : 'Nome, email, città…' ?>">
        </div>
        <div class="field" style="margin:0">
          <label for="azienda-stato">Stato</label>
          <select id="azienda-stato" name="stato">
            <option value="" <?= $stato === '' ? 'selected' : '' ?>>Tutti</option>
            <option value="attivi" <?= $stato === 'attivi' ? 'selected' : '' ?>>Attivi</option>
            <option value="disattivi" <?= $stato === 'disattivi' ? 'selected' : '' ?>>Disattivi</option>
          </select>
        </div>
        <?php if ($tab === 'componenti'): ?>
          <div class="field" style="margin:0">
            <label for="azienda-ruolo">Ruolo</label>
            <select id="azienda-ruolo" name="ruolo">
              <option value="0">Tutti</option>
              <?php foreach ($roleOptions as $opt): ?>
                <option value="<?= (int) $opt['id'] ?>" <?= $ruolo === (int) $opt['id'] ? 'selected' : '' ?>><?= e((string) $opt['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>
        <div class="field" style="margin:0">
          <label for="azienda-per-page">Per pagina</label>
          <select id="azienda-per-page" name="per_page">
            <?php foreach (per_page_choices() as $n): ?>
              <option value="<?= $n ?>" <?= $perPage === $n ? 'selected' : '' ?>><?= e(per_page_label($n)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="deadline-search-actions">
          <button class="btn btn-primary btn-sm" type="submit"><?= icon('search', 'btn-icon') ?> Filtra</button>
          <a class="btn btn-ghost btn-sm" href="<?= e($printUrl) ?>" data-print-sheet data-print-form="#azienda-filters"><?= icon('print', 'btn-icon') ?> Stampa elenco</a>
          <?php if ($hasFilters): ?>
            <a class="btn btn-ghost btn-sm" href="/app/azienda?tab=<?= e($tab) ?>">Azzera</a>
          <?php endif; ?>
        </div>
      </div>
    </form>
  </section>

  <?php if ($tab === 'componenti'): ?>
    <section class="card" role="tabpanel" aria-label="Componenti">
      <div class="section-head">
        <div class="family-heading">
          <h2>Componenti</h2>
          <span class="family-count"><?= (int) $totalRows ?></span>
        </div>
        <?php if ($isOwner): ?>
          <div class="row-actions">
            <a class="btn btn-primary" href="/app/azienda/nuovo"><?= icon('plus', 'btn-icon') ?> Aggiungi</a>
            <a class="btn btn-ghost" href="/app/azienda/invita"><?= icon('mail', 'btn-icon') ?> Invita utente</a>
          </div>
        <?php endif; ?>
      </div>
      <p class="muted">
        Anagrafica aziendale con ruolo, stato e documenti. Con «Aggiungi in Rubrica» la scheda compare anche nei contatti.
        <?php if ($totalRows > 0 && $totalPages > 1): ?> · pagina <?= $page ?>/<?= $totalPages ?><?php endif; ?>
      </p>

      <?php if ($people === []): ?>
        <p class="muted">Nessun componente con questi filtri.</p>
      <?php else: ?>
        <div class="family-list">
          <?php foreach ($people as $person):
            $name = HouseholdPerson::displayName($person);
            $isMe = (int) ($person['user_id'] ?? 0) === (int) ($authUser['id'] ?? 0);
            $isReferente = ($person['membership_role'] ?? '') === 'owner';
            $hasAccess = (int) ($person['user_id'] ?? 0) > 0 && trim((string) ($person['membership_role'] ?? '')) !== '';
            $active = (int) ($person['is_active'] ?? 1) === 1;
            $roleLabel = $isReferente
              ? 'Referente'
              : (string) (($person['role_name'] ?? '') !== '' ? $person['role_name'] : '—');
          ?>
            <?php $photoUrl = HouseholdPerson::photoUrl($person); ?>
            <article class="family-card<?= $isMe ? ' is-me' : '' ?><?= $isReferente ? ' is-owner' : '' ?><?= !$active ? ' is-pending' : '' ?>">
              <?php if ($photoUrl !== ''): ?>
                <img class="avatar avatar-img" src="<?= e($photoUrl) ?>" alt="" width="48" height="48">
              <?php else: ?>
                <span class="avatar" aria-hidden="true"><?= e($initialsOf($name)) ?></span>
              <?php endif; ?>
              <div class="family-main">
                <div class="family-title">
                  <strong><?= e($name) ?></strong>
                  <?php if ($isMe): ?><span class="family-you">Tu</span><?php endif; ?>
                  <span class="family-role<?= $isReferente ? ' is-owner' : '' ?>"><?= e($roleLabel) ?></span>
                  <?php if (!$active): ?><span class="family-role">Disattivo</span><?php endif; ?>
                  <?php if ($hasAccess): ?><span class="family-role">Accesso</span><?php endif; ?>
                </div>
                <p class="muted">
                  <?php if (trim((string) ($person['email'] ?? '')) !== ''): ?><?= e((string) $person['email']) ?><?php endif; ?>
                  <?php if (trim((string) ($person['phone'] ?? '')) !== ''): ?>
                    <?= trim((string) ($person['email'] ?? '')) !== '' ? ' · ' : '' ?><?= e((string) $person['phone']) ?>
                  <?php endif; ?>
                  <?php if (trim((string) ($person['city'] ?? '')) !== ''): ?>
                    <?= (trim((string) ($person['email'] ?? '')) !== '' || trim((string) ($person['phone'] ?? '')) !== '') ? ' · ' : '' ?><?= e((string) $person['city']) ?>
                  <?php endif; ?>
                </p>
              </div>
              <div class="family-actions list-row-actions">
                <a class="btn btn-ghost btn-sm btn-icon-only" href="/app/azienda/componenti/<?= (int) $person['id'] ?>/modifica" title="Modifica" aria-label="Modifica"><?= icon('pencil', 'btn-icon') ?></a>
                <?php if ($isOwner): ?>
                  <?php if ($hasAccess): ?>
                    <a class="btn btn-ghost btn-sm btn-icon-only" href="/app/azienda/componenti/<?= (int) $person['id'] ?>/password" title="Reset password" aria-label="Reset password"><?= icon('shield', 'btn-icon') ?></a>
                  <?php endif; ?>
                  <?php if ($active): ?>
                    <form class="family-action" method="post" action="/app/azienda/componenti/<?= (int) $person['id'] ?>/disattiva" data-confirm="Disattivare questo componente?">
                      <?= csrf_field() ?><button class="btn btn-ghost btn-sm btn-icon-only" type="submit" title="Disattiva" aria-label="Disattiva"><?= icon('close', 'btn-icon') ?></button>
                    </form>
                  <?php else: ?>
                    <form class="family-action" method="post" action="/app/azienda/componenti/<?= (int) $person['id'] ?>/attiva">
                      <?= csrf_field() ?><button class="btn btn-ghost btn-sm btn-icon-only" type="submit" title="Attiva" aria-label="Attiva"><?= icon('check', 'btn-icon') ?></button>
                    </form>
                  <?php endif; ?>
                <?php endif; ?>
                <?php if ((int) ($person['contact_id'] ?? 0) > 0): ?>
                  <a class="btn btn-ghost btn-sm btn-icon-only" href="/app/rubrica/<?= (int) $person['contact_id'] ?>" title="Rubrica" aria-label="Rubrica"><?= icon('book', 'btn-icon') ?></a>
                <?php endif; ?>
                <?php if ($hasAccess): ?>
                  <?php if ($isMe): ?>
                    <form class="family-action" method="post" action="/app/azienda/<?= (int) $person['user_id'] ?>/elimina" data-confirm="Uscire dall'azienda condivisa?">
                      <?= csrf_field() ?><button class="btn btn-ghost btn-sm btn-icon-only" type="submit" title="Esci" aria-label="Esci"><?= icon('logout', 'btn-icon') ?></button>
                    </form>
                  <?php elseif ($isOwner): ?>
                    <form class="family-action" method="post" action="/app/azienda/<?= (int) $person['user_id'] ?>/elimina" data-confirm="Interrompere la condivisione con questo utente?">
                      <?= csrf_field() ?><button class="btn btn-ghost btn-sm btn-icon-only" type="submit" title="Rimuovi accesso" aria-label="Rimuovi accesso"><?= icon('trash', 'btn-icon') ?></button>
                    </form>
                  <?php endif; ?>
                <?php elseif ($isOwner && (int) ($person['user_id'] ?? 0) > 0): ?>
                    <form class="family-action" method="post" action="/app/azienda/<?= (int) $person['user_id'] ?>/elimina" data-confirm="Scollegare l'account da questa scheda?">
                      <?= csrf_field() ?><button class="btn btn-ghost btn-sm btn-icon-only" type="submit" title="Scollega accesso" aria-label="Scollega accesso"><?= icon('trash', 'btn-icon') ?></button>
                    </form>
                <?php endif; ?>
                <?php if ($isOwner && !$isMe && !$isReferente): ?>
                  <form class="family-action" method="post" action="/app/azienda/componenti/<?= (int) $person['id'] ?>/elimina" data-confirm="Rimuovere questo componente dall'azienda? La scheda verrà eliminata; un eventuale account resta autonomo.">
                    <?= csrf_field() ?><button class="btn btn-ghost btn-sm btn-icon-only" type="submit" title="Elimina" aria-label="Elimina"><?= icon('trash', 'btn-icon') ?></button>
                  </form>
                <?php endif; ?>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php if ($totalPages > 1): ?>
        <nav class="deadline-pager" aria-label="Paginazione">
          <?php if ($page > 1): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e($queryBase(['page' => $page - 1])) ?>">← Prec</a>
          <?php endif; ?>
          <span class="muted">Pagina <?= $page ?> di <?= $totalPages ?></span>
          <?php if ($page < $totalPages): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e($queryBase(['page' => $page + 1])) ?>">Succ →</a>
          <?php endif; ?>
        </nav>
      <?php endif; ?>

      <?php if ($isOwner && !empty($outgoing)): ?>
        <h2 class="family-subhead">Inviti in attesa</h2>
        <div class="family-list">
          <?php foreach ($outgoing as $invite): ?>
            <article class="family-card is-pending">
              <span class="avatar" aria-hidden="true"><?= e($initialsOf((string) $invite['email'])) ?></span>
              <div class="family-main">
                <div class="family-title">
                  <strong><?= e($invite['email']) ?></strong>
                  <span class="family-role">In attesa</span>
                </div>
                <p class="muted">Scade il <?= e((string) $invite['expires_at']) ?></p>
              </div>
              <form class="family-action" method="post" action="/app/azienda/inviti/<?= (int) $invite['id'] ?>/annulla">
                <?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit"><?= icon('close', 'btn-icon') ?> Annulla</button>
              </form>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  <?php else: ?>
    <section class="card" role="tabpanel" aria-label="Ruoli">
      <div class="section-head">
        <div class="family-heading">
          <h2>Ruoli</h2>
          <span class="family-count"><?= (int) $totalRows ?></span>
        </div>
        <?php if ($isOwner): ?>
          <a class="btn btn-primary" href="/app/azienda/ruoli/nuovo"><?= icon('plus', 'btn-icon') ?> Nuovo ruolo</a>
        <?php endif; ?>
      </div>
      <p class="muted">Definisci i ruoli assegnabili ai componenti.<?= $totalPages > 1 ? ' · pagina ' . $page . '/' . $totalPages : '' ?></p>

      <?php if ($roles === []): ?>
        <p class="muted">Nessun ruolo con questi filtri.</p>
      <?php else: ?>
        <div class="table-wrap">
          <table class="table">
            <thead>
              <tr>
                <th>Nome</th>
                <th>Codice</th>
                <th>Stato</th>
                <th>Descrizione</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($roles as $role): ?>
                <tr>
                  <td><strong><?= e((string) $role['name']) ?></strong></td>
                  <td><code><?= e((string) $role['code']) ?></code></td>
                  <td><?= (int) ($role['is_active'] ?? 0) === 1 ? 'Attivo' : 'Disattivo' ?></td>
                  <td class="muted"><?= e((string) ($role['description'] ?? '')) ?></td>
                  <td class="row-actions list-row-actions">
                    <a class="btn btn-ghost btn-sm btn-icon-only" href="/app/azienda/ruoli/<?= (int) $role['id'] ?>/modifica" title="Modifica" aria-label="Modifica"><?= icon('pencil', 'btn-icon') ?></a>
                    <?php if ($isOwner): ?>
                      <form method="post" action="/app/azienda/ruoli/<?= (int) $role['id'] ?>/elimina" data-confirm="Eliminare questo ruolo?">
                        <?= csrf_field() ?>
                        <button class="btn btn-ghost btn-sm btn-icon-only" type="submit" title="Elimina" aria-label="Elimina"><?= icon('trash', 'btn-icon') ?></button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>

      <?php if ($totalPages > 1): ?>
        <nav class="deadline-pager" aria-label="Paginazione">
          <?php if ($page > 1): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e($queryBase(['page' => $page - 1])) ?>">← Prec</a>
          <?php endif; ?>
          <span class="muted">Pagina <?= $page ?> di <?= $totalPages ?></span>
          <?php if ($page < $totalPages): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e($queryBase(['page' => $page + 1])) ?>">Succ →</a>
          <?php endif; ?>
        </nav>
      <?php endif; ?>
    </section>
  <?php endif; ?>
  <?php endif; ?>
</div>
