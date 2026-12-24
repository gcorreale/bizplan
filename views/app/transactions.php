<?php
$filters = $filters ?? ['type' => '', 'from' => '', 'to' => '', 'user_id' => 0, 'q' => '', 'sort' => 'occurred_on', 'dir' => 'desc', 'when' => '', 'category' => ''];
$categoryNames = $categoryNames ?? [];
$today = date('Y-m-d');
$shownIncome = 0.0;
$shownExpense = 0.0;
$shownTransfer = 0.0;
$shownSavings = 0.0;
$shownWithdrawals = 0.0;
$plannedExpense = 0.0;
$piggyEnabled = !empty($piggyEnabled);
foreach ($items as $tx) {
    $planned = ($tx['occurred_on'] ?? '') > $today;
    $amount = (float) $tx['amount'];
    if ($tx['type'] === 'income') {
        $shownIncome += $amount;
    } elseif ($tx['type'] === 'expense') {
        $shownExpense += $amount;
        if ($planned) {
            $plannedExpense += $amount;
        }
    } elseif ($tx['type'] === 'transfer') {
        $shownTransfer += $amount;
    } elseif ($tx['type'] === 'savings') {
        $shownSavings += $amount;
    } elseif ($tx['type'] === 'withdrawal') {
        $shownWithdrawals += $amount;
    }
}
$sort = $filters['sort'] ?? 'occurred_on';
$dir = ($filters['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
$currentUserId = (int) ($currentUserId ?? ($authUser['id'] ?? 0));
$listQuery = [
    'type' => $filters['type'] ?? '',
    'from' => $filters['from'] ?? '',
    'to' => $filters['to'] ?? '',
    'user_id' => (string) (int) ($filters['user_id'] ?? 0),
    'q' => $filters['q'] ?? '',
    'when' => $filters['when'] ?? '',
    'categoria' => $filters['category'] ?? '',
    'sort' => $sort,
    'dir' => $dir,
];
$listQuery = array_filter($listQuery, static fn ($value) => $value !== '');
$listUrl = '/app/movimenti' . ($listQuery !== [] ? '?' . http_build_query($listQuery) : '');
$withReturn = static function (string $path) use ($listUrl): string {
    if ($listUrl === '/app/movimenti') {
        return $path;
    }

    return $path . '?' . http_build_query(['to' => $listUrl]);
};
$sortHref = static function (string $column) use ($listQuery, $sort, $dir): string {
    $next = ($sort === $column && $dir === 'asc') ? 'desc' : 'asc';
    $query = $listQuery;
    $query['sort'] = $column;
    $query['dir'] = $next;
    $query = array_filter($query, static fn ($value) => $value !== '');

    return '/app/movimenti?' . http_build_query($query);
};
$sortHead = static function (string $column, string $label) use ($sort, $dir, $sortHref): string {
    $class = 'sort-link' . ($sort === $column ? ' is-' . $dir : '');
    return '<a class="' . $class . '" href="' . e($sortHref($column)) . '">'
        . e($label)
        . '<span class="sort-arrows" aria-hidden="true"><span class="sort-up">▲</span><span class="sort-down">▼</span></span></a>';
};
$exportHref = '/app/movimenti/export' . ($listQuery !== [] ? '?' . http_build_query($listQuery) : '');
$newHref = $withReturn('/app/movimenti/nuovo');
$plannedHref = $newHref . (str_contains($newHref, '?') ? '&' : '?') . 'prevista=1';
$manageCount = 0;
foreach ($items as $tx) {
    if (company_can_manage($tx, 'transactions', $currentUserId)) {
        $manageCount++;
    }
}
$chartSeries = is_array($chartSeries ?? null) ? $chartSeries : [];
$chartStatus = is_array($chartStatus ?? null) ? $chartStatus : [];
$hasTxFilters = ($filters['type'] ?? '') !== ''
    || ($filters['from'] ?? '') !== ''
    || ($filters['to'] ?? '') !== ''
    || (int) ($filters['user_id'] ?? 0) > 0
    || ($filters['q'] ?? '') !== ''
    || ($filters['when'] ?? '') !== ''
    || ($filters['category'] ?? '') !== '';
?>
<?php $printUrl = (string) ($printUrl ?? '/app/movimenti?stampa=1'); ?>
<div class="page-action">
  <a class="btn btn-ghost" href="<?= e($printUrl) ?>" data-print-sheet data-print-form="#movimenti-filters"><?= icon('print', 'btn-icon') ?> Stampa</a>
  <a class="btn btn-ghost" href="<?= e($exportHref) ?>"><?= icon('download', 'btn-icon') ?> Esporta Excel</a>
  <a class="btn btn-ghost" href="<?= e($plannedHref) ?>"><?= icon('clock', 'btn-icon') ?> Spesa futura</a>
  <a class="btn btn-accent" href="<?= e($newHref) ?>"><?= icon('plus', 'btn-icon') ?> Nuovo movimento</a>
</div>
<section class="card chart-panel" data-chart-panel="prima-nota" style="margin-bottom:18px">
  <div class="section-head chart-panel-head">
    <div>
      <h2>Andamento</h2>
      <p class="muted">Andamento della prima nota filtrata<?= $hasTxFilters ? ' (filtri attivi)' : '' ?>.</p>
    </div>
    <?php $chartKey = 'prima-nota'; require __DIR__ . '/../partials/chart-panel-toggle.php'; ?>
  </div>
  <div data-chart-body id="chart-body-prima-nota">
    <div class="grid-2 chart-panel-grid">
      <div>
        <h3 class="chart-subhead">Entrate e uscite per mese</h3>
        <?php
          $points = [];
          foreach ($chartSeries as $row) {
              $points[] = [
                  'label' => (string) ($row['label'] ?? ''),
                  'a' => (float) ($row['a'] ?? 0),
                  'b' => (float) ($row['b'] ?? 0),
              ];
          }
          $labelA = 'Entrate';
          $labelB = 'Uscite';
          $aria = 'Andamento entrate e uscite filtrate per mese';
          $dual = true;
          $formatValue = static fn (float $v): string => money($v);
          require __DIR__ . '/../partials/line-trend-chart.php';
        ?>
      </div>
      <div>
        <h3 class="chart-subhead">Ripartizione per tipo</h3>
        <?php if ($chartStatus === []): ?>
          <p class="muted">Nessun movimento con i filtri attuali.</p>
        <?php else:
          $slices = $chartStatus;
          $aria = 'Ripartizione per tipo della prima nota filtrata';
          $formatValue = static fn (float $v): string => money($v);
          require __DIR__ . '/../partials/pie-chart.php';
        endif; ?>
      </div>
    </div>
  </div>
</section>
<section class="card">
  <div class="section-head">
    <h2>Filtra la prima nota</h2>
    <p class="muted">Entrate <?= e(money($shownIncome)) ?> · Uscite <?= e(money($shownExpense)) ?><?php if ($plannedExpense > 0): ?> · di cui previste <?= e(money($plannedExpense)) ?><?php endif; ?> · Trasferimenti <?= e(money($shownTransfer)) ?><?php if ($piggyEnabled): ?> · Salvadanaio <?= e(money($shownSavings - $shownWithdrawals)) ?><?php if ($shownWithdrawals > 0): ?> · prelievi <?= e(money($shownWithdrawals)) ?><?php endif; ?><?php endif; ?></p>
  </div>
  <form id="movimenti-filters" class="filters" method="get" action="/app/movimenti">
    <input type="hidden" name="sort" value="<?= e($sort) ?>">
    <input type="hidden" name="dir" value="<?= e($dir) ?>">
    <div class="pills">
      <?php
      $typePills = ['' => 'Tutti', 'income' => 'Entrate', 'expense' => 'Uscite', 'transfer' => 'Trasferimenti'];
      if ($piggyEnabled) {
          $typePills['savings'] = 'Inserisci in salvadanaio';
          $typePills['withdrawal'] = 'Prelievo da salvadanaio';
      }
      foreach ($typePills as $value => $label): ?>
        <label class="pill <?= ($filters['type'] ?? '') === $value ? 'is-on' : '' ?>">
          <input type="radio" name="type" value="<?= e($value) ?>" <?= ($filters['type'] ?? '') === $value ? 'checked' : '' ?>>
          <?= e($label) ?>
        </label>
      <?php endforeach; ?>
    </div>
    <div class="pills">
      <?php foreach (['' => 'Tutte le date', 'avvenuti' => 'Già avvenuti', 'previsti' => 'Previsti'] as $value => $label): ?>
        <label class="pill <?= ($filters['when'] ?? '') === $value ? 'is-on' : '' ?>">
          <input type="radio" name="when" value="<?= e($value) ?>" <?= ($filters['when'] ?? '') === $value ? 'checked' : '' ?>>
          <?= e($label) ?>
        </label>
      <?php endforeach; ?>
    </div>
    <div class="grid-2">
      <div class="field"><label>Dal</label><input type="date" name="from" value="<?= e($filters['from'] ?? '') ?>"></div>
      <div class="field"><label>Al</label><input type="date" name="to" value="<?= e($filters['to'] ?? '') ?>"></div>
      <div class="field">
        <label>Componente</label>
        <select name="user_id">
          <option value="0" <?= (int) ($filters['user_id'] ?? 0) === 0 ? 'selected' : '' ?>>Tutti</option>
          <?php foreach ($shared as $person): ?>
            <option value="<?= (int) $person['id'] ?>" <?= (int) ($filters['user_id'] ?? 0) === (int) $person['id'] ? 'selected' : '' ?>><?= e($person['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="mov-categoria">Categoria</label>
        <select id="mov-categoria" name="categoria">
          <option value="">Tutte le categorie</option>
          <?php foreach ($categoryNames as $name): ?>
            <option value="<?= e($name) ?>" <?= ($filters['category'] ?? '') === $name ? 'selected' : '' ?>><?= e($name) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label>Cerca</label><input name="q" value="<?= e($filters['q'] ?? '') ?>" placeholder="Descrizione"></div>
    </div>
    <div class="row-actions">
      <button class="btn btn-primary btn-sm" type="submit"><?= icon('sliders', 'btn-icon') ?> Applica filtri</button>
      <a class="btn btn-ghost btn-sm" href="/app/movimenti"><?= icon('undo', 'btn-icon') ?> Azzera</a>
    </div>
  </form>
</section>

<section class="card" style="margin-top:18px">
  <div class="section-head">
    <h2>Prima nota</h2>
  </div>
  <?php if (empty($items)): ?>
    <p class="muted">Nessun movimento con questi filtri.</p>
  <?php else: ?>
  <?php if ($manageCount > 0): ?>
  <form method="post" action="/app/movimenti/massive" data-tx-bulk>
  <?= csrf_field() ?>
  <input type="hidden" name="to" value="<?= e($listUrl) ?>">
  <div class="deadline-bulk-bar tx-bulk-bar">
    <label class="check">
      <input type="checkbox" data-tx-select-all>
      Seleziona tutti
    </label>
    <button class="btn btn-ghost btn-sm" type="submit" name="azione" value="elimina" data-confirm="Spostare nel cestino i movimenti selezionati?" data-tx-bulk-delete><?= icon('trash', 'btn-icon') ?> Elimina</button>
    <span class="muted" data-tx-bulk-count>Nessun movimento selezionato</span>
  </div>
  <?php endif; ?>
  <table class="table table-movements">
    <thead>
      <tr>
        <?php if ($manageCount > 0): ?><th class="tx-pick-col"><span class="sr-only">Seleziona</span></th><?php endif; ?>
        <th><?= $sortHead('occurred_on', 'Data') ?></th>
        <th><?= $sortHead('description', 'Descrizione') ?></th>
        <th><?= $sortHead('owner', 'Chi') ?></th>
        <th><?= $sortHead('account', 'Conto') ?></th>
        <th class="num"><?= $sortHead('amount', 'Entrate') ?></th>
        <th class="num">Uscite</th>
        <th class="num">Trasferimenti</th>
        <?php if ($piggyEnabled): ?><th class="num">Salvadanaio</th><?php endif; ?>
        <th></th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($items as $tx):
      $type = (string) $tx['type'];
      $cashOut = (int) ($tx['to_cash'] ?? 0) === 1;
      $amount = (float) $tx['amount'];
      $formatted = movement_amount_prefix($type, $cashOut) . money($amount);
      $amountClass = movement_amount_class($type, $cashOut);
      $canManage = company_can_manage($tx, 'transactions', $currentUserId);
    ?>
      <tr>
        <?php if ($manageCount > 0): ?>
        <td class="tx-pick-col">
          <?php if ($canManage): ?>
            <input
              type="checkbox"
              name="ids[]"
              value="<?= (int) $tx['id'] ?>"
              aria-label="Seleziona movimento del <?= e((string) ($tx['occurred_on'] ?? '')) ?>"
              data-tx-pick
            >
          <?php endif; ?>
        </td>
        <?php endif; ?>
        <td><?= e($tx['occurred_on']) ?><?php if (($tx['occurred_on'] ?? '') > $today): ?> <span class="tx-badge">Prevista</span><?php endif; ?></td>
        <td><?= e($tx['description'] ?: $tx['category_name'] ?: movement_label($type)) ?><?php if (payment_method_label((string) ($tx['payment_method'] ?? '')) !== ''): ?> <span class="tx-badge"><?= e(payment_method_label((string) $tx['payment_method'])) ?></span><?php endif; ?><?php if (in_array($type, ['transfer', 'savings', 'withdrawal'], true)): ?> <span class="tx-badge"><?= e(movement_label($type)) ?></span><?php endif; ?><?php if ((int) ($tx['hide_from_family'] ?? 0) === 1): ?> <span class="tx-badge">Nascosto</span><?php endif; ?></td>
        <td><?= e($tx['owner_name'] ?? '') ?></td>
        <td><?= e(movement_place($tx)) ?></td>
        <td class="num<?= $type === 'income' ? ' ' . e($amountClass) : '' ?>"><?= $type === 'income' ? e($formatted) : '' ?></td>
        <td class="num<?= $type === 'expense' ? ' ' . e($amountClass) : '' ?>"><?= $type === 'expense' ? e($formatted) : '' ?></td>
        <td class="num"><?= $type === 'transfer' ? e(money($amount)) : '' ?></td>
        <?php if ($piggyEnabled): ?>
          <td class="num<?= in_array($type, ['savings', 'withdrawal'], true) && $amountClass !== '' ? ' ' . e($amountClass) : '' ?>"><?= in_array($type, ['savings', 'withdrawal'], true) ? e($formatted) : '' ?></td>
        <?php endif; ?>
        <td>
          <div class="row-actions list-row-actions">
            <?php
              $recordViewKind = 'transaction';
              $recordViewId = (int) $tx['id'];
              require __DIR__ . '/../partials/record-view.php';
            ?>
            <?php if ($canManage): ?>
            <a class="btn btn-ghost btn-sm btn-icon-only" href="<?= e($withReturn('/app/movimenti/' . (int) $tx['id'])) ?>" title="Modifica" aria-label="Modifica"><?= icon('pencil', 'btn-icon') ?></a>
            <a class="btn btn-ghost btn-sm btn-icon-only" href="<?= e($withReturn('/app/movimenti/' . (int) $tx['id'] . '/duplica')) ?>" title="Duplica" aria-label="Duplica"><?= icon('copy', 'btn-icon') ?></a>
            <button class="btn btn-ghost btn-sm btn-icon-only" type="submit" formaction="/app/movimenti/<?= (int) $tx['id'] ?>/elimina" formmethod="post" data-confirm="Eliminare il movimento?" title="Elimina" aria-label="Elimina"><?= icon('trash', 'btn-icon') ?></button>
            <?php endif; ?>
          </div>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot>
      <tr>
        <th colspan="<?= $manageCount > 0 ? 5 : 4 ?>">Totali</th>
        <th class="num amt-in"><?= $shownIncome > 0 ? e('+' . money($shownIncome)) : e(money(0)) ?></th>
        <th class="num amt-out"><?= $shownExpense > 0 ? e('−' . money($shownExpense)) : e(money(0)) ?></th>
        <th class="num"><?= e(money($shownTransfer)) ?></th>
        <?php if ($piggyEnabled):
          $piggyNet = $shownSavings - $shownWithdrawals;
          $piggyClass = $piggyNet > 0 ? ' amt-out' : ($piggyNet < 0 ? ' amt-in' : '');
          $piggyText = $piggyNet > 0
              ? '−' . money($piggyNet)
              : ($piggyNet < 0 ? '+' . money(abs($piggyNet)) : money(0));
        ?>
          <th class="num<?= $piggyClass ?>"><?= e($piggyText) ?></th>
        <?php endif; ?>
        <th></th>
      </tr>
    </tfoot>
  </table>
  <?php if ($manageCount > 0): ?>
  </form>
  <?php endif; ?>
  <?php endif; ?>
</section>
