<?php
$byDay = [];
foreach ($events as $event) {
    $day = (int) date('j', strtotime((string) $event['start_at']) ?: time());
    $event['_kind'] = 'event';
    $byDay[$day][] = $event;
}
$deadlines = $deadlines ?? [];
$deadlinesByDay = [];
foreach ($deadlines as $deadline) {
    $day = (int) date('j', strtotime((string) $deadline['due_on']) ?: time());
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
$chi = $chi ?? 'io';
$scopeLabel = $scopeLabel ?? 'Solo i tuoi appuntamenti';
$currentUserId = (int) ($currentUserId ?? 0);
$shared = $shared ?? [];
$monthQuery = static function (int $y, int $m, int $day = 0) use ($chi): string {
    $query = ['year' => $y, 'month' => $m, 'chi' => (string) $chi];
    if ($day > 0) {
        $query['day'] = $day;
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
?>
<section class="card calendar-toolbar">
  <div class="section-head">
    <h2><?= e(ucfirst($monthLabel)) ?></h2>
    <button class="btn btn-primary" type="button" data-new-event><?= icon('plus', 'btn-icon') ?> Nuovo evento</button>
  </div>
  <form class="filters cal-filters" method="get" action="/app/avvenimenti">
    <input type="hidden" name="year" value="<?= (int) $year ?>">
    <input type="hidden" name="month" value="<?= (int) $month ?>">
    <div class="field">
      <label for="cal-chi">Chi</label>
      <select id="cal-chi" name="chi" data-auto-submit>
        <option value="io" <?= $chi === 'io' ? 'selected' : '' ?>>Solo io</option>
        <option value="famiglia" <?= $chi === 'famiglia' ? 'selected' : '' ?>>Tutta la famiglia</option>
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
  </form>
  <?php if ($chi !== 'io'): ?>
    <p class="cal-scope">Vista attuale: <?= e($scopeLabel) ?>. Gli avvenimenti privati degli altri non compaiono; quelli con “Condividi avvenimento con la famiglia” sì. Passa il mouse o tocca un appuntamento per vedere di chi è.</p>
  <?php endif; ?>
  <div class="row-actions">
    <a class="btn btn-ghost btn-sm" href="<?= e($monthQuery($prevYear, $prevMonth)) ?>"><?= icon('undo', 'btn-icon') ?> Mese precedente</a>
    <a class="btn btn-ghost btn-sm" href="<?= e($monthQuery((int) date('Y'), (int) date('n'), (int) date('j'))) ?>"><?= icon('calendar', 'btn-icon') ?> Oggi</a>
    <a class="btn btn-ghost btn-sm" href="<?= e($monthQuery($nextYear, $nextMonth)) ?>">Mese successivo</a>
  </div>
</section>

<section class="card" style="margin-top:18px">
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
        ?>
          <span class="chip cal-chip<?= $mine ? '' : ' is-other' ?><?= $isDeadline ? ' is-deadline is-' . e($tone) : '' ?>" data-day="<?= $d ?>" tabindex="0" style="background: <?= e($event['color']) ?>">
            <?php if ($isDeadline && in_array($tone, ['past', 'today', 'soon'], true) && (int) ($event['alert_muted'] ?? 0) === 0): ?>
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
                  ?>
                    Scadenza
                    <span class="deadline-eta is-<?= e($tone) ?>"><?= e(deadline_days_label($daysLeft)) ?></span>
                    · Ricorda <?= e(remind_before_label($event['remind_before_minutes'] ?? 0)) ?>
                    <?php if ($event['amount'] !== null && $event['amount'] !== ''): ?> · <?= e(money((float) $event['amount'])) ?><?php endif; ?>
                    <?php if ($payLabel !== ''): ?> · <?= e($payLabel) ?><?php endif; ?>
                    <?php if (trim((string) ($event['recipient'] ?? '')) !== ''): ?> · <?= e((string) $event['recipient']) ?><?php endif; ?>
                    <?php
                      $payerLabel = deadline_payer_label($event, $currentUserId, $shared);
                      if ($payerLabel !== ''):
                    ?> · Paga: <?= e($payerLabel) ?><?php endif; ?>
                    <?php if (!empty($event['owner_name'])): ?> · <?= e($event['owner_name']) ?><?php endif; ?>
                    <?php if ((int) ($event['shared_with_family'] ?? 0) === 1 && (int) $event['user_id'] === $currentUserId): ?>
                      · Condivisa con la famiglia
                    <?php endif; ?>
                  <?php else: ?>
                    <?php if ((int) $event['all_day'] === 1): ?>
                      Tutto il giorno
                    <?php else: ?>
                      <?= e(date('H:i', strtotime((string) $event['start_at']) ?: time())) ?>
                      <?php if (!empty($event['end_at'])): ?> – <?= e(date('H:i', strtotime((string) $event['end_at']) ?: time())) ?><?php endif; ?>
                    <?php endif; ?>
                    · Ricorda <?= e(remind_before_label($event['remind_before_minutes'] ?? 0)) ?>
                    <?php if (!empty($event['location'])): ?> · <?= e($event['location']) ?><?php endif; ?>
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
                      · Condiviso con la famiglia
                    <?php endif; ?>
                  <?php endif; ?>
                </p>
                <?php if (!empty($event['description'])): ?><p><?= e($event['description']) ?></p><?php endif; ?>
              </div>
              <?php if ((int) $event['user_id'] === (int) ($authUser['id'] ?? 0)): ?>
              <div class="row-actions">
                <?php if ($isDeadline): ?>
                  <?php if (in_array($tone, ['past', 'today', 'soon'], true) && (int) ($event['alert_muted'] ?? 0) === 0): ?>
                    <form method="post" action="/app/scadenze/<?= (int) $event['id'] ?>/silenzia">
                      <?= csrf_field() ?>
                      <input type="hidden" name="to" value="calendario">
                      <button class="alert-bell is-ringing" type="submit" title="Disattiva allarme" aria-label="Disattiva allarme"><?= icon('bell', 'nav-icon') ?></button>
                    </form>
                  <?php endif; ?>
                  <a class="btn btn-ghost btn-sm" href="/app/scadenze/<?= (int) $event['id'] ?>"><?= icon('pencil', 'btn-icon') ?> Modifica</a>
                  <a class="btn btn-ghost btn-sm" href="/app/scadenze/<?= (int) $event['id'] ?>/duplica?to=calendario"><?= icon('copy', 'btn-icon') ?> Duplica</a>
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
                  <a class="btn btn-ghost btn-sm" href="/app/avvenimenti/<?= (int) $event['id'] ?>"><?= icon('pencil', 'btn-icon') ?> Modifica</a>
                  <a class="btn btn-ghost btn-sm" href="/app/avvenimenti/<?= (int) $event['id'] ?>/duplica"><?= icon('copy', 'btn-icon') ?> Duplica</a>
                  <form method="post" action="/app/avvenimenti/<?= (int) $event['id'] ?>/elimina" data-confirm="Eliminare questo avvenimento?">
                    <?= csrf_field() ?>
                    <button class="btn btn-ghost btn-sm" type="submit"><?= icon('trash', 'btn-icon') ?> Elimina</button>
                  </form>
                <?php endif; ?>
              </div>
              <?php endif; ?>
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

  <form class="form" id="event-form" hidden method="post" action="/app/avvenimenti">
    <?= csrf_field() ?>
    <h3>Nuovo evento</h3>
    <div class="grid-2">
      <div class="field"><label>Titolo</label><input name="title" required></div>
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
      <div class="field field-span"><label>Note</label><textarea name="description"></textarea></div>
      <?php
        $remindValue = $hasOld ? ($old['remind_before_minutes'] ?? 0) : 0;
        $remindFieldId = 'new-remind';
        require __DIR__ . '/../partials/remind-before.php';
      ?>
    </div>
    <button class="btn btn-primary" type="submit"><?= icon('check', 'btn-icon') ?> Crea</button>
  </form>
</section>
