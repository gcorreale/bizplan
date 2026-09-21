<?php
$byDay = [];
foreach ($events as $event) {
    $day = (int) date('j', strtotime((string) $event['start_at']) ?: time());
    $byDay[$day][] = $event;
}
$week = ['Lun','Mar','Mer','Gio','Ven','Sab','Dom'];
?>
<section class="card">
  <form class="inline" method="get">
    <div class="field"><label>Anno</label><input type="number" name="year" value="<?= (int) $year ?>"></div>
    <div class="field"><label>Mese</label><input type="number" name="month" min="1" max="12" value="<?= (int) $month ?>"></div>
    <button class="btn btn-ghost" type="submit">Vai</button>
  </form>
</section>
<section class="card" style="margin-top:18px">
  <div class="calendar">
    <?php foreach ($week as $w): ?><div class="cal-head"><?= e($w) ?></div><?php endforeach; ?>
    <?php for ($i = 1; $i < $startWeekday; $i++): ?><div></div><?php endfor; ?>
    <?php for ($d = 1; $d <= $daysInMonth; $d++): ?>
      <div class="cal-cell">
        <strong><?= $d ?></strong>
        <?php foreach ($byDay[$d] ?? [] as $event): ?>
          <div class="chip" style="background: <?= e($event['color']) ?>"><?= e($event['title']) ?></div>
        <?php endforeach; ?>
      </div>
    <?php endfor; ?>
  </div>
</section>
<section class="card" style="margin-top:18px">
  <h2>Nuovo avvenimento</h2>
  <form class="form" method="post" action="/app/avvenimenti">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field"><label>Titolo</label><input name="title" required></div>
      <div class="field"><label>Luogo</label><input name="location"></div>
      <div class="field"><label>Inizio</label><input type="datetime-local" name="start_at" required></div>
      <div class="field"><label>Fine</label><input type="datetime-local" name="end_at"></div>
      <div class="field">
        <label>Membro</label>
        <select name="member_id">
          <option value="">Tutta la famiglia</option>
          <?php foreach ($members as $member): ?>
            <option value="<?= (int) $member['id'] ?>"><?= e($member['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label>Colore</label><input type="color" name="color" value="#1F5C45"></div>
      <div class="field"><label><input type="checkbox" name="all_day"> Tutto il giorno</label></div>
      <div class="field"><label>Note</label><textarea name="description"></textarea></div>
    </div>
    <button class="btn btn-primary" type="submit">Crea</button>
  </form>
</section>
<section class="card" style="margin-top:18px">
  <h2>Elenco</h2>
  <?php foreach ($events as $event): ?>
    <p>
      <strong><?= e($event['title']) ?></strong> — <?= e($event['start_at']) ?>
      <form method="post" action="/app/avvenimenti/<?= (int) $event['id'] ?>/elimina" data-confirm="Eliminare l'evento?"><?= csrf_field() ?>
        <button class="btn btn-ghost btn-sm" type="submit">Elimina</button>
      </form>
    </p>
  <?php endforeach; ?>
</section>
