<?php
$filters = is_array($filters ?? null) ? $filters : ['from' => '', 'to' => '', 'user_id' => 0, 'q' => '', 'subject' => '', 'cost_centers' => [], 'supplier' => '', 'status' => ''];
$items = is_array($items ?? null) ? $items : [];
$filtered = is_array($filtered ?? null) ? $filtered : $items;
$shared = is_array($shared ?? null) ? $shared : [];
$subjects = is_array($subjects ?? null) ? $subjects : [];
$costCenters = is_array($costCenters ?? null) ? $costCenters : [];
$chosenCenters = array_values(array_filter(
    array_map(static fn ($name): string => trim((string) $name), is_array($filters['cost_centers'] ?? null) ? $filters['cost_centers'] : []),
    static fn (string $name): bool => $name !== ''
));
$chosenCentersKey = array_map('mb_strtolower', $chosenCenters);
$statusParams = ['open' => 'aperte', 'completed' => 'completate'];
$statusFilter = (string) ($filters['status'] ?? '');
$statusParam = $statusParams[$statusFilter] ?? '';
$perPage = (int) ($perPage ?? 25);
$page = max(1, (int) ($page ?? 1));
$totalRows = (int) ($totalRows ?? count($items));
$totalPages = max(1, (int) ($totalPages ?? 1));
$currentUserId = (int) ($currentUserId ?? 0);
$queryBase = array_filter([
    'from' => ($filters['from'] ?? '') !== '' ? (string) $filters['from'] : null,
    'to' => ($filters['to'] ?? '') !== '' ? (string) $filters['to'] : null,
    'user_id' => (int) ($filters['user_id'] ?? 0) > 0 ? (string) (int) $filters['user_id'] : null,
    'q' => ($filters['q'] ?? '') !== '' ? (string) $filters['q'] : null,
    'soggetto' => ($filters['subject'] ?? '') !== '' ? (string) $filters['subject'] : null,
    'centro_costo' => $chosenCenters !== [] ? $chosenCenters : null,
    'fornitore' => ($filters['supplier'] ?? '') !== '' ? (string) $filters['supplier'] : null,
    'stato' => $statusParam !== '' ? $statusParam : null,
    'per_page' => $perPage !== 25 ? (string) $perPage : null,
], static fn ($v) => $v !== null && $v !== '');
$pageHref = static function (int $target) use ($queryBase): string {
    $query = $queryBase;
    if ($target > 1) {
        $query['page'] = (string) $target;
    }

    return '/app/schede-contabili' . ($query !== [] ? '?' . http_build_query($query) : '');
};
$hasFilters = ($filters['from'] ?? '') !== ''
    || ($filters['to'] ?? '') !== ''
    || (int) ($filters['user_id'] ?? 0) > 0
    || ($filters['q'] ?? '') !== ''
    || ($filters['subject'] ?? '') !== ''
    || $chosenCenters !== []
    || ($filters['supplier'] ?? '') !== ''
    || $statusParam !== ''
    || $perPage !== 25;
$listUrl = $pageHref($page);
$withReturn = static function (string $path) use ($listUrl): string {
    if ($listUrl === '/app/schede-contabili') {
        return $path;
    }

    return $path . '?' . http_build_query(['to' => $listUrl]);
};
$mineCount = 0;
$manageCount = 0;
foreach ($items as $row) {
    if ((int) ($row['user_id'] ?? 0) === $currentUserId) {
        $mineCount++;
    }
    if (company_can_manage($row, 'ledgers', $currentUserId)) {
        $manageCount++;
    }
}
$shown = \App\Models\AccountingLedger::totals($filtered);
$sumKeys = \App\Models\AccountingLedger::SUM_AMOUNTS;
$printUrl = (string) ($printUrl ?? '/app/schede-contabili?stampa=1');
$fmtDate = static function (string $raw): string {
    if ($raw === '') {
        return '—';
    }
    $ts = strtotime($raw);

    return $ts ? date('d/m/Y', $ts) : $raw;
};
?>
<div class="page-action">
  <a class="btn btn-ghost" href="<?= e($printUrl) ?>" data-print-sheet data-print-form="#schede-filters"><?= icon('print', 'btn-icon') ?> Stampa</a>
  <a class="btn btn-accent" href="<?= e($withReturn('/app/schede-contabili/nuova')) ?>"><?= icon('plus', 'btn-icon') ?> Nuova Scheda contabile</a>
