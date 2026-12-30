<?php
$monthPrefix = sprintf('%04d-%02d-', (int) $year, (int) $month);
$byDay = [];
foreach ($events as $event) {
    $calOn = event_occurrence_day($event);
    if ($calOn === '' || !str_starts_with($calOn, $monthPrefix)) {
        continue;
    }
    $day = (int) date('j', strtotime($calOn) ?: time());
    $event['_kind'] = 'event';
    $byDay[$day][] = $event;
}
$deadlines = $deadlines ?? [];
$deadlinesByDay = [];
foreach ($deadlines as $deadline) {
    $calOn = deadline_occurrence_day($deadline);
    if ($calOn === '' || !str_starts_with($calOn, $monthPrefix)) {
        continue;
    }
    $day = (int) date('j', strtotime($calOn) ?: time());
    $deadline['_kind'] = 'deadline';
    $deadlinesByDay[$day][] = $deadline;
    $byDay[$day][] = $deadline;
}
$todayIso = date('Y-m-d');
$soonIso = (new DateTimeImmutable($todayIso))->modify('+7 days')->format('Y-m-d');
$deadlineTone = static function (string $due) use ($todayIso, $soonIso): string {
    if ($due < $todayIso) {
        return 'past';
    }
    if ($due === $todayIso) {
        return 'today';
    }
    if ($due <= $soonIso) {
        return 'soon';
    }

    return 'ok';
};
$week = ['Lun', 'Mar', 'Mer', 'Gio', 'Ven', 'Sab', 'Dom'];
$monthNames = [1 => 'gennaio', 2 => 'febbraio', 3 => 'marzo', 4 => 'aprile', 5 => 'maggio', 6 => 'giugno', 7 => 'luglio', 8 => 'agosto', 9 => 'settembre', 10 => 'ottobre', 11 => 'novembre', 12 => 'dicembre'];
$monthLabel = ($monthNames[(int) $month] ?? '') . ' ' . (int) $year;
$isCurrentMonth = (int) $year === (int) date('Y') && (int) $month === (int) date('n');
$todayDay = $isCurrentMonth ? (int) date('j') : 0;
$selectedDay = (int) ($selectedDay ?? 0);
$chi = $chi ?? 'famiglia';
$tipo = (string) ($tipo ?? 'tutti');
$stato = (string) ($stato ?? 'attivi');
if (!in_array($stato, ['attivi', 'disattivati', 'tutti'], true)) {
    $stato = 'attivi';
}
$vista = (string) ($vista ?? 'griglia');
if (!in_array($vista, ['griglia', 'elenco', 'settimanale'], true)) {
    $vista = 'griglia';
}
$costCenterFilter = (string) ($costCenterFilter ?? '');
$costCenterOptions = is_array($costCenterOptions ?? null) ? $costCenterOptions : [];
$q = trim((string) ($q ?? ''));
$dateFrom = (string) ($dateFrom ?? '');
$dateTo = (string) ($dateTo ?? '');
$periodo = (string) ($periodo ?? '') === 'tutti' ? 'tutti' : '';
$allPeriods = $periodo === 'tutti';
if ($allPeriods) {
    $selectedDay = 0;
}
$showList = $vista === 'elenco' || $allPeriods;
$perPage = (int) ($perPage ?? 25);
$page = max(1, (int) ($page ?? 1));
$scopeLabel = $scopeLabel ?? 'Solo i tuoi appuntamenti';
$currentUserId = (int) ($currentUserId ?? 0);
$shared = $shared ?? [];
$weekStart = (string) ($weekStart ?? '');
$weekEnd = (string) ($weekEnd ?? '');
$weekDates = $weekDates ?? [];
if ($vista === 'settimanale') {
    if ($weekStart === '' || $weekDates === []) {
        $anchor = $selectedDay > 0
            ? sprintf('%04d-%02d-%02d', (int) $year, (int) $month, $selectedDay)
            : (($isCurrentMonth) ? $todayIso : sprintf('%04d-%02d-01', (int) $year, (int) $month));
        [$weekStart, $weekEnd] = week_containing($anchor);
        $weekStart = week_monday($weekStart);
        $base = new DateTimeImmutable($weekStart);
        $weekDates = [];
        for ($i = 0; $i < 7; $i++) {
            $weekDates[] = $base->modify('+' . $i . ' days')->format('Y-m-d');
        }
        $weekEnd = $weekDates[6] ?? $weekEnd;
    }
}
$monthQuery = static function (int $y, int $m, int $day = 0, array $extra = []) use ($chi, $tipo, $stato, $vista, $perPage, $q, $dateFrom, $dateTo, $weekStart, $costCenterFilter, $periodo): string {
    $effectiveChi = array_key_exists('chi', $extra) ? (string) $extra['chi'] : (string) $chi;
    $effectiveTipo = array_key_exists('tipo', $extra) ? (string) $extra['tipo'] : $tipo;
    $effectiveStato = array_key_exists('stato', $extra) ? (string) $extra['stato'] : $stato;
    $effectiveVista = array_key_exists('vista', $extra) ? (string) $extra['vista'] : $vista;
    $effectiveQ = array_key_exists('q', $extra) ? trim((string) $extra['q']) : $q;
    $effectiveFrom = array_key_exists('dal', $extra) ? trim((string) $extra['dal']) : $dateFrom;
    $effectiveTo = array_key_exists('al', $extra) ? trim((string) $extra['al']) : $dateTo;
    $effectiveCost = array_key_exists('centro_costo', $extra) ? trim((string) $extra['centro_costo']) : $costCenterFilter;
    $effectivePerPage = array_key_exists('per_page', $extra) ? (int) $extra['per_page'] : $perPage;
    $effectiveWeek = array_key_exists('settimana', $extra) ? trim((string) $extra['settimana']) : $weekStart;
    $effectivePeriodo = array_key_exists('periodo', $extra) ? trim((string) $extra['periodo']) : $periodo;

    $query = ['year' => $y, 'month' => $m, 'chi' => $effectiveChi !== '' ? $effectiveChi : 'io'];
    if ($effectiveTipo !== '' && $effectiveTipo !== 'tutti') {
        $query['tipo'] = $effectiveTipo;
    }
    if ($effectiveStato !== '' && $effectiveStato !== 'attivi') {
        $query['stato'] = $effectiveStato;
    }
    if ($effectiveVista !== '' && $effectiveVista !== 'griglia') {
        $query['vista'] = $effectiveVista;
    }
    if ($effectiveQ !== '') {
        $query['q'] = $effectiveQ;
    }
    if ($effectiveFrom !== '') {
        $query['dal'] = $effectiveFrom;
    }
    if ($effectiveTo !== '') {
        $query['al'] = $effectiveTo;
    }
    if ($effectiveCost !== '') {
        $query['centro_costo'] = $effectiveCost;
    }
    if ($effectivePeriodo === 'tutti') {
        $query['periodo'] = 'tutti';
    }
    if (($effectiveVista === 'elenco' || $effectivePeriodo === 'tutti') && $effectivePerPage !== 25) {
        $query['per_page'] = (string) $effectivePerPage;
    }
    if ($effectiveVista === 'settimanale') {
        $weekAnchor = $effectiveWeek !== '' ? $effectiveWeek : sprintf('%04d-%02d-%02d', $y, $m, max(1, $day));
        $query['settimana'] = week_monday($weekAnchor);
        $query['year'] = (int) substr($query['settimana'], 0, 4);
        $query['month'] = (int) substr($query['settimana'], 5, 2);
    }
    if ($day > 0) {
        $query['day'] = $day;
    }
    foreach ($extra as $key => $value) {
        if (in_array($key, ['chi', 'tipo', 'stato', 'vista', 'q', 'dal', 'al', 'centro_costo', 'per_page', 'settimana', 'periodo'], true)) {
            continue;
        }
        if ($value !== null && $value !== '') {
            $query[$key] = $value;
        }
    }

    return '/app/avvenimenti?' . http_build_query($query);
};
$prevMonth = (int) $month - 1;
$prevYear = (int) $year;
if ($prevMonth < 1) {
    $prevMonth = 12;
    $prevYear--;
}
$nextMonth = (int) $month + 1;
$nextYear = (int) $year;
if ($nextMonth > 12) {
    $nextMonth = 1;
    $nextYear++;
}
$prevWeekStart = $weekStart !== '' ? (new DateTimeImmutable($weekStart))->modify('-7 days')->format('Y-m-d') : '';
$nextWeekStart = $weekStart !== '' ? (new DateTimeImmutable($weekStart))->modify('+7 days')->format('Y-m-d') : '';
$todayWeekStart = week_monday($todayIso);
$weekHeading = '';
if ($vista === 'settimanale' && $weekDates !== []) {
    $first = $weekDates[0];
    $last = $weekDates[6] ?? $first;
    $fy = (int) substr($first, 0, 4);
    $fm = (int) substr($first, 5, 2);
    $fd = (int) substr($first, 8, 2);
    $ly = (int) substr($last, 0, 4);
    $lm = (int) substr($last, 5, 2);
    $ld = (int) substr($last, 8, 2);
    if ($fy === $ly && $fm === $lm) {
        $weekHeading = $fd . '–' . $ld . ' ' . ($monthNames[$fm] ?? '') . ' ' . $fy;
    } elseif ($fy === $ly) {
        $weekHeading = $fd . ' ' . substr($monthNames[$fm] ?? '', 0, 3)
            . ' – ' . $ld . ' ' . ($monthNames[$lm] ?? '') . ' ' . $fy;
    } else {
        $weekHeading = $fd . ' ' . substr($monthNames[$fm] ?? '', 0, 3) . ' ' . $fy
            . ' – ' . $ld . ' ' . substr($monthNames[$lm] ?? '', 0, 3) . ' ' . $ly;
    }
}
$headingLabel = $allPeriods
    ? 'tutti i periodi'
    : ($vista === 'settimanale' && $weekHeading !== '' ? $weekHeading : $monthLabel);
