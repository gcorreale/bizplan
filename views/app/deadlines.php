<?php
$items = $items ?? [];
$alerts = $alerts ?? [];
$today = $today ?? date('Y-m-d');
$currentUserId = (int) ($currentUserId ?? 0);
$showMonthTotal = !empty($showMonthTotal);
$month = (string) ($month ?? date('Y-m'));
$monthTotal = is_array($monthTotal ?? null) ? $monthTotal : ['total' => 0.0, 'count' => 0, 'with_amount' => 0];
$monthOptions = is_array($monthOptions ?? null) ? $monthOptions : [];
$soon = (new DateTimeImmutable($today))->modify('+7 days')->format('Y-m-d');
$statusOf = static function (array $row) use ($today, $soon): string {
    if ((int) ($row['is_active'] ?? 0) !== 1) {
        return 'off';
    }
    $due = (string) ($row['due_on'] ?? '');
    if ($due < $today) {
        return 'past';
    }
    if ($due === $today) {
        return 'today';
    }
    if ($due <= $soon) {
        return 'soon';
    }

    return 'ok';
};
$labels = ['past' => 'Passata', 'today' => 'Oggi', 'soon' => 'Vicina', 'ok' => 'In programma', 'off' => 'Disattivata'];
$monthNames = month_names_it();
[$my, $mm] = array_map('intval', explode('-', $month . '-01'));
$monthLabel = ($monthNames[$mm] ?? $month) . ' ' . $my;
?>
<div class="page-action">
  <a class="btn btn-accent" href="/app/scadenze/nuova"><?= icon('plus', 'btn-icon') ?> Nuova scadenza</a>
</div>

