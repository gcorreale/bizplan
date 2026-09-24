<?php
$byDay = [];
foreach ($events as $event) {
    $day = (int) date('j', strtotime((string) $event['start_at']) ?: time());
    $byDay[$day][] = $event;
}
$week = ['Lun', 'Mar', 'Mer', 'Gio', 'Ven', 'Sab', 'Dom'];
$monthNames = [1 => 'gennaio', 2 => 'febbraio', 3 => 'marzo', 4 => 'aprile', 5 => 'maggio', 6 => 'giugno', 7 => 'luglio', 8 => 'agosto', 9 => 'settembre', 10 => 'ottobre', 11 => 'novembre', 12 => 'dicembre'];
$monthLabel = ($monthNames[(int) $month] ?? '') . ' ' . (int) $year;
$isCurrentMonth = (int) $year === (int) date('Y') && (int) $month === (int) date('n');
$todayDay = $isCurrentMonth ? (int) date('j') : 0;
$selectedDay = (int) ($selectedDay ?? 0);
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
    <button class="btn btn-primary" type="button" data-new-event><?= icon('plus', 'btn-icon') ?> Nuovo avvenimento</button>
  </div>
  <div class="row-actions">
    <a class="btn btn-ghost btn-sm" href="/app/avvenimenti?year=<?= $prevYear ?>&month=<?= $prevMonth ?>"><?= icon('undo', 'btn-icon') ?> Mese precedente</a>
    <a class="btn btn-ghost btn-sm" href="/app/avvenimenti?year=<?= (int) date('Y') ?>&month=<?= (int) date('n') ?>&day=<?= (int) date('j') ?>"><?= icon('calendar', 'btn-icon') ?> Oggi</a>
    <a class="btn btn-ghost btn-sm" href="/app/avvenimenti?year=<?= $nextYear ?>&month=<?= $nextMonth ?>">Mese successivo</a>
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
        <p class="muted">Nessun avvenimento in questo giorno.</p>
      <?php else: ?>
        <ul class="day-events">
          <?php foreach ($dayEvents as $event): ?>
            <li>
              <span class="chip" style="background: <?= e($event['color']) ?>"><?= e($event['title']) ?></span>
              <div>
                <strong><?= e($event['title']) ?></strong>
                <p class="muted">
                  <?php if ((int) $event['all_day'] === 1): ?>
                    Tutto il giorno
                  <?php else: ?>
                    <?= e(date('H:i', strtotime((string) $event['start_at']) ?: time())) ?>
                    <?php if (!empty($event['end_at'])): ?> – <?= e(date('H:i', strtotime((string) $event['end_at']) ?: time())) ?><?php endif; ?>
                  <?php endif; ?>
                  <?php if (!empty($event['location'])): ?> · <?= e($event['location']) ?><?php endif; ?>
                  <?php if (!empty($event['owner_name'])): ?> · <?= e($event['owner_name']) ?><?php endif; ?>
                </p>
                <?php if (!empty($event['description'])): ?><p><?= e($event['description']) ?></p><?php endif; ?>
              </div>
              <?php if ((int) $event['user_id'] === (int) ($authUser['id'] ?? 0)): ?>
              <div class="row-actions">
                <a class="btn btn-ghost btn-sm" href="/app/avvenimenti/<?= (int) $event['id'] ?>"><?= icon('pencil', 'btn-icon') ?> Modifica</a>
                <form method="post" action="/app/avvenimenti/<?= (int) $event['id'] ?>/elimina" data-confirm="Eliminare questo avvenimento?">
                  <?= csrf_field() ?>
                  <button class="btn btn-ghost btn-sm" type="submit"><?= icon('trash', 'btn-icon') ?> Elimina</button>
                </form>
              </div>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <button class="btn btn-accent" type="button" data-show-form data-date="<?= e($iso) ?>"><?= icon('plus', 'btn-icon') ?> Nuovo appuntamento</button>
    </div>
  <?php endfor; ?>

  <form class="form" id="event-form" hidden method="post" action="/app/avvenimenti">
    <?= csrf_field() ?>
    <h3>Nuovo avvenimento</h3>
    <div class="grid-2">
      <div class="field"><label>Titolo</label><input name="title" required></div>
      <div class="field"><label>Luogo</label><input name="location"></div>
      <div class="field"><label>Inizio</label><input type="datetime-local" name="start_at" required></div>
      <div class="field"><label>Fine</label><input type="datetime-local" name="end_at"></div>
      <div class="field">
        <label>Persona collegata</label>
        <select name="member_id">
          <option value="">Nessuna</option>
          <?php foreach ($members as $member): ?>
            <option value="<?= (int) $member['id'] ?>"><?= e($member['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label>Colore</label><input type="color" name="color" value="#1F5C45"></div>
      <div class="field"><label><input type="checkbox" name="all_day"> Tutto il giorno</label></div>
      <div class="field"><label>Note</label><textarea name="description"></textarea></div>
    </div>
    <button class="btn btn-primary" type="submit"><?= icon('check', 'btn-icon') ?> Crea</button>
  </form>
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
        aria-label="<?= $d ?> <?= e($monthLabel) ?><?= $count ? ', ' . $count . ' avvenimenti' : '' ?>"
      >
        <strong><?= $d ?></strong>
        <?php if ($count): ?><span class="cal-count"><?= $count ?></span><?php endif; ?>
        <?php foreach (array_slice($byDay[$d] ?? [], 0, 2) as $event): ?>
          <span class="chip" style="background: <?= e($event['color']) ?>"><?= e($event['title']) ?></span>
        <?php endforeach; ?>
      </button>
    <?php endfor; ?>
  </div>
</section>