$listItems = [];
foreach ($events as $event) {
    $event['_kind'] = 'event';
    $listItems[] = $event;
}
foreach ($deadlines as $deadline) {
    $deadline['_kind'] = 'deadline';
    $listItems[] = $deadline;
}
usort($listItems, static function (array $a, array $b): int {
    $aKey = ($a['_kind'] ?? '') === 'deadline'
        ? (deadline_occurrence_day($a) . ' 00:00:00')
        : (event_occurrence_day($a) . ' ' . substr((string) ($a['start_at'] ?? '00:00:00'), 11));
    $bKey = ($b['_kind'] ?? '') === 'deadline'
        ? (deadline_occurrence_day($b) . ' 00:00:00')
        : (event_occurrence_day($b) . ' ' . substr((string) ($b['start_at'] ?? '00:00:00'), 11));
    $cmp = strcmp($aKey, $bKey);
    if ($cmp !== 0) {
        return $cmp;
    }

    return ((int) ($a['id'] ?? 0)) <=> ((int) ($b['id'] ?? 0));
});
$listTotalRows = count($listItems);
if ($showList) {
    [$pagedListItems, $page, $listTotalPages, $listTotalRows] = paginate_slice($listItems, $page, $perPage);
} else {
    $pagedListItems = $listItems;
    $listTotalPages = 1;
}
$listQueryBase = array_filter([
    'year' => (string) (int) $year,
    'month' => (string) (int) $month,
    'chi' => (string) $chi,
    'tipo' => $tipo !== 'tutti' ? $tipo : null,
    'stato' => $stato !== 'attivi' ? $stato : null,
    'centro_costo' => $costCenterFilter !== '' ? $costCenterFilter : null,
    'q' => $q !== '' ? $q : null,
    'dal' => $dateFrom !== '' ? $dateFrom : null,
    'al' => $dateTo !== '' ? $dateTo : null,
    'vista' => $vista !== 'griglia' ? $vista : null,
    'periodo' => $allPeriods ? 'tutti' : null,
    'per_page' => $perPage !== 25 ? (string) $perPage : null,
], static fn ($v) => $v !== null && $v !== '');
$listPageHref = static function (int $target) use ($listQueryBase): string {
    $query = $listQueryBase;
    if ($target > 1) {
        $query['page'] = (string) $target;
    }

    return '/app/avvenimenti?' . http_build_query($query);
};
$hasSearchFilters = $chi !== 'famiglia' || $tipo !== 'tutti' || $stato !== 'attivi' || $costCenterFilter !== '' || $q !== '' || $dateFrom !== '' || $dateTo !== '';
$printUrl = (string) ($printUrl ?? '/app/avvenimenti?stampa=1');
$listUrl = $listPageHref($page);
$actorId = (int) ($authUser['id'] ?? $currentUserId);
$listManageCount = 0;
if ($showList) {
    foreach ($pagedListItems as $listRow) {
        $rowIsDeadline = ($listRow['_kind'] ?? '') === 'deadline';
        $rowManage = $rowIsDeadline
            ? company_can_manage($listRow, 'deadlines', $actorId)
            : company_can_manage($listRow, 'events', $actorId);
        if ($rowManage) {
            $listManageCount++;
        }
    }
}
?>
<section class="card calendar-toolbar" data-cal-page data-cal-vista="<?= e($vista) ?>"<?= $weekStart !== '' ? ' data-cal-week="' . e($weekStart) . '"' : '' ?>>
  <div class="section-head">
    <h2><?= e(ucfirst($headingLabel)) ?></h2>
    <button class="btn btn-primary" type="button" data-new-event><?= icon('plus', 'btn-icon') ?> Nuovo evento</button>
  </div>
  <form id="cal-filters" class="filters cal-filters" method="get" action="/app/avvenimenti">
    <input type="hidden" name="year" value="<?= (int) $year ?>">
    <input type="hidden" name="month" value="<?= (int) $month ?>">
    <input type="hidden" name="vista" value="<?= e($vista) ?>">
    <?php if ($vista === 'settimanale' && $weekStart !== ''): ?>
      <input type="hidden" name="settimana" value="<?= e($weekStart) ?>">
    <?php endif; ?>
    <?php if ($selectedDay > 0): ?>
      <input type="hidden" name="day" value="<?= (int) $selectedDay ?>">
    <?php endif; ?>
    <?php if ($showList && $perPage !== 25): ?>
      <input type="hidden" name="per_page" value="<?= (int) $perPage ?>">
    <?php endif; ?>
    <?php if ($allPeriods): ?>
      <input type="hidden" name="periodo" value="tutti">
    <?php endif; ?>
    <div class="deadline-search-layout cal-filters-layout">
      <div class="deadline-search-row cal-filters-row">
        <div class="field" style="margin:0">
          <label for="cal-chi">Chi</label>
          <select id="cal-chi" name="chi">
            <option value="io" <?= $chi === 'io' ? 'selected' : '' ?>>Solo io</option>
            <option value="famiglia" <?= $chi === 'famiglia' ? 'selected' : '' ?>>Tutta l'azienda</option>
            <option value="altri" <?= $chi === 'altri' ? 'selected' : '' ?>>Tutti tranne me</option>
            <?php foreach ($shared as $person):
              if ((int) $person['id'] === $currentUserId) {
                  continue;
              }
            ?>
              <option value="<?= (int) $person['id'] ?>" <?= $chi === (string) $person['id'] ? 'selected' : '' ?>><?= e($person['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field" style="margin:0">
          <label for="cal-tipo">Tipo</label>
          <select id="cal-tipo" name="tipo">
            <option value="tutti" <?= $tipo === 'tutti' ? 'selected' : '' ?>>Eventi e scadenze</option>
            <option value="eventi" <?= $tipo === 'eventi' ? 'selected' : '' ?>>Solo eventi</option>
            <option value="scadenze" <?= $tipo === 'scadenze' ? 'selected' : '' ?>>Solo scadenze</option>
          </select>
        </div>
        <div class="field" style="margin:0">
          <label for="cal-stato">Stato eventi</label>
          <select id="cal-stato" name="stato">
            <option value="attivi" <?= $stato === 'attivi' ? 'selected' : '' ?>>Attivi</option>
            <option value="disattivati" <?= $stato === 'disattivati' ? 'selected' : '' ?>>Disattivati</option>
            <option value="tutti" <?= $stato === 'tutti' ? 'selected' : '' ?>>Attivi e disattivati</option>
          </select>
        </div>
        <div class="field" style="margin:0">
          <label for="cal-centro-costo">Centro di costo</label>
          <select id="cal-centro-costo" name="centro_costo">
            <option value="">Tutti</option>
            <?php foreach ($costCenterOptions as $option): ?>
              <option value="<?= e((string) $option) ?>" <?= $costCenterFilter === (string) $option ? 'selected' : '' ?>><?= e((string) $option) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field" style="margin:0">
          <label for="cal-dal">Dal</label>
          <input id="cal-dal" type="date" name="dal" value="<?= e($dateFrom) ?>">
        </div>
        <div class="field" style="margin:0">
          <label for="cal-al">Al</label>
          <input id="cal-al" type="date" name="al" value="<?= e($dateTo) ?>">
        </div>
      </div>
      <div class="cal-filters-toolbar">
        <div class="field cal-filter-search" style="margin:0">
          <label for="cal-q">Cerca</label>
          <input id="cal-q" type="search" name="q" value="<?= e($q) ?>" placeholder="Titolo, luogo, destinatario, URL..." autocomplete="off">
        </div>
        <div class="deadline-search-actions cal-filter-actions">
          <button class="btn btn-primary btn-sm" type="submit"><?= icon('search', 'btn-icon') ?> Filtra</button>
          <a class="btn btn-ghost btn-sm" href="<?= e($printUrl) ?>" data-print-sheet data-print-form="#cal-filters"><?= icon('print', 'btn-icon') ?> Stampa</a>
          <?php if ($hasSearchFilters): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e($monthQuery((int) $year, (int) $month, 0, ['chi' => 'famiglia', 'tipo' => 'tutti', 'stato' => 'attivi', 'centro_costo' => '', 'q' => '', 'dal' => '', 'al' => '', 'periodo' => $allPeriods ? 'tutti' : ''])) ?>">Azzera</a>
          <?php endif; ?>
        </div>
      </div>
      <div class="cal-filter-period" role="group" aria-label="Periodo">
        <a class="btn btn-sm<?= !$allPeriods && $isCurrentMonth ? ' btn-primary' : ' btn-ghost' ?>" href="<?= e($monthQuery((int) date('Y'), (int) date('n'), 0, ['periodo' => '', 'settimana' => ''])) ?>">Mese corrente</a>
        <a class="btn btn-ghost btn-sm" href="<?= e($monthQuery($prevYear, $prevMonth, 0, ['periodo' => '', 'settimana' => ''])) ?>">Mese precedente</a>
        <a class="btn btn-ghost btn-sm" href="<?= e($monthQuery($nextYear, $nextMonth, 0, ['periodo' => '', 'settimana' => ''])) ?>">Mese prossimo</a>
        <a class="btn btn-sm<?= $allPeriods ? ' btn-primary' : ' btn-ghost' ?>" href="<?= e($monthQuery((int) $year, (int) $month, 0, ['periodo' => 'tutti'])) ?>">Tutti</a>
      </div>
    </div>
  </form>
  <div class="cal-toolbar-row">
    <div class="cal-toolbar-left">
      <div class="cal-view-toggle" role="group" aria-label="Vista calendario">
        <a class="btn btn-sm<?= $vista === 'griglia' && !$allPeriods ? ' btn-primary' : ' btn-ghost' ?>" href="<?= e($monthQuery((int) $year, (int) $month, $selectedDay, ['vista' => 'griglia', 'settimana' => '', 'periodo' => ''])) ?>" data-cal-vista-link="griglia"><?= icon('grid', 'btn-icon') ?> Mensile</a>
        <a class="btn btn-sm<?= $vista === 'settimanale' && !$allPeriods ? ' btn-primary' : ' btn-ghost' ?>" href="<?= e($monthQuery((int) $year, (int) $month, $selectedDay > 0 ? $selectedDay : ($todayDay ?: 0), ['vista' => 'settimanale', 'periodo' => '', 'settimana' => $weekStart !== '' ? $weekStart : ($selectedDay > 0 ? sprintf('%04d-%02d-%02d', (int) $year, (int) $month, $selectedDay) : ($isCurrentMonth ? $todayIso : sprintf('%04d-%02d-01', (int) $year, (int) $month)))])) ?>" data-cal-vista-link="settimanale"><?= icon('week', 'btn-icon') ?> Settimanale</a>
        <a class="btn btn-sm<?= $vista === 'elenco' && !$allPeriods ? ' btn-primary' : ' btn-ghost' ?>" href="<?= e($monthQuery((int) $year, (int) $month, 0, ['vista' => 'elenco', 'settimana' => '', 'periodo' => ''])) ?>" data-cal-vista-link="elenco"><?= icon('list', 'btn-icon') ?> Elenco</a>
      </div>
      <?php if ($showList): ?>
        <form class="cal-per-page" method="get" action="/app/avvenimenti">
          <input type="hidden" name="year" value="<?= (int) $year ?>">
          <input type="hidden" name="month" value="<?= (int) $month ?>">
          <input type="hidden" name="chi" value="<?= e((string) $chi) ?>">
          <input type="hidden" name="tipo" value="<?= e($tipo) ?>">
          <input type="hidden" name="vista" value="<?= e($vista) ?>">
          <?php if ($stato !== 'attivi'): ?><input type="hidden" name="stato" value="<?= e($stato) ?>"><?php endif; ?>
          <?php if ($costCenterFilter !== ''): ?><input type="hidden" name="centro_costo" value="<?= e($costCenterFilter) ?>"><?php endif; ?>
          <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>
          <?php if ($dateFrom !== ''): ?><input type="hidden" name="dal" value="<?= e($dateFrom) ?>"><?php endif; ?>
          <?php if ($dateTo !== ''): ?><input type="hidden" name="al" value="<?= e($dateTo) ?>"><?php endif; ?>
          <?php if ($allPeriods): ?><input type="hidden" name="periodo" value="tutti"><?php endif; ?>
          <label for="cal-per-page">Per pagina</label>
          <select id="cal-per-page" name="per_page" data-auto-submit>
            <?php foreach (per_page_choices() as $n): ?>
              <option value="<?= $n ?>" <?= $perPage === $n ? 'selected' : '' ?>><?= e(per_page_label($n)) ?></option>
            <?php endforeach; ?>
          </select>
        </form>
      <?php endif; ?>
    </div>
    <div class="cal-toolbar-nav">
      <div class="row-actions cal-month-nav">
        <?php if ($vista === 'settimanale' && !$allPeriods && $prevWeekStart !== ''): ?>
          <a class="btn btn-ghost btn-sm" href="<?= e($monthQuery((int) substr($prevWeekStart, 0, 4), (int) substr($prevWeekStart, 5, 2), 0, ['vista' => 'settimanale', 'settimana' => $prevWeekStart, 'periodo' => ''])) ?>"><?= icon('undo', 'btn-icon') ?> Prec</a>
          <a class="btn btn-ghost btn-sm" href="<?= e($monthQuery((int) substr($todayWeekStart, 0, 4), (int) substr($todayWeekStart, 5, 2), (int) date('j'), ['vista' => 'settimanale', 'settimana' => $todayWeekStart, 'periodo' => ''])) ?>"><?= icon('calendar', 'btn-icon') ?> Oggi</a>
          <a class="btn btn-ghost btn-sm" href="<?= e($monthQuery((int) substr($nextWeekStart, 0, 4), (int) substr($nextWeekStart, 5, 2), 0, ['vista' => 'settimanale', 'settimana' => $nextWeekStart, 'periodo' => ''])) ?>">Succ</a>
        <?php else: ?>
          <a class="btn btn-ghost btn-sm" href="<?= e($monthQuery($prevYear, $prevMonth, 0, ['periodo' => ''])) ?>"><?= icon('undo', 'btn-icon') ?> Prec</a>
          <a class="btn btn-ghost btn-sm" href="<?= e($monthQuery((int) date('Y'), (int) date('n'), (int) date('j'), ['periodo' => ''])) ?>"><?= icon('calendar', 'btn-icon') ?> Oggi</a>
          <a class="btn btn-ghost btn-sm" href="<?= e($monthQuery($nextYear, $nextMonth, 0, ['periodo' => ''])) ?>">Succ</a>
        <?php endif; ?>
      </div>
      <?php
        $gotoValue = $selectedDay > 0
          ? sprintf('%04d-%02d-%02d', (int) $year, (int) $month, $selectedDay)
          : ($vista === 'settimanale' && $weekStart !== ''
            ? $weekStart
            : (($isCurrentMonth) ? $todayIso : sprintf('%04d-%02d-01', (int) $year, (int) $month)));
      ?>
      <form class="cal-goto-date" method="get" action="/app/avvenimenti" aria-label="Vai alla data">
        <input type="hidden" name="chi" value="<?= e((string) $chi) ?>">
        <input type="hidden" name="tipo" value="<?= e($tipo) ?>">
        <input type="hidden" name="vista" value="<?= e($vista) ?>">
        <?php if ($stato !== 'attivi'): ?><input type="hidden" name="stato" value="<?= e($stato) ?>"><?php endif; ?>
        <?php if ($costCenterFilter !== ''): ?><input type="hidden" name="centro_costo" value="<?= e($costCenterFilter) ?>"><?php endif; ?>
        <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>
        <?php if ($dateFrom !== ''): ?><input type="hidden" name="dal" value="<?= e($dateFrom) ?>"><?php endif; ?>
        <?php if ($dateTo !== ''): ?><input type="hidden" name="al" value="<?= e($dateTo) ?>"><?php endif; ?>
        <?php if ($showList && $perPage !== 25): ?><input type="hidden" name="per_page" value="<?= (int) $perPage ?>"><?php endif; ?>
        <label class="cal-goto-label" for="cal-goto-date">Vai alla data</label>
        <input id="cal-goto-date" type="date" name="data" value="<?= e($gotoValue) ?>" required>
        <button class="btn btn-ghost btn-sm" type="submit"><?= icon('calendar', 'btn-icon') ?> Vai</button>
      </form>
    </div>
  </div>
  <?php if ($chi !== 'famiglia'): ?>
    <p class="cal-scope">Vista attuale: <?= e($scopeLabel) ?>. Gli avvenimenti privati degli altri non compaiono; quelli con “Condividi avvenimento con l'azienda” sì.</p>
  <?php endif; ?>
</section>

<?php if ($showList): ?>
<section class="card" style="margin-top:18px">
  <div class="section-head">
    <h2><?= $allPeriods ? 'Elenco di tutti i periodi' : 'Elenco del mese' ?></h2>
    <p class="muted">
      <?= $listTotalRows ?> voc<?= $listTotalRows === 1 ? 'e' : 'i' ?>
      <?php if ($listTotalPages > 1): ?> · pagina <?= $page ?>/<?= $listTotalPages ?><?php endif; ?>
    </p>
  </div>
  <?php if ($listItems === []): ?>
    <p class="muted"><?= $allPeriods ? 'Nessun avvenimento o scadenza con i filtri scelti.' : 'Nessun avvenimento o scadenza in questo mese con i filtri scelti.' ?></p>
  <?php else: ?>
    <?php if ($listManageCount > 0): ?>
      <form id="cal-bulk" class="deadline-bulk-bar cal-bulk-bar" method="post" action="/app/avvenimenti/massive" data-cal-bulk>
        <?= csrf_field() ?>
        <input type="hidden" name="to" value="<?= e($listUrl) ?>">
        <label class="check">
          <input type="checkbox" data-cal-select-all>
          Seleziona tutti
        </label>
        <button class="btn btn-ghost btn-sm" type="submit" name="azione" value="disattiva" data-confirm="Disattivare le voci selezionate?" data-cal-bulk-deactivate><?= icon('close', 'btn-icon') ?> Disattiva</button>
        <button class="btn btn-ghost btn-sm" type="submit" name="azione" value="elimina" data-confirm="Spostare nel cestino le voci selezionate?" data-cal-bulk-delete><?= icon('trash', 'btn-icon') ?> Elimina</button>
        <span class="muted" data-cal-bulk-count>Nessuna voce selezionata</span>
        <p class="muted cal-bulk-note">Disattiva nasconde eventi e scadenze dal calendario. Per riattivare un evento usa Stato eventi: Disattivati.<?php if ($stato === 'disattivati'): ?> Qui vedi gli avvenimenti disattivati.<?php endif; ?></p>
    <?php endif; ?>
    <ul class="cal-list">
      <?php foreach ($pagedListItems as $event):
        $isDeadline = ($event['_kind'] ?? '') === 'deadline';
        $tone = $isDeadline ? $deadlineTone((string) $event['due_on']) : '';
        $listDayIso = $isDeadline
          ? deadline_occurrence_day($event)
          : event_occurrence_day($event);
        $dayNum = (int) date('j', strtotime($listDayIso !== '' ? $listDayIso : 'now') ?: time());
        $listMonth = (int) date('n', strtotime($listDayIso !== '' ? $listDayIso : 'now') ?: time());
        $listYear = (int) date('Y', strtotime($listDayIso !== '' ? $listDayIso : 'now') ?: time());
        $eventCostCenter = trim((string) ($event['cost_center'] ?? ''));
        $eventManage = $isDeadline
          ? company_can_manage($event, 'deadlines', $actorId)
          : company_can_manage($event, 'events', $actorId);
        $eventActive = $isDeadline || \App\Models\Event::isActive($event);
      ?>
        <li class="cal-list-item<?= $eventActive ? '' : ' is-off' ?>">
          <?php if ($listManageCount > 0): ?>
            <?php if ($eventManage): ?>
              <label class="cal-pick check">
                <input
                  type="checkbox"
                  name="<?= $isDeadline ? 'deadline_ids[]' : 'event_ids[]' ?>"
                  value="<?= (int) $event['id'] ?>"
                  data-cal-pick
                  data-cal-kind="<?= $isDeadline ? 'deadline' : 'event' ?>"
                  aria-label="Seleziona <?= e((string) $event['title']) ?>"
                >
              </label>
            <?php else: ?>
              <span class="cal-pick is-empty" aria-hidden="true"></span>
            <?php endif; ?>
          <?php endif; ?>
          <span class="cal-list-date"><?= $dayNum ?> <?= e(substr($monthNames[$listMonth] ?? '', 0, 3)) ?><?= $allPeriods ? ' ' . $listYear : '' ?></span>
          <span class="chip<?= $isDeadline ? ' is-deadline is-' . e($tone) : '' ?>" style="background: <?= e($event['color']) ?>"><?= $isDeadline ? 'Scadenza' : 'Evento' ?></span>
          <div>
            <strong><?= e($event['title']) ?></strong>
            <p class="muted">
              <?php if ($isDeadline):
                $daysLeft = deadline_days_left((string) $event['due_on'], $todayIso);
                $payLabel = deadline_payment_label($event);
                $seriesProgress = deadline_installment_progress($event);
              ?>
                <?= e(date('d/m/Y', strtotime((string) $event['due_on']) ?: time())) ?>
                <span class="deadline-eta is-<?= e($tone) ?>"><?= e(deadline_days_label($daysLeft)) ?></span>
                <?php if ($event['amount'] !== null && $event['amount'] !== ''): ?> · <?= e(money((float) $event['amount'])) ?><?php endif; ?>
                <?php if ($payLabel !== ''): ?> · <?= e($payLabel) ?><?php endif; ?>
                <?php if ($seriesProgress !== ''): ?> · <?= e($seriesProgress) ?><?php endif; ?>
                <?php if ($eventCostCenter !== ''): ?> · CdC: <?= e($eventCostCenter) ?><?php endif; ?>
                <?php if (!empty($event['owner_name'])): ?> · <?= e($event['owner_name']) ?><?php endif; ?>
              <?php else: ?>
                <?php if ((int) $event['all_day'] === 1): ?>
                  Tutto il giorno
                <?php else: ?>
                  <?= e(date('d/m/Y H:i', strtotime((string) $event['start_at']) ?: time())) ?>
                <?php endif; ?>
                · Ricorda <?= e(remind_before_label($event['remind_before_minutes'] ?? 0, $event)) ?>
                <?php if ((int) ($event['remind_all_day'] ?? 1) === 1): ?> · Tutto il giorno<?php endif; ?>
                <?php if (!empty($event['location'])): ?> · <?= e($event['location']) ?><?php endif; ?>
                <?php if ($eventCostCenter !== ''): ?> · CdC: <?= e($eventCostCenter) ?><?php endif; ?>
                <?php if (!empty($event['owner_name'])): ?> · <?= e($event['owner_name']) ?><?php endif; ?>
                <?php if (!$eventActive): ?> · Disattivato<?php endif; ?>
              <?php endif; ?>
            </p>
          </div>
          <div class="row-actions list-row-actions">
            <?php
              $recordViewKind = $isDeadline ? 'deadline' : 'event';
              $recordViewId = (int) $event['id'];
              require __DIR__ . '/../partials/record-view.php';
            ?>
            <?php if ($eventManage): ?>
              <?php if ($isDeadline): ?>
                <a class="btn btn-ghost btn-sm btn-icon-only" href="/app/scadenze/<?= (int) $event['id'] ?>" title="Modifica" aria-label="Modifica"><?= icon('pencil', 'btn-icon') ?></a>
                <a class="btn btn-ghost btn-sm btn-icon-only" href="/app/scadenze/<?= (int) $event['id'] ?>/duplica?to=<?= e(rawurlencode($listUrl)) ?>" title="Duplica" aria-label="Duplica"><?= icon('copy', 'btn-icon') ?></a>
              <?php else: ?>
                <a class="btn btn-ghost btn-sm btn-icon-only" href="/app/avvenimenti/<?= (int) $event['id'] ?>" title="Modifica" aria-label="Modifica"><?= icon('pencil', 'btn-icon') ?></a>
                <a class="btn btn-ghost btn-sm btn-icon-only" href="/app/avvenimenti/<?= (int) $event['id'] ?>/duplica?vista=elenco" title="Duplica" aria-label="Duplica"><?= icon('copy', 'btn-icon') ?></a>
                <?php if ($listManageCount > 0): ?>
                  <button class="btn btn-ghost btn-sm btn-icon-only" type="submit" formaction="/app/avvenimenti/<?= (int) $event['id'] ?>/attiva" formmethod="post" title="<?= $eventActive ? 'Disattiva' : 'Riattiva' ?>" aria-label="<?= $eventActive ? 'Disattiva' : 'Riattiva' ?>"><?= icon($eventActive ? 'close' : 'check', 'btn-icon') ?></button>
                  <button class="btn btn-ghost btn-sm btn-icon-only" type="submit" formaction="/app/avvenimenti/<?= (int) $event['id'] ?>/elimina" formmethod="post" data-confirm="Eliminare questo avvenimento?" title="Elimina" aria-label="Elimina"><?= icon('trash', 'btn-icon') ?></button>
                <?php else: ?>
                  <form method="post" action="/app/avvenimenti/<?= (int) $event['id'] ?>/attiva">
                    <?= csrf_field() ?>
                    <input type="hidden" name="to" value="<?= e($listUrl) ?>">
                    <button class="btn btn-ghost btn-sm btn-icon-only" type="submit" title="<?= $eventActive ? 'Disattiva' : 'Riattiva' ?>" aria-label="<?= $eventActive ? 'Disattiva' : 'Riattiva' ?>"><?= icon($eventActive ? 'close' : 'check', 'btn-icon') ?></button>
                  </form>
                  <form method="post" action="/app/avvenimenti/<?= (int) $event['id'] ?>/elimina" data-confirm="Eliminare questo avvenimento?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="to" value="<?= e($listUrl) ?>">
                    <button class="btn btn-ghost btn-sm btn-icon-only" type="submit" title="Elimina" aria-label="Elimina"><?= icon('trash', 'btn-icon') ?></button>
                  </form>
                <?php endif; ?>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php if ($listManageCount > 0): ?>
      </form>
    <?php endif; ?>
    <?php if ($listTotalPages > 1): ?>
      <nav class="deadline-pager" aria-label="Paginazione calendario">
        <?php if ($page > 1): ?>
          <a class="btn btn-ghost btn-sm" href="<?= e($listPageHref($page - 1)) ?>">Precedente</a>
        <?php endif; ?>
        <form class="deadline-pager-goto" method="get" action="/app/avvenimenti">
          <?php foreach ($listQueryBase as $key => $value): ?>
            <input type="hidden" name="<?= e((string) $key) ?>" value="<?= e((string) $value) ?>">
          <?php endforeach; ?>
          <label class="deadline-pager-label" for="cal-page-goto">Pagina</label>
          <input id="cal-page-goto" class="deadline-pager-input" type="number" name="page" min="1" max="<?= $listTotalPages ?>" step="1" value="<?= $page ?>" inputmode="numeric" aria-label="Vai alla pagina">
          <span class="muted">di <?= $listTotalPages ?></span>
          <button class="btn btn-ghost btn-sm" type="submit">Vai</button>
        </form>
        <?php if ($page < $listTotalPages): ?>
          <a class="btn btn-ghost btn-sm" href="<?= e($listPageHref($page + 1)) ?>">Successiva</a>
        <?php endif; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
  <div class="row-actions" style="margin-top:14px">
    <button class="btn btn-accent" type="button" data-show-form data-date="<?= e(sprintf('%04d-%02d-%02d', (int) $year, (int) $month, max(1, $todayDay ?: 1))) ?>"><?= icon('plus', 'btn-icon') ?> Nuovo appuntamento</button>
    <a class="btn btn-ghost" href="/app/scadenze/nuova"><?= icon('bell', 'btn-icon') ?> Nuova scadenza</a>
  </div>
  <section class="card day-sheet" id="day-sheet" hidden data-today="<?= $todayDay ?>">
    <div class="section-head">
      <h2 id="day-sheet-title">Nuovo evento</h2>
      <button class="btn btn-ghost btn-sm" type="button" data-close-day><?= icon('close', 'btn-icon') ?> Chiudi</button>
    </div>
    <form class="form" id="event-form" hidden method="post" action="/app/avvenimenti" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <h3>Nuovo evento</h3>
      <div class="grid-2">
        <div class="field"><label>Titolo</label><input name="title" required maxlength="<?= (int) \App\Models\Event::TITLE_MAX ?>"></div>
        <div class="field"><label>Luogo</label><input name="location"></div>
        <div class="field"><label>Inizio</label><input type="datetime-local" name="start_at" required></div>
        <div class="field"><label>Fine</label><input type="datetime-local" name="end_at"></div>
        <?php
          $people = $people ?? [];
          $hasOld = ($old ?? []) !== [];
          $selectedPerson = (int) ($hasOld ? ($old['interested_user_id'] ?? 0) : 0);
          if ($selectedPerson < 1) {
              $selectedPerson = $currentUserId;
          }
          $sharedOn = $hasOld && !empty($old['shared_with_family']);
          $personFieldId = 'list-interested';
          $shareFieldId = 'list-share';
          require __DIR__ . '/../partials/event-person.php';
        ?>
        <div class="field"><label>Colore</label><input type="color" name="color" value="#1F5C45"></div>
        <div class="field"><label><input type="checkbox" name="all_day"> Tutto il giorno</label></div>
        <div class="field"><label for="list-cost-center">Centro di costo</label><input id="list-cost-center" name="cost_center" maxlength="120" value="<?= e((string) ($old['cost_center'] ?? '')) ?>" placeholder="Es. sede, progetto, reparto…"></div>
        <?php $jobSelected = (int) ($old['job_id'] ?? 0); $jobFieldId = 'list-job-id'; require __DIR__ . '/../partials/job-select.php'; ?>
        <div class="field field-span"><label>Note</label><textarea name="description"></textarea></div>
        <?php
          $urlFieldId = 'list-url';
          $urlValue = (string) ($old['url'] ?? '');
          $urlReadOnly = false;
          $urlError = (string) ((is_array($errors ?? null) ? ($errors['url'] ?? '') : ''));
          require __DIR__ . '/../partials/record-url.php';
        ?>
        <?php
          $remindState = event_remind_form_state(is_array($old ?? null) ? $old : [], null, $hasOld);
          $remindValue = $remindState['remindValue'];
          $remindFrom = $remindState['remindFrom'];
          $remindTo = $remindState['remindTo'];
          $remindAllDay = $remindState['remindAllDay'];
          $remindAllowRange = true;
          $showRemindAllDay = true;
          $remindFieldId = 'list-remind';
          require __DIR__ . '/../partials/remind-before.php';
        ?>
        <?php
          $attachments = [];
          $attachmentInputId = 'list-event-attachments';
          $attachmentCanEdit = true;
          $attachmentHref = null;
          require __DIR__ . '/../partials/record-attachments.php';
        ?>
      </div>
      <button class="btn btn-primary" type="submit"><?= icon('check', 'btn-icon') ?> Crea</button>
    </form>
  </section>
</section>
<?php elseif ($vista === 'settimanale' && !$allPeriods): ?>
<?php require __DIR__ . '/../partials/calendar-week.php'; ?>
<?php else: ?>
<section class="card calendar-wrap" style="margin-top:18px">
  <div class="calendar">
    <?php foreach ($week as $w): ?><div class="cal-head"><?= e($w) ?></div><?php endforeach; ?>
    <?php for ($i = 1; $i < $startWeekday; $i++): ?><div class="cal-pad"></div><?php endfor; ?>
    <?php for ($d = 1; $d <= $daysInMonth; $d++):
      $iso = sprintf('%04d-%02d-%02d', (int) $year, (int) $month, $d);
      $count = count($byDay[$d] ?? []);
    ?>
      <button
        type="button"
        class="cal-cell<?= $d === $selectedDay ? ' is-selected' : '' ?><?= $d === $todayDay ? ' is-today' : '' ?>"
        data-day="<?= $d ?>"
        data-date="<?= e($iso) ?>"
        aria-label="<?= $d ?> <?= e($monthLabel) ?><?= $count ? ', ' . $count . ' voci' : '' ?>"
      >
        <strong><?= $d ?></strong>
        <?php if ($count): ?><span class="cal-count"><?= $count ?></span><?php endif; ?>
        <?php foreach (array_slice($byDay[$d] ?? [], 0, 3) as $event):
          $mine = (int) $event['user_id'] === $currentUserId;
          $owner = (string) ($event['owner_name'] ?? '');
          $isDeadline = ($event['_kind'] ?? '') === 'deadline';
          $tone = $isDeadline ? $deadlineTone((string) $event['due_on']) : '';
          $deadlineAlerting = $isDeadline && \App\Models\Deadline::isRemindingNow($event);
        ?>
          <span class="chip cal-chip<?= $mine ? '' : ' is-other' ?><?= $isDeadline ? ' is-deadline is-' . e($tone) : '' ?>" data-day="<?= $d ?>" tabindex="0" style="background: <?= e($event['color']) ?>">
            <?php if ($deadlineAlerting): ?>
              <span class="cal-bell" aria-hidden="true"><?= icon('bell', 'nav-icon') ?></span>
            <?php endif; ?>
            <?= e($event['title']) ?>
            <?php if ($owner !== ''): ?><span class="cal-who"><?= $isDeadline ? 'Scadenza · ' : '' ?><?= $mine ? 'Tua' : e($owner) ?></span><?php endif; ?>
          </span>
        <?php endforeach; ?>
      </button>
    <?php endfor; ?>
  </div>
</section>

<section class="card day-sheet" id="day-sheet" <?= $selectedDay > 0 ? '' : 'hidden' ?> data-today="<?= $todayDay ?>">
  <div class="section-head">
    <h2 id="day-sheet-title">
      <?php if ($selectedDay > 0): ?>
        <?= $selectedDay ?> <?= e($monthLabel) ?>
      <?php else: ?>
        Giorno
      <?php endif; ?>
    </h2>
    <button class="btn btn-ghost btn-sm" type="button" data-close-day><?= icon('close', 'btn-icon') ?> Chiudi</button>
  </div>

  <?php for ($d = 1; $d <= $daysInMonth; $d++):
    $iso = sprintf('%04d-%02d-%02d', (int) $year, (int) $month, $d);
    $dayEvents = $byDay[$d] ?? [];
  ?>
    <div class="day-detail" data-day="<?= $d ?>" data-date="<?= e($iso) ?>" data-label="<?= $d ?> <?= e($monthLabel) ?>" <?= $d === $selectedDay ? '' : 'hidden' ?>>
      <?php if ($dayEvents === []): ?>
        <p class="muted">Nessun avvenimento o scadenza in questo giorno.</p>
      <?php else: ?>
        <ul class="day-events">
          <?php foreach ($dayEvents as $event):
            $isDeadline = ($event['_kind'] ?? '') === 'deadline';
            $tone = $isDeadline ? $deadlineTone((string) $event['due_on']) : '';
          ?>
            <li>
              <span class="chip<?= $isDeadline ? ' is-deadline is-' . e($tone) : '' ?>" style="background: <?= e($event['color']) ?>"><?= $isDeadline ? 'Scadenza' : e($event['title']) ?><?php if (!empty($event['owner_name'])): ?> · <?= e($event['owner_name']) ?><?php endif; ?></span>
              <div>
                <strong><?= e($event['title']) ?></strong>
                <p class="muted">
                  <?php if ($isDeadline):
                    $daysLeft = deadline_days_left((string) $event['due_on'], $todayIso);
                    $payLabel = deadline_payment_label($event);
                    $seriesProgress = deadline_installment_progress($event);
                  ?>
                    Scadenza
                    <span class="deadline-eta is-<?= e($tone) ?>"><?= e(deadline_days_label($daysLeft)) ?></span>
                    · Ricorda <?= e(remind_before_label($event['remind_before_minutes'] ?? 0, $event)) ?>
                    <?php if ($event['amount'] !== null && $event['amount'] !== ''): ?> · <?= e(money((float) $event['amount'])) ?><?php endif; ?>
                    <?php if ($payLabel !== ''): ?> · <?= e($payLabel) ?><?php endif; ?>
                    <?php if ($seriesProgress !== ''): ?> · <?= e($seriesProgress) ?><?php endif; ?>
                    <?php if (trim((string) ($event['recipient'] ?? '')) !== ''): ?> · <?= e((string) $event['recipient']) ?><?php endif; ?>
                    <?php if (trim((string) ($event['cost_center'] ?? '')) !== ''): ?> · CdC: <?= e((string) $event['cost_center']) ?><?php endif; ?>
                    <?php
                      $payerLabel = deadline_payer_label($event, $currentUserId, $shared);
                      if ($payerLabel !== ''):
                    ?> · Paga: <?= e($payerLabel) ?><?php endif; ?>
                    <?php if (!empty($event['owner_name'])): ?> · <?= e($event['owner_name']) ?><?php endif; ?>
                    <?php if ((int) ($event['shared_with_family'] ?? 0) === 1 && (int) $event['user_id'] === $currentUserId): ?>
                      · Condivisa con l'azienda
                    <?php endif; ?>
                  <?php else: ?>
                    <?php if ((int) $event['all_day'] === 1): ?>
                      Tutto il giorno
                    <?php else: ?>
                      <?= e(date('H:i', strtotime((string) $event['start_at']) ?: time())) ?>
                      <?php if (!empty($event['end_at'])): ?> – <?= e(date('H:i', strtotime((string) $event['end_at']) ?: time())) ?><?php endif; ?>
                    <?php endif; ?>
                    · Ricorda <?= e(remind_before_label($event['remind_before_minutes'] ?? 0, $event)) ?>
                    <?php if ((int) ($event['remind_all_day'] ?? 1) === 1): ?> · Tutto il giorno<?php endif; ?>
                    <?php if (!empty($event['location'])): ?> · <?= e($event['location']) ?><?php endif; ?>
                    <?php if (trim((string) ($event['cost_center'] ?? '')) !== ''): ?> · CdC: <?= e((string) $event['cost_center']) ?><?php endif; ?>
                    <?php if (!empty($event['owner_name'])): ?> · <?= e($event['owner_name']) ?><?php endif; ?>
                    <?php
                      $interestedId = (int) ($event['interested_user_id'] ?? 0);
                      if ($interestedId > 0 && $interestedId !== (int) $event['user_id']):
                        $interestedLabel = $interestedId === $currentUserId ? 'te' : (string) ($event['interested_name'] ?? '');
                        if ($interestedLabel !== ''):
                    ?>
                      · Per <?= e($interestedLabel) ?>
                    <?php endif; endif; ?>
                    <?php if ((int) ($event['shared_with_family'] ?? 0) === 1 && (int) $event['user_id'] === $currentUserId): ?>
                      · Condiviso con l'azienda
                    <?php endif; ?>
                  <?php endif; ?>
                </p>
                <?php if (!empty($event['description'])): ?><p><?= e($event['description']) ?></p><?php endif; ?>
              </div>
              <?php
                $dayManage = $isDeadline
                  ? company_can_manage($event, 'deadlines', (int) ($authUser['id'] ?? 0))
                  : company_can_manage($event, 'events', (int) ($authUser['id'] ?? 0));
              ?>
              <div class="row-actions list-row-actions">
                <?php
                  $recordViewKind = $isDeadline ? 'deadline' : 'event';
                  $recordViewId = (int) $event['id'];
                  require __DIR__ . '/../partials/record-view.php';
                ?>
                <?php if ($isDeadline): ?>
                  <?php if ($dayManage && \App\Models\Deadline::isRemindingNow($event)): ?>
                    <form method="post" action="/app/scadenze/<?= (int) $event['id'] ?>/silenzia">
                      <?= csrf_field() ?>
                      <input type="hidden" name="to" value="calendario">
                      <button class="alert-bell is-ringing" type="submit" title="Disattiva allarme" aria-label="Disattiva allarme"><?= icon('bell', 'nav-icon') ?></button>
                    </form>
                  <?php endif; ?>
                  <?php if ($dayManage): ?>
                    <a class="btn btn-ghost btn-sm btn-icon-only" href="/app/scadenze/<?= (int) $event['id'] ?>" title="Modifica" aria-label="Modifica"><?= icon('pencil', 'btn-icon') ?></a>
                    <a class="btn btn-ghost btn-sm btn-icon-only" href="/app/scadenze/<?= (int) $event['id'] ?>/duplica?to=calendario" title="Duplica" aria-label="Duplica"><?= icon('copy', 'btn-icon') ?></a>
                    <form method="post" action="/app/scadenze/<?= (int) $event['id'] ?>/attiva" class="switch-form">
                      <?= csrf_field() ?>
                      <input type="hidden" name="to" value="calendario">
                      <label class="switch switch-sm" title="Disattiva">
                        <input type="checkbox" checked data-auto-submit-toggle aria-label="Disattiva scadenza">
                        <span class="switch-ui" aria-hidden="true"></span>
                        <span class="switch-label">Attiva</span>
                      </label>
                    </form>
                  <?php else: ?>
                    <a class="btn btn-ghost btn-sm btn-icon-only" href="/app/scadenze/<?= (int) $event['id'] ?>/duplica?to=calendario" title="Duplica" aria-label="Duplica"><?= icon('copy', 'btn-icon') ?></a>
                  <?php endif; ?>
                <?php else: ?>
                  <?php if ($dayManage && \App\Models\Event::isRemindingNow($event)): ?>
                    <form method="post" action="/app/avvenimenti/<?= (int) $event['id'] ?>/silenzia">
                      <?= csrf_field() ?>
                      <input type="hidden" name="to" value="calendario">
                      <button class="alert-bell is-ringing" type="submit" title="Disattiva allarme" aria-label="Disattiva allarme"><?= icon('bell', 'nav-icon') ?></button>
                    </form>
                  <?php endif; ?>
                  <?php require __DIR__ . '/../partials/event-share.php'; ?>
                  <?php if ($dayManage): ?>
                    <a class="btn btn-ghost btn-sm btn-icon-only" href="/app/avvenimenti/<?= (int) $event['id'] ?>" title="Modifica" aria-label="Modifica"><?= icon('pencil', 'btn-icon') ?></a>
                    <a class="btn btn-ghost btn-sm btn-icon-only" href="/app/avvenimenti/<?= (int) $event['id'] ?>/duplica" title="Duplica" aria-label="Duplica"><?= icon('copy', 'btn-icon') ?></a>
                    <form method="post" action="/app/avvenimenti/<?= (int) $event['id'] ?>/elimina" data-confirm="Eliminare questo avvenimento?">
                      <?= csrf_field() ?>
                      <button class="btn btn-ghost btn-sm btn-icon-only" type="submit" title="Elimina" aria-label="Elimina"><?= icon('trash', 'btn-icon') ?></button>
                    </form>
                  <?php endif; ?>
                <?php endif; ?>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <div class="row-actions">
        <button class="btn btn-accent" type="button" data-show-form data-date="<?= e($iso) ?>"><?= icon('plus', 'btn-icon') ?> Nuovo appuntamento</button>
        <a class="btn btn-ghost" href="/app/scadenze/nuova"><?= icon('bell', 'btn-icon') ?> Nuova scadenza</a>
      </div>
    </div>
  <?php endfor; ?>

  <form class="form" id="event-form" hidden method="post" action="/app/avvenimenti" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <h3>Nuovo evento</h3>
    <div class="grid-2">
      <div class="field"><label>Titolo</label><input name="title" required maxlength="<?= (int) \App\Models\Event::TITLE_MAX ?>"></div>
      <div class="field"><label>Luogo</label><input name="location"></div>
      <div class="field"><label>Inizio</label><input type="datetime-local" name="start_at" required></div>
      <div class="field"><label>Fine</label><input type="datetime-local" name="end_at"></div>
      <?php
        $people = $people ?? [];
        $hasOld = ($old ?? []) !== [];
        $selectedPerson = (int) ($hasOld ? ($old['interested_user_id'] ?? 0) : 0);
        if ($selectedPerson < 1) {
            $selectedPerson = $currentUserId;
        }
        $sharedOn = $hasOld && !empty($old['shared_with_family']);
        $personFieldId = 'new-interested';
        $shareFieldId = 'new-share';
        require __DIR__ . '/../partials/event-person.php';
      ?>
      <div class="field"><label>Colore</label><input type="color" name="color" value="#1F5C45"></div>
      <div class="field"><label><input type="checkbox" name="all_day"> Tutto il giorno</label></div>
      <div class="field"><label for="new-cost-center">Centro di costo</label><input id="new-cost-center" name="cost_center" maxlength="120" value="<?= e((string) ($old['cost_center'] ?? '')) ?>" placeholder="Es. sede, progetto, reparto…"></div>
      <?php $jobSelected = (int) ($old['job_id'] ?? 0); $jobFieldId = 'new-job-id'; require __DIR__ . '/../partials/job-select.php'; ?>
      <div class="field field-span"><label>Note</label><textarea name="description"></textarea></div>
      <?php
        $urlFieldId = 'new-url';
        $urlValue = (string) ($old['url'] ?? '');
        $urlReadOnly = false;
        $urlError = (string) ((is_array($errors ?? null) ? ($errors['url'] ?? '') : ''));
        require __DIR__ . '/../partials/record-url.php';
      ?>
      <?php
        $remindState = event_remind_form_state(is_array($old ?? null) ? $old : [], null, $hasOld);
        $remindValue = $remindState['remindValue'];
        $remindFrom = $remindState['remindFrom'];
        $remindTo = $remindState['remindTo'];
        $remindAllDay = $remindState['remindAllDay'];
        $remindAllowRange = true;
        $showRemindAllDay = true;
        $remindFieldId = 'new-remind';
        require __DIR__ . '/../partials/remind-before.php';
      ?>
      <?php
        $attachments = [];
        $attachmentInputId = 'new-event-attachments';
        $attachmentCanEdit = true;
        $attachmentHref = null;
        require __DIR__ . '/../partials/record-attachments.php';
      ?>
    </div>
    <button class="btn btn-primary" type="submit"><?= icon('check', 'btn-icon') ?> Crea</button>
  </form>
</section>
<?php endif; ?>