</div>

<section class="card">
  <div class="section-head">
    <h2>Filtra le schede contabili</h2>
    <p class="muted">Imponibile <?= e(money($shown['taxable_amount'])) ?> · Cassa <?= e(money($shown['pension_fund_amount'])) ?> · IVA <?= e(money($shown['vat_amount'])) ?> · Totale <?= e(money($shown['total_amount'])) ?> · Dare <?= e(money($shown['debit_amount'])) ?> · Avere <?= e(money($shown['credit_amount'])) ?> · Saldo <?= e(money($shown['balance'])) ?> · Ritenute <?= e(money($shown['withholding_amount'])) ?> · Netto <?= e(money($shown['net_amount'])) ?></p>
  </div>
  <form id="schede-filters" class="filters" method="get" action="/app/schede-contabili">
    <div class="grid-2">
      <div class="field"><label for="schede-from">Dal</label><input id="schede-from" type="date" name="from" value="<?= e($filters['from'] ?? '') ?>"></div>
      <div class="field"><label for="schede-to">Al</label><input id="schede-to" type="date" name="to" value="<?= e($filters['to'] ?? '') ?>"></div>
      <div class="field">
        <label for="schede-user">Componente</label>
        <select id="schede-user" name="user_id">
          <option value="0" <?= (int) ($filters['user_id'] ?? 0) === 0 ? 'selected' : '' ?>>Tutti</option>
          <?php foreach ($shared as $person): ?>
            <option value="<?= (int) $person['id'] ?>" <?= (int) ($filters['user_id'] ?? 0) === (int) $person['id'] ? 'selected' : '' ?>><?= e($person['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="schede-soggetto">Soggetto</label>
        <select id="schede-soggetto" name="soggetto">
          <option value="">Tutti i soggetti</option>
          <?php foreach ($subjects as $name): ?>
            <option value="<?= e($name) ?>" <?= ($filters['subject'] ?? '') === $name ? 'selected' : '' ?>><?= e($name) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field" data-cat-picker>
        <label for="schede-centro">Centri di costo</label>
        <select id="schede-centro" name="centro_costo[]" data-cat-add>
          <option value="">Aggiungi un centro di costo</option>
          <?php foreach ($costCenters as $name): ?>
            <option value="<?= e($name) ?>" <?= in_array(mb_strtolower((string) $name), $chosenCentersKey, true) ? 'hidden disabled' : '' ?>><?= e($name) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="pills cat-pills" data-cat-pills>
          <span class="cat-pills-all muted">Tutti i centri</span>
          <?php foreach ($chosenCenters as $name): ?>
            <span class="pill is-on cat-pill">
              <?= e($name) ?>
              <button type="button" data-cat-remove aria-label="Rimuovi <?= e($name) ?>">×</button>
              <input type="hidden" name="centro_costo[]" value="<?= e($name) ?>">
            </span>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="field">
        <label for="schede-fornitore">Fornitore</label>
        <select id="schede-fornitore" name="fornitore">
          <option value="">Tutti i fornitori</option>
          <?php foreach ($subjects as $name): ?>
            <option value="<?= e($name) ?>" <?= ($filters['supplier'] ?? '') === $name ? 'selected' : '' ?>><?= e($name) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="schede-stato">Stato</label>
        <select id="schede-stato" name="stato">
          <option value="" <?= $statusParam === '' ? 'selected' : '' ?>>Tutte (anche completate)</option>
          <option value="aperte" <?= $statusParam === 'aperte' ? 'selected' : '' ?>>Da completare</option>
          <option value="completate" <?= $statusParam === 'completate' ? 'selected' : '' ?>>Completate</option>
        </select>
      </div>
      <div class="field"><label for="schede-q">Cerca</label><input id="schede-q" name="q" value="<?= e($filters['q'] ?? '') ?>" placeholder="Soggetto, descrizione, note, pagamento o importo (es. 1.220,00)…"></div>
      <div class="field">
        <label for="schede-per-page">Risultati</label>
        <select id="schede-per-page" name="per_page">
          <?php foreach (per_page_choices() as $n): ?>
            <option value="<?= $n ?>" <?= $perPage === $n ? 'selected' : '' ?>><?= e(per_page_label($n)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="row-actions">
      <button class="btn btn-primary btn-sm" type="submit"><?= icon('sliders', 'btn-icon') ?> Applica filtri</button>
      <a class="btn btn-ghost btn-sm" href="/app/schede-contabili"><?= icon('undo', 'btn-icon') ?> Azzera</a>
    </div>
  </form>
  <p class="muted" style="margin:10px 0 0">
    <?php if ($totalRows > 0): ?>
      <?= $totalRows ?> risultat<?= $totalRows === 1 ? 'o' : 'i' ?>
      <?php if ($totalPages > 1): ?> · pagina <?= $page ?>/<?= $totalPages ?><?php endif; ?>
    <?php else: ?>
      Nessuna scheda<?= $hasFilters ? ' con questi filtri' : '' ?>.
    <?php endif; ?>
  </p>
</section>

<section class="card" style="margin-top:18px">
  <div class="section-head">
    <h2>Partitario</h2>
    <p class="muted">Raggruppato per soggetto, con saldo progressivo dare − avere.</p>
  </div>
  <?php if ($items === []): ?>
    <p class="muted">Nessuna scheda contabile con questi filtri.</p>
  <?php else: ?>
  <form method="post" action="/app/schede-contabili/massive" data-ledger-select>
  <?= csrf_field() ?>
  <input type="hidden" name="to" value="<?= e($listUrl) ?>">
  <div class="deadline-bulk-bar ledger-select-bar">
    <label class="check">
      <input type="checkbox" data-ledger-select-all>
      Seleziona tutte
    </label>
    <?php if ($manageCount > 0): ?>
      <button class="btn btn-ghost btn-sm" type="submit" name="azione" value="completa" data-confirm="Segnare come completate le schede contabili selezionate?"><?= icon('check', 'btn-icon') ?> Completa</button>
      <button class="btn btn-ghost btn-sm" type="submit" name="azione" value="riapri" data-confirm="Riaprire le schede contabili selezionate?"><?= icon('undo', 'btn-icon') ?> Riapri</button>
      <?php if ($mineCount > 0): ?>
        <button class="btn btn-ghost btn-sm" type="submit" name="azione" value="condividi" data-confirm="Condividere con l'azienda le schede contabili selezionate?"><?= icon('users', 'btn-icon') ?> Condividi con l'azienda</button>
        <button class="btn btn-ghost btn-sm" type="submit" name="azione" value="nascondi" data-confirm="Togliere la condivisione con l'azienda alle schede contabili selezionate?"><?= icon('user', 'btn-icon') ?> Non condividere</button>
      <?php endif; ?>
    <?php endif; ?>
    <span class="muted" data-ledger-sum-hint>Seleziona più righe per sommarne gli importi.</span>
    <span class="deadline-bulk-sum" data-ledger-sum-out hidden></span>
  </div>
  <div class="table-wrap ledger-table-wrap">
  <table class="table table-ledgers">
    <thead>
      <tr>
        <th class="ledger-pick-col"><span class="sr-only">Seleziona</span></th>
        <th>Data fattura</th>
        <th>Descrizione</th>
        <th class="num">Imponibile</th>
        <th class="num">Cassa</th>
        <th class="num">IVA</th>
        <th class="num">Totale fattura</th>
        <th class="num">Rit. %</th>
        <th class="num">Ritenuta</th>
        <th class="num">Netto</th>
        <th class="num">Dare</th>
        <th class="num">Avere</th>
        <th class="num">Saldo</th>
        <th class="num">gg incasso</th>
        <th>Descrizione pagamento</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
    <?php
      $currentSubject = null;
      $subjectTotals = \App\Models\AccountingLedger::totalsBySubject($filtered);
      $subjectLastId = \App\Models\AccountingLedger::lastIdsBySubject($filtered);
      $pageCount = count($items);
      foreach ($items as $rowIndex => $row):
        $subject = trim((string) ($row['subject'] ?? ''));
        $subjectKey = \App\Models\AccountingLedger::subjectKey($subject);
        if ($subject !== $currentSubject):
          $currentSubject = $subject;
    ?>
      <tr class="ledger-subject">
        <th colspan="16">Soggetto: <?= e($subject !== '' ? $subject : 'Senza soggetto') ?></th>
      </tr>
    <?php endif; ?>
    <?php
        $completed = (int) ($row['is_completed'] ?? 0) === 1;
        $canManage = company_can_manage($row, 'ledgers', $currentUserId);
    ?>
      <tr class="ledger-row<?= $completed ? ' is-done' : '' ?>">
        <td class="ledger-pick-col">
          <input
            type="checkbox"
            name="ids[]"
            value="<?= (int) $row['id'] ?>"
            aria-label="Seleziona scheda del <?= e($fmtDate((string) ($row['invoice_on'] ?? ''))) ?>"
            data-ledger-pick
            <?php foreach ($sumKeys as $key): ?>
              data-<?= e(str_replace('_', '-', $key)) ?>="<?= e(number_format((float) ($row[$key] ?? 0), 2, '.', '')) ?>"
            <?php endforeach; ?>
          >
        </td>
        <td><?= e($fmtDate((string) ($row['invoice_on'] ?? ''))) ?></td>
        <td>
          <span class="ledger-desc"><?= e((string) ($row['description'] ?? '')) ?></span>
          <?php if ($completed): ?>
            <span class="tx-badge is-done">Completata</span>
          <?php endif; ?>
          <?php
            $note = trim((string) ($row['notes'] ?? ''));
            if ($note !== ''):
          ?>
            <span class="ledger-note"><?= e(mb_strimwidth($note, 0, 90, '…')) ?></span>
          <?php endif; ?>
          <?php if (trim((string) ($row['cost_center'] ?? '')) !== ''): ?>
            <span class="tx-badge"><?= e((string) $row['cost_center']) ?></span>
          <?php endif; ?>
          <?php if ((int) ($row['hide_from_family'] ?? 0) === 1): ?>
            <span class="tx-badge">Nascosto</span>
          <?php endif; ?>
          <?php if ((int) ($row['user_id'] ?? 0) !== $currentUserId && trim((string) ($row['owner_name'] ?? '')) !== ''): ?>
            <span class="muted"> · <?= e((string) $row['owner_name']) ?></span>
          <?php endif; ?>
        </td>
        <td class="num"><?= e(money((float) ($row['taxable_amount'] ?? 0))) ?></td>
        <td class="num"><?= e(money((float) ($row['pension_fund_amount'] ?? 0))) ?><?php if ((float) ($row['pension_fund_percent'] ?? 0) > 0): ?><span class="ledger-note"><?= e(format_amount_it((float) $row['pension_fund_percent'])) ?>%</span><?php endif; ?></td>
        <td class="num"><?= e(money((float) ($row['vat_amount'] ?? 0))) ?></td>
        <td class="num"><?= e(money((float) ($row['total_amount'] ?? 0))) ?></td>
        <td class="num"><?= e(format_amount_it((float) ($row['withholding_percent'] ?? 0))) ?>%</td>
        <td class="num"><?= e(money((float) ($row['withholding_amount'] ?? 0))) ?></td>
        <td class="num"><?= e(money((float) ($row['net_amount'] ?? 0))) ?></td>
        <td class="num"><?= e(money((float) ($row['debit_amount'] ?? 0))) ?></td>
        <td class="num"><?= e(money((float) ($row['credit_amount'] ?? 0))) ?></td>
        <td class="num"><?= e(money((float) ($row['balance'] ?? 0))) ?></td>
        <td class="num"><?= ($row['collection_days'] ?? null) === null || $row['collection_days'] === '' ? '—' : e((string) (int) $row['collection_days']) ?></td>
        <td><?= e((string) ($row['payment_description'] ?? '')) ?></td>
        <td class="ledger-actions-col">
          <div class="row-actions ledger-row-actions">
            <?php
              $recordViewKind = 'ledger';
              $recordViewId = (int) $row['id'];
              require __DIR__ . '/../partials/record-view.php';
              $shareKind = 'ledger';
              $shareRow = $row;
              require __DIR__ . '/../partials/record-share.php';
            ?>
            <?php if ($canManage): ?>
            <button class="btn btn-ghost btn-sm btn-icon-only<?= $completed ? '' : ' is-complete-btn' ?>" type="submit" formaction="/app/schede-contabili/<?= (int) $row['id'] ?>/completa" formmethod="post" title="<?= $completed ? 'Riapri' : 'Completata' ?>" aria-label="<?= $completed ? 'Riapri' : 'Completata' ?>"><?= icon('check', 'btn-icon') ?></button>
            <a class="btn btn-ghost btn-sm btn-icon-only" href="<?= e($withReturn('/app/schede-contabili/' . (int) $row['id'])) ?>" title="Modifica" aria-label="Modifica"><?= icon('pencil', 'btn-icon') ?></a>
            <?php endif; ?>
            <a class="btn btn-ghost btn-sm btn-icon-only" href="<?= e($withReturn('/app/schede-contabili/' . (int) $row['id'] . '/duplica')) ?>" title="Duplica" aria-label="Duplica"><?= icon('copy', 'btn-icon') ?></a>
            <?php if ($canManage): ?>
            <button class="btn btn-ghost btn-sm btn-icon-only" type="submit" formaction="/app/schede-contabili/<?= (int) $row['id'] ?>/elimina" formmethod="post" data-confirm="Eliminare la scheda contabile?" title="Elimina" aria-label="Elimina"><?= icon('trash', 'btn-icon') ?></button>
            <?php endif; ?>
          </div>
        </td>
      </tr>
    <?php
        $next = $items[$rowIndex + 1] ?? null;
        $groupEnds = $rowIndex === $pageCount - 1
            || trim((string) (($next['subject'] ?? ''))) !== $subject;
        $filteredEnds = (int) ($row['id'] ?? 0) === (int) ($subjectLastId[$subjectKey] ?? 0);
        if ($groupEnds && $filteredEnds):
          $sub = $subjectTotals[$subjectKey] ?? \App\Models\AccountingLedger::totals([]);
    ?>
      <tr class="ledger-subject ledger-subtotal">
        <th></th>
        <th colspan="2">Subtotale <?= e($subject !== '' ? $subject : 'Senza soggetto') ?></th>
        <th class="num"><?= e(money((float) ($sub['taxable_amount'] ?? 0))) ?></th>
        <th class="num"><?= e(money((float) ($sub['pension_fund_amount'] ?? 0))) ?></th>
        <th class="num"><?= e(money((float) ($sub['vat_amount'] ?? 0))) ?></th>
        <th class="num"><?= e(money((float) ($sub['total_amount'] ?? 0))) ?></th>
        <th class="num"></th>
        <th class="num"><?= e(money((float) ($sub['withholding_amount'] ?? 0))) ?></th>
        <th class="num"><?= e(money((float) ($sub['net_amount'] ?? 0))) ?></th>
        <th class="num"><?= e(money((float) ($sub['debit_amount'] ?? 0))) ?></th>
        <th class="num"><?= e(money((float) ($sub['credit_amount'] ?? 0))) ?></th>
        <th class="num"><?= e(money((float) ($sub['balance'] ?? 0))) ?></th>
        <th class="num"></th>
        <th></th>
        <th></th>
      </tr>
    <?php endif; ?>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  </form>
    <?php if ($totalPages > 1): ?>
      <nav class="deadline-pager" aria-label="Paginazione schede contabili" style="margin-top:16px">
        <?php if ($page > 1): ?>
          <a class="btn btn-ghost btn-sm" href="<?= e($pageHref($page - 1)) ?>">Precedente</a>
        <?php endif; ?>
        <span class="muted">Pagina <?= $page ?> di <?= $totalPages ?></span>
        <?php if ($page < $totalPages): ?>
          <a class="btn btn-ghost btn-sm" href="<?= e($pageHref($page + 1)) ?>">Successiva</a>
        <?php endif; ?>
        <form class="deadline-pager-goto" method="get" action="/app/schede-contabili">
          <?php foreach ($queryBase as $key => $value): ?>
            <?php foreach (is_array($value) ? $value : [$value] as $one): ?>
              <input type="hidden" name="<?= e((string) $key) . (is_array($value) ? '[]' : '') ?>" value="<?= e((string) $one) ?>">
            <?php endforeach; ?>
          <?php endforeach; ?>
          <label class="deadline-pager-label" for="schede-page-goto">Vai</label>
          <input class="deadline-pager-input" id="schede-page-goto" type="number" name="page" min="1" max="<?= $totalPages ?>" value="<?= $page ?>">
          <button class="btn btn-ghost btn-sm" type="submit">Vai</button>
        </form>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</section>