<section class="card">
  <form class="filters deadline-month-filter" method="get" action="/app/scadenze">
    <label class="check">
      <input type="checkbox" name="totale" value="1" <?= $showMonthTotal ? 'checked' : '' ?> data-deadline-totale>
      Totale mese
    </label>
    <?php if ($showMonthTotal): ?>
      <div class="field" style="margin:0;min-width:180px">
        <label for="deadline-mese">Mese</label>
        <select id="deadline-mese" name="mese" data-auto-submit>
          <?php foreach ($monthOptions as $opt): ?>
            <option value="<?= e($opt['value']) ?>" <?= $opt['value'] === $month ? 'selected' : '' ?>><?= e($opt['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>
  </form>
  <?php if ($showMonthTotal): ?>
    <div class="deadline-month-total">
      <span class="muted">Debiti da pagare · <?= e($monthLabel) ?></span>
      <strong><?= e(money((float) ($monthTotal['total'] ?? 0))) ?></strong>
      <span class="muted">
        <?= (int) ($monthTotal['count'] ?? 0) ?> scadenze attive
        <?php if ((int) ($monthTotal['with_amount'] ?? 0) !== (int) ($monthTotal['count'] ?? 0)): ?>
          · <?= (int) ($monthTotal['with_amount'] ?? 0) ?> con importo
        <?php endif; ?>
      </span>
    </div>
  <?php endif; ?>
</section>

<?php if ($alerts !== []): ?>
<section class="card alert-banner" style="margin-top:18px">
  <div class="section-head">
    <h2>
      <button class="alert-bell is-ringing" type="submit" form="mute-all-alerts" title="Disattiva allarmi" aria-label="Disattiva allarmi">
        <?= icon('bell', 'nav-icon') ?>
      </button>
      Allarmi attivi
    </h2>
    <form id="mute-all-alerts" method="post" action="/app/scadenze/silenzia">
      <?= csrf_field() ?>
      <input type="hidden" name="to" value="/app/scadenze">
      <button class="btn btn-ghost btn-sm" type="submit"><?= icon('bell-off', 'btn-icon') ?> Disattiva allarmi</button>
    </form>
  </div>
  <ul class="deadline-alerts">
    <?php foreach ($alerts as $row):
      $status = $statusOf($row);
      $days = deadline_days_left((string) $row['due_on'], $today);
      $pay = deadline_payment_label($row);
    ?>
      <li class="deadline-alert is-<?= e($status) ?>">
        <span class="chip" style="background: <?= e($row['color'] ?? '#C45C26') ?>"><?= e($labels[$status] ?? '') ?></span>
        <div>
          <strong><?= e($row['title']) ?></strong>
          <p class="muted">
            <?= e(date('d/m/Y', strtotime((string) $row['due_on']) ?: time())) ?>
            <span class="deadline-eta is-<?= e($status) ?>"><?= e(deadline_days_label($days)) ?></span>
            <?php if ($row['amount'] !== null && $row['amount'] !== ''): ?> · <?= e(money((float) $row['amount'])) ?><?php endif; ?>
            <?php if ($pay !== ''): ?> · <?= e($pay) ?><?php endif; ?>
          </p>
        </div>
        <?php if ((int) $row['user_id'] === $currentUserId): ?>
          <form method="post" action="/app/scadenze/<?= (int) $row['id'] ?>/silenzia">
            <?= csrf_field() ?>
            <button class="alert-bell is-ringing" type="submit" title="Disattiva allarme" aria-label="Disattiva allarme"><?= icon('bell', 'nav-icon') ?></button>
          </form>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<section class="card" style="margin-top:18px">
  <div class="section-head">
    <h2><?= $showMonthTotal ? 'Scadenze di ' . e($monthLabel) : 'Elenco scadenze' ?></h2>
    <p class="muted">Compare anche nel <a href="/app/avvenimenti">calendario</a>. Puoi modificare o disattivare ogni voce.</p>
  </div>
  <?php if ($items === []): ?>
    <p class="muted"><?= $showMonthTotal ? 'Nessuna scadenza in questo mese.' : 'Nessuna scadenza.' ?> <a href="/app/scadenze/nuova">Aggiungine una</a>.</p>
  <?php else: ?>
    <ul class="deadline-list">
      <?php foreach ($items as $row):
        $status = $statusOf($row);
        $mine = (int) $row['user_id'] === $currentUserId;
        $dueLabel = date('d/m/Y', strtotime((string) $row['due_on']) ?: time());
        $days = deadline_days_left((string) $row['due_on'], $today);
        $pay = deadline_payment_label($row);
      ?>
        <li class="deadline-row is-<?= e($status) ?>">
          <span class="deadline-dot" style="background: <?= e($row['color'] ?? '#C45C26') ?>"></span>
          <div class="deadline-main">
            <strong><?= e($row['title']) ?></strong>
            <p class="muted">
              <?= e($dueLabel) ?>
              <span class="deadline-eta is-<?= e($status) ?>"><?= e(deadline_days_label($days)) ?></span>
              · <?= e($labels[$status] ?? '') ?>
              · Ricorda <?= e(remind_before_label($row['remind_before_minutes'] ?? 0)) ?>
              <?php if ($row['amount'] !== null && $row['amount'] !== ''): ?> · <?= e(money((float) $row['amount'])) ?><?php endif; ?>
              <?php if ($pay !== ''): ?> · <?= e($pay) ?><?php endif; ?>
              <?php if (!empty($row['owner_name']) && (int) $row['user_id'] !== $currentUserId): ?> · <?= e($row['owner_name']) ?><?php endif; ?>
              <?php if ((int) ($row['shared_with_family'] ?? 0) === 1 && $mine): ?> · Condivisa<?php endif; ?>
            </p>
            <?php if (!empty($row['description'])): ?><p><?= e($row['description']) ?></p><?php endif; ?>
          </div>
          <?php if ($mine && (int) ($row['is_active'] ?? 0) === 1 && (int) ($row['alert_muted'] ?? 0) === 0 && in_array($status, ['past', 'today', 'soon'], true)): ?>
            <form method="post" action="/app/scadenze/<?= (int) $row['id'] ?>/silenzia">
              <?= csrf_field() ?>
              <button class="alert-bell is-ringing" type="submit" title="Disattiva allarme" aria-label="Disattiva allarme"><?= icon('bell', 'nav-icon') ?></button>
            </form>
          <?php elseif ($mine && (int) ($row['alert_muted'] ?? 0) === 1 && (int) ($row['is_active'] ?? 0) === 1): ?>
            <span class="alert-bell is-muted" title="Allarme disattivato" aria-hidden="true"><?= icon('bell-off', 'nav-icon') ?></span>
          <?php endif; ?>
          <?php if ($mine): ?>
            <div class="row-actions">
              <a class="btn btn-ghost btn-sm" href="/app/scadenze/<?= (int) $row['id'] ?>"><?= icon('pencil', 'btn-icon') ?> Modifica</a>
              <form method="post" action="/app/scadenze/<?= (int) $row['id'] ?>/attiva">
                <?= csrf_field() ?>
                <button class="btn btn-ghost btn-sm" type="submit">
                  <?= icon((int) ($row['is_active'] ?? 0) === 1 ? 'close' : 'check', 'btn-icon') ?>
                  <?= (int) ($row['is_active'] ?? 0) === 1 ? 'Disattiva' : 'Riattiva' ?>
                </button>
              </form>
              <form method="post" action="/app/scadenze/<?= (int) $row['id'] ?>/elimina" data-confirm="Eliminare questa scadenza?">
                <?= csrf_field() ?>
                <button class="btn btn-ghost btn-sm" type="submit"><?= icon('trash', 'btn-icon') ?> Elimina</button>
              </form>
            </div>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
