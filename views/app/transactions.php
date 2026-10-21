<?php
$filters = $filters ?? ['type' => '', 'from' => '', 'to' => '', 'user_id' => 0, 'q' => '', 'sort' => 'occurred_on', 'dir' => 'desc', 'when' => '', 'category' => ''];
$categoryNames = $categoryNames ?? [];
$today = date('Y-m-d');
$shownIncome = 0.0;
$shownExpense = 0.0;
$shownSavings = 0.0;
$shownWithdrawals = 0.0;
$plannedExpense = 0.0;
$piggyEnabled = !empty($piggyEnabled);
foreach ($items as $tx) {
    $planned = ($tx['occurred_on'] ?? '') > $today;
    if ($tx['type'] === 'income') {
        $shownIncome += (float) $tx['amount'];
    } elseif ($tx['type'] === 'expense') {
        $shownExpense += (float) $tx['amount'];
        if ($planned) {
            $plannedExpense += (float) $tx['amount'];
        }
    } elseif ($tx['type'] === 'savings') {
        $shownSavings += (float) $tx['amount'];
    } elseif ($tx['type'] === 'withdrawal') {
        $shownWithdrawals += (float) $tx['amount'];
    }
}
$sort = $filters['sort'] ?? 'occurred_on';
$dir = ($filters['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
$sortHref = static function (string $column) use ($filters, $sort, $dir): string {
    $next = ($sort === $column && $dir === 'asc') ? 'desc' : 'asc';
    $query = [
        'type' => $filters['type'] ?? '',
        'from' => $filters['from'] ?? '',
        'to' => $filters['to'] ?? '',
        'user_id' => (string) (int) ($filters['user_id'] ?? 0),
        'q' => $filters['q'] ?? '',
        'when' => $filters['when'] ?? '',
        'categoria' => $filters['category'] ?? '',
        'sort' => $column,
        'dir' => $next,
    ];
    $query = array_filter($query, static fn ($value) => $value !== '');
    return '/app/movimenti?' . http_build_query($query);
};
$sortHead = static function (string $column, string $label) use ($sort, $dir, $sortHref): string {
    $class = 'sort-link' . ($sort === $column ? ' is-' . $dir : '');
    return '<a class="' . $class . '" href="' . e($sortHref($column)) . '">'
        . e($label)
        . '<span class="sort-arrows" aria-hidden="true"><span class="sort-up">▲</span><span class="sort-down">▼</span></span></a>';
};
?>
<div class="page-action">
  <a class="btn btn-ghost" href="/app/movimenti/nuovo?prevista=1"><?= icon('clock', 'btn-icon') ?> Spesa futura</a>
  <a class="btn btn-accent" href="/app/movimenti/nuovo"><?= icon('plus', 'btn-icon') ?> Nuovo movimento</a>
</div>
<section class="card">
  <div class="section-head">
    <h2>Filtra movimenti</h2>
    <p class="muted">Entrate <?= e(money($shownIncome)) ?> · Uscite <?= e(money($shownExpense)) ?><?php if ($plannedExpense > 0): ?> · di cui previste <?= e(money($plannedExpense)) ?><?php endif; ?><?php if ($piggyEnabled): ?> · Salvadanaio <?= e(money($shownSavings - $shownWithdrawals)) ?><?php if ($shownWithdrawals > 0): ?> · prelievi <?= e(money($shownWithdrawals)) ?><?php endif; ?><?php endif; ?></p>
  </div>
  <form class="filters" method="get" action="/app/movimenti">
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
    <h2>Movimenti</h2>
  </div>
  <?php if (empty($items)): ?>
    <p class="muted">Nessun movimento con questi filtri.</p>
  <?php else: ?>
  <table class="table">
    <thead>
      <tr>
        <th><?= $sortHead('occurred_on', 'Data') ?></th>
        <th><?= $sortHead('description', 'Descrizione') ?></th>
        <th><?= $sortHead('owner', 'Chi') ?></th>
        <th><?= $sortHead('account', 'Conto') ?></th>
        <th><?= $sortHead('amount', 'Importo') ?></th>
        <th></th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($items as $tx): ?>
      <tr>
        <td><?= e($tx['occurred_on']) ?><?php if (($tx['occurred_on'] ?? '') > $today): ?> <span class="tx-badge">Prevista</span><?php endif; ?></td>
        <td><?= e($tx['description'] ?: $tx['category_name'] ?: movement_label((string) $tx['type'])) ?><?php if (in_array($tx['type'], ['transfer', 'savings', 'withdrawal'], true)): ?> <span class="tx-badge"><?= e(movement_label((string) $tx['type'])) ?></span><?php endif; ?><?php if ((int) ($tx['hide_from_family'] ?? 0) === 1): ?> <span class="tx-badge">Nascosto</span><?php endif; ?></td>
        <td><?= e($tx['owner_name'] ?? '') ?></td>
        <td><?= e(movement_place($tx)) ?></td>
        <?php $cashOut = (int) ($tx['to_cash'] ?? 0) === 1; ?>
        <td class="<?= e(movement_amount_class((string) $tx['type'], $cashOut)) ?>"><?= e(movement_amount_prefix((string) $tx['type'], $cashOut)) ?><?= e(money((float) $tx['amount'])) ?></td>
        <td>
          <?php if ((int) $tx['user_id'] === (int) ($authUser['id'] ?? 0)): ?>
          <div class="row-actions">
            <a class="btn btn-ghost btn-sm" href="/app/movimenti/<?= (int) $tx['id'] ?>"><?= icon('pencil', 'btn-icon') ?> Modifica</a>
            <form method="post" action="/app/movimenti/<?= (int) $tx['id'] ?>/elimina" data-confirm="Eliminare il movimento?">
              <?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit"><?= icon('trash', 'btn-icon') ?> Elimina</button>
            </form>
          </div>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>
