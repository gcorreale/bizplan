<?php
/** Vista settimanale planner: richiede $weekDates, $events, $deadlines, $deadlineTone, $todayIso, $currentUserId, $monthNames, $selectedDay. */
$weekDates = $weekDates ?? [];
$weekLabels = ['Lun', 'Mar', 'Mer', 'Gio', 'Ven', 'Sab', 'Dom'];
$byIso = [];
foreach ($weekDates as $iso) {
    $byIso[$iso] = ['allday' => [], 'timed' => []];
}
foreach ($events as $event) {
    $startAt = (string) ($event['start_at'] ?? '');
    $iso = event_occurrence_day($event);
    if ($iso === '' || !isset($byIso[$iso])) {
        continue;
    }
    $event['_kind'] = 'event';
    $startDay = substr($startAt, 0, 10);
    if ($iso !== $startDay || (int) ($event['all_day'] ?? 0) === 1) {
        $byIso[$iso]['allday'][] = $event;
        continue;
    }
    $startMin = calendar_minutes_of_day($startAt);
    $endAt = (string) ($event['end_at'] ?? '');
    if ($endAt !== '' && substr($endAt, 0, 10) === $iso) {
        $endMin = calendar_minutes_of_day($endAt);
    } elseif ($endAt !== '' && substr($endAt, 0, 10) > $iso) {
        $endMin = 24 * 60;
    } else {
        $endMin = min(24 * 60, $startMin + 60);
    }
    if ($endMin <= $startMin) {
        $endMin = min(24 * 60, $startMin + 30);
    }
    $event['start_min'] = $startMin;
    $event['end_min'] = $endMin;
    $byIso[$iso]['timed'][] = $event;
}
foreach ($deadlines as $deadline) {
    $calOn = deadline_occurrence_day($deadline);
    if ($calOn === '' || !isset($byIso[$calOn])) {
        continue;
    }
    $deadline['_kind'] = 'deadline';
    $byIso[$calOn]['allday'][] = $deadline;
}
foreach ($weekDates as $iso) {
    $byIso[$iso]['timed'] = calendar_pack_columns($byIso[$iso]['timed']);
}
$hourHeight = 48;
$workStartHour = 8;
$nowMinutes = ((int) date('G')) * 60 + (int) date('i');
$showNow = in_array($todayIso, $weekDates, true);
$selectedIso = '';
if ($selectedDay > 0) {
    $candidate = sprintf('%04d-%02d-%02d', (int) $year, (int) $month, $selectedDay);
    if (in_array($candidate, $weekDates, true)) {
        $selectedIso = $candidate;
    }
}
?>
<section class="card calendar-wrap cal-week-wrap" style="margin-top:18px">
  <div
    class="cal-week"
    data-cal-week-board
    data-hour-height="<?= (int) $hourHeight ?>"
    data-work-start="<?= (int) $workStartHour ?>"
    data-now-minutes="<?= (int) $nowMinutes ?>"
    data-show-now="<?= $showNow ? '1' : '0' ?>"
  >
    <div class="cal-week-head">
      <div class="cal-week-gutter" aria-hidden="true"></div>
      <?php foreach ($weekDates as $i => $iso):
        $d = (int) substr($iso, 8, 2);
        $m = (int) substr($iso, 5, 2);
        $isToday = $iso === $todayIso;
        $isSelected = $iso === $selectedIso;
      ?>
        <button
          type="button"
          class="cal-week-dayhead<?= $isToday ? ' is-today' : '' ?><?= $isSelected ? ' is-selected' : '' ?>"
          data-date="<?= e($iso) ?>"
          data-day="<?= $d ?>"
          aria-label="<?= e($weekLabels[$i] ?? '') ?> <?= $d ?> <?= e($monthNames[$m] ?? '') ?>"
        >
          <span class="cal-week-dow"><?= e($weekLabels[$i] ?? '') ?></span>
          <strong><?= $d ?></strong>
        </button>
      <?php endforeach; ?>
    </div>

    <div class="cal-week-allday">
      <div class="cal-week-gutter"><span>Tutto il giorno</span></div>
      <?php foreach ($weekDates as $iso):
        $d = (int) substr($iso, 8, 2);
      ?>
        <div class="cal-week-allday-col" data-date="<?= e($iso) ?>">
          <?php foreach ($byIso[$iso]['allday'] as $event):
            $mine = (int) $event['user_id'] === $currentUserId;
            $isDeadline = ($event['_kind'] ?? '') === 'deadline';
            $tone = $isDeadline ? $deadlineTone((string) $event['due_on']) : '';
            $owner = (string) ($event['owner_name'] ?? '');
          ?>
            <button
              type="button"
              class="cal-week-chip<?= $mine ? '' : ' is-other' ?><?= $isDeadline ? ' is-deadline is-' . e($tone) : '' ?>"
              style="background: <?= e($event['color']) ?>"
              data-date="<?= e($iso) ?>"
              data-day="<?= $d ?>"
              title="<?= e($event['title']) ?>"
            >
              <?= e($event['title']) ?>
              <?php if ($owner !== ''): ?><span class="cal-who"><?= $isDeadline ? 'Scadenza · ' : '' ?><?= $mine ? 'Tua' : e($owner) ?></span><?php endif; ?>
            </button>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="cal-week-scroll">
      <div class="cal-week-grid" style="--cal-hour-h: <?= (int) $hourHeight ?>px; height: <?= 24 * (int) $hourHeight ?>px">
        <div class="cal-week-hours" aria-hidden="true">
          <?php for ($h = 0; $h < 24; $h++): ?>
            <div class="cal-week-hour" style="top: <?= $h * $hourHeight ?>px"><span><?= sprintf('%02d:00', $h) ?></span></div>
          <?php endfor; ?>
        </div>
        <div class="cal-week-cols">
          <?php foreach ($weekDates as $iso):
            $d = (int) substr($iso, 8, 2);
            $isToday = $iso === $todayIso;
          ?>
            <div class="cal-week-col<?= $isToday ? ' is-today' : '' ?>" data-date="<?= e($iso) ?>" data-day="<?= $d ?>">
              <?php for ($h = 0; $h < 24; $h++): ?>
                <div class="cal-week-slot" style="top: <?= $h * $hourHeight ?>px" data-hour="<?= $h ?>"></div>
              <?php endfor; ?>
              <?php foreach ($byIso[$iso]['timed'] as $event):
                $startMin = (int) $event['start_min'];
                $endMin = (int) $event['end_min'];
                $top = ($startMin / 60) * $hourHeight;
                $height = max(22, (($endMin - $startMin) / 60) * $hourHeight);
                $cols = max(1, (int) ($event['cols'] ?? 1));
                $col = max(0, (int) ($event['col'] ?? 0));
                $width = 100 / $cols;
                $left = $col * $width;
                $mine = (int) $event['user_id'] === $currentUserId;
                $timeLabel = sprintf('%02d:%02d', intdiv($startMin, 60), $startMin % 60);
                if ($endMin > $startMin) {
                    $timeLabel .= '–' . sprintf('%02d:%02d', intdiv($endMin, 60), $endMin % 60);
                }
              ?>
                <button
                  type="button"
                  class="cal-week-block<?= $mine ? '' : ' is-other' ?>"
                  style="top: <?= e((string) round($top, 2)) ?>px; height: <?= e((string) round($height, 2)) ?>px; left: <?= e((string) round($left, 2)) ?>%; width: <?= e((string) round($width, 2)) ?>%; background: <?= e($event['color']) ?>"
                  data-date="<?= e($iso) ?>"
                  data-day="<?= $d ?>"
                  title="<?= e($timeLabel . ' · ' . $event['title']) ?>"
                >
                  <span class="cal-week-block-time"><?= e($timeLabel) ?></span>
                  <span class="cal-week-block-title"><?= e($event['title']) ?></span>
                  <?php if (!empty($event['location'])): ?>
                    <span class="cal-week-block-meta"><?= e($event['location']) ?></span>
                  <?php endif; ?>
                </button>
              <?php endforeach; ?>
            </div>
          <?php endforeach; ?>
        </div>
        <?php if ($showNow): ?>
          <div class="cal-week-now" style="top: <?= e((string) round(($nowMinutes / 60) * $hourHeight, 2)) ?>px" aria-hidden="true"></div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

<section class="card day-sheet" id="day-sheet" <?= $selectedIso !== '' ? '' : 'hidden' ?> data-today="<?= $todayDay ?>" data-today-iso="<?= e($todayIso) ?>">
  <div class="section-head">
    <h2 id="day-sheet-title">
      <?php if ($selectedIso !== ''):
        $sd = (int) substr($selectedIso, 8, 2);
        $sm = (int) substr($selectedIso, 5, 2);
        $sy = (int) substr($selectedIso, 0, 4);
      ?>
        <?= $sd ?> <?= e($monthNames[$sm] ?? '') ?> <?= $sy ?>
      <?php else: ?>
        Giorno
      <?php endif; ?>
    </h2>
    <button class="btn btn-ghost btn-sm" type="button" data-close-day><?= icon('close', 'btn-icon') ?> Chiudi</button>
  </div>

  <?php foreach ($weekDates as $iso):
    $d = (int) substr($iso, 8, 2);
    $m = (int) substr($iso, 5, 2);
    $y = (int) substr($iso, 0, 4);
    $label = $d . ' ' . ($monthNames[$m] ?? '') . ' ' . $y;
    $dayEvents = array_merge($byIso[$iso]['allday'], $byIso[$iso]['timed']);
  ?>
    <div class="day-detail" data-day="<?= $d ?>" data-date="<?= e($iso) ?>" data-label="<?= e($label) ?>" <?= $iso === $selectedIso ? '' : 'hidden' ?>>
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
                    <?php
                      $payerLabel = deadline_payer_label($event, $currentUserId, $shared);
                      if ($payerLabel !== ''):
                    ?> · Paga: <?= e($payerLabel) ?><?php endif; ?>
                    <?php if (!empty($event['owner_name'])): ?> · <?= e($event['owner_name']) ?><?php endif; ?>
                  <?php else: ?>
                    <?php if ((int) ($event['all_day'] ?? 0) === 1): ?>
                      Tutto il giorno
                    <?php else: ?>
                      <?= e(date('H:i', strtotime((string) $event['start_at']) ?: time())) ?>
                      <?php if (!empty($event['end_at'])): ?> – <?= e(date('H:i', strtotime((string) $event['end_at']) ?: time())) ?><?php endif; ?>
                    <?php endif; ?>
                    · Ricorda <?= e(remind_before_label($event['remind_before_minutes'] ?? 0, $event)) ?>
                    <?php if ((int) ($event['remind_all_day'] ?? 1) === 1): ?> · Tutto il giorno<?php endif; ?>
                    <?php if (!empty($event['location'])): ?> · <?= e($event['location']) ?><?php endif; ?>
                    <?php if (!empty($event['owner_name'])): ?> · <?= e($event['owner_name']) ?><?php endif; ?>
                  <?php endif; ?>
                </p>
                <?php if (!empty($event['description'])): ?><p><?= e($event['description']) ?></p><?php endif; ?>
              </div>
              <div class="row-actions list-row-actions">
                <?php
                  $recordViewKind = $isDeadline ? 'deadline' : 'event';
                  $recordViewId = (int) $event['id'];
                  require __DIR__ . '/record-view.php';
                ?>
                <?php if ($isDeadline): ?>
                  <?php if ((int) $event['user_id'] === (int) ($authUser['id'] ?? 0)): ?>
                    <a class="btn btn-ghost btn-sm btn-icon-only" href="/app/scadenze/<?= (int) $event['id'] ?>" title="Modifica" aria-label="Modifica"><?= icon('pencil', 'btn-icon') ?></a>
                    <a class="btn btn-ghost btn-sm btn-icon-only" href="/app/scadenze/<?= (int) $event['id'] ?>/duplica?to=calendario" title="Duplica" aria-label="Duplica"><?= icon('copy', 'btn-icon') ?></a>
                  <?php endif; ?>
                <?php else: ?>
                  <?php require __DIR__ . '/event-share.php'; ?>
                  <?php if ((int) $event['user_id'] === (int) ($authUser['id'] ?? 0)): ?>
                    <a class="btn btn-ghost btn-sm btn-icon-only" href="/app/avvenimenti/<?= (int) $event['id'] ?>" title="Modifica" aria-label="Modifica"><?= icon('pencil', 'btn-icon') ?></a>
                    <a class="btn btn-ghost btn-sm btn-icon-only" href="/app/avvenimenti/<?= (int) $event['id'] ?>/duplica" title="Duplica" aria-label="Duplica"><?= icon('copy', 'btn-icon') ?></a>
                    <form method="post" action="/app/avvenimenti/<?= (int) $event['id'] ?>/elimina" data-confirm="Eliminare questo avvenimento?">
                      <?= csrf_field() ?>
                      <input type="hidden" name="vista" value="settimanale">
                      <input type="hidden" name="settimana" value="<?= e($weekStart) ?>">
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
  <?php endforeach; ?>

  <form class="form" id="event-form" hidden method="post" action="/app/avvenimenti" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="vista" value="settimanale">
    <input type="hidden" name="settimana" value="<?= e($weekStart) ?>">
    <input type="hidden" name="chi" value="<?= e((string) $chi) ?>">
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
        $personFieldId = 'week-interested';
        $shareFieldId = 'week-share';
        require __DIR__ . '/event-person.php';
      ?>
      <div class="field"><label>Colore</label><input type="color" name="color" value="#1F5C45"></div>
      <div class="field"><label><input type="checkbox" name="all_day"> Tutto il giorno</label></div>
      <div class="field"><label for="week-cost-center">Centro di costo</label><input id="week-cost-center" name="cost_center" maxlength="120" value="<?= e((string) ($old['cost_center'] ?? '')) ?>" placeholder="Es. sede, progetto, reparto…"></div>
      <div class="field field-span"><label>Note</label><textarea name="description"></textarea></div>
      <?php
        $urlFieldId = 'week-url';
        $urlValue = (string) ($old['url'] ?? '');
        $urlReadOnly = false;
        $urlError = (string) ((is_array($errors ?? null) ? ($errors['url'] ?? '') : ''));
        require __DIR__ . '/record-url.php';
      ?>
      <?php
        $remindState = event_remind_form_state(is_array($old ?? null) ? $old : [], null, $hasOld);
        $remindValue = $remindState['remindValue'];
        $remindFrom = $remindState['remindFrom'];
        $remindTo = $remindState['remindTo'];
        $remindAllDay = $remindState['remindAllDay'];
        $remindAllowRange = true;
        $showRemindAllDay = true;
        $remindFieldId = 'week-remind';
        require __DIR__ . '/remind-before.php';
      ?>
      <?php
        $attachments = [];
        $attachmentInputId = 'week-event-attachments';
        $attachmentCanEdit = true;
        $attachmentHref = null;
        require __DIR__ . '/record-attachments.php';
      ?>
    </div>
    <button class="btn btn-primary" type="submit"><?= icon('check', 'btn-icon') ?> Crea</button>
  </form>
</section>
