<?php
$items = is_array($items ?? null) ? $items : [];
$filters = is_array($filters ?? null) ? $filters : [];
$shared = is_array($shared ?? null) ? $shared : [];
$from = (string) ($filters['from'] ?? '');
$to = (string) ($filters['to'] ?? '');
$q = trim((string) ($filters['q'] ?? ''));
$subject = trim((string) ($filters['subject'] ?? ''));
$costCenters = array_values(array_filter(
    array_map(static fn ($name): string => trim((string) $name), is_array($filters['cost_centers'] ?? null) ? $filters['cost_centers'] : []),
    static fn (string $name): bool => $name !== ''
));
$supplier = trim((string) ($filters['supplier'] ?? ''));
$userId = (int) ($filters['user_id'] ?? 0);
$who = 'Tutti';
if ($userId > 0) {
    $who = 'Componente #' . $userId;
    foreach ($shared as $person) {
        if ((int) ($person['id'] ?? 0) === $userId) {
            $who = (string) $person['name'];
            break;
        }
    }
}
$sum = \App\Models\AccountingLedger::totals($items);
$printLandscape = true;
$printHeading = 'Schede contabili filtrate';
$metaBits = ['Chi: ' . e($who)];
if ($from !== '') {
    $metaBits[] = 'Dal ' . e(date('d/m/Y', strtotime($from) ?: time()));
}
if ($to !== '') {
    $metaBits[] = 'Al ' . e(date('d/m/Y', strtotime($to) ?: time()));
}
if ($subject !== '') {
    $metaBits[] = 'Soggetto: ' . e($subject);
}
if ($supplier !== '') {
    $metaBits[] = 'Fornitore: ' . e($supplier);
}
if ($costCenters !== []) {
    $metaBits[] = (count($costCenters) === 1 ? 'Centro di costo: ' : 'Centri di costo: ') . e(implode(', ', $costCenters));
}
if ($q !== '') {
    $metaBits[] = 'Cerca: ' . e($q);
}
$status = (string) ($filters['status'] ?? '');
if ($status === 'open') {
    $metaBits[] = 'Da completare';
} elseif ($status === 'completed') {
    $metaBits[] = 'Completate';
}
$metaBits[] = count($items) . ' sched' . (count($items) === 1 ? 'a' : 'e');
$metaBits[] = 'Stampato il ' . e(date('d/m/Y H:i'));
$printMeta = implode(' · ', $metaBits);
$fmtDate = static function (string $raw): string {
    if ($raw === '') {
        return '—';
    }
    $ts = strtotime($raw);

    return $ts ? date('d/m/Y', $ts) : $raw;
};
require dirname(__DIR__) . '/partials/print-document-start.php';
?>
  <?php if ($items === []): ?>
    <p class="empty">Nessuna scheda contabile con i filtri scelti.</p>
  <?php else: ?>
    <table class="table-ledgers-print">
      <thead>
        <tr>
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
        </tr>
      </thead>
      <tbody>
        <?php
          $currentSubject = null;
          $stripe = false;
          $subjectTotals = \App\Models\AccountingLedger::totalsBySubject($items);
          $printCount = count($items);
          foreach ($items as $rowIndex => $row):
            $rowSubject = trim((string) ($row['subject'] ?? ''));
            $subjectKey = \App\Models\AccountingLedger::subjectKey($rowSubject);
            if ($rowSubject !== $currentSubject):
              $currentSubject = $rowSubject;
        ?>
          <tr class="ledger-print-subject">
            <th colspan="14">Soggetto: <?= e($rowSubject !== '' ? $rowSubject : 'Senza soggetto') ?></th>
          </tr>
        <?php endif; ?>
          <tr class="ledger-print-row<?= $stripe ? ' is-alt' : '' ?>">
            <td><?= e($fmtDate((string) ($row['invoice_on'] ?? ''))) ?></td>
            <td>
              <?= e((string) ($row['description'] ?? '')) ?>
              <?php if ((int) ($row['is_completed'] ?? 0) === 1): ?>
                <br><span>Completata</span>
              <?php endif; ?>
              <?php if (trim((string) ($row['notes'] ?? '')) !== ''): ?>
                <br><span><?= e((string) $row['notes']) ?></span>
              <?php endif; ?>
            </td>
            <td class="num"><?= e(money((float) ($row['taxable_amount'] ?? 0))) ?></td>
            <td class="num"><?= e(money((float) ($row['pension_fund_amount'] ?? 0))) ?><?php if ((float) ($row['pension_fund_percent'] ?? 0) > 0): ?><br><span><?= e(format_amount_it((float) $row['pension_fund_percent'])) ?>%</span><?php endif; ?></td>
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
          </tr>
        <?php
            $next = $items[$rowIndex + 1] ?? null;
            $groupEnds = $rowIndex === $printCount - 1
                || trim((string) (($next['subject'] ?? ''))) !== $rowSubject;
            if ($groupEnds):
              $sub = $subjectTotals[$subjectKey] ?? \App\Models\AccountingLedger::totals([]);
        ?>
          <tr class="ledger-print-subtotal">
            <td colspan="2">Subtotale <?= e($rowSubject !== '' ? $rowSubject : 'Senza soggetto') ?></td>
            <td class="num"><?= e(money((float) ($sub['taxable_amount'] ?? 0))) ?></td>
            <td class="num"><?= e(money((float) ($sub['pension_fund_amount'] ?? 0))) ?></td>
            <td class="num"><?= e(money((float) ($sub['vat_amount'] ?? 0))) ?></td>
            <td class="num"><?= e(money((float) ($sub['total_amount'] ?? 0))) ?></td>
            <td class="num"></td>
            <td class="num"><?= e(money((float) ($sub['withholding_amount'] ?? 0))) ?></td>
            <td class="num"><?= e(money((float) ($sub['net_amount'] ?? 0))) ?></td>
            <td class="num"><?= e(money((float) ($sub['debit_amount'] ?? 0))) ?></td>
            <td class="num"><?= e(money((float) ($sub['credit_amount'] ?? 0))) ?></td>
            <td class="num"><?= e(money((float) ($sub['balance'] ?? 0))) ?></td>
            <td colspan="2"></td>
          </tr>
        <?php endif; ?>
        <?php $stripe = !$stripe; endforeach; ?>
      </tbody>
      <tbody class="ledger-print-totals">
        <tr>
          <td colspan="2">Totali · <?= count($items) ?> sched<?= count($items) === 1 ? 'a stampata' : 'e stampate' ?></td>
          <td class="num"><?= e(money($sum['taxable_amount'])) ?></td>
          <td class="num"><?= e(money($sum['pension_fund_amount'])) ?></td>
          <td class="num"><?= e(money($sum['vat_amount'])) ?></td>
          <td class="num"><?= e(money($sum['total_amount'])) ?></td>
          <td class="num"></td>
          <td class="num"><?= e(money($sum['withholding_amount'])) ?></td>
          <td class="num"><?= e(money($sum['net_amount'])) ?></td>
          <td class="num"><?= e(money($sum['debit_amount'])) ?></td>
          <td class="num"><?= e(money($sum['credit_amount'])) ?></td>
          <td class="num"><?= e(money($sum['balance'])) ?></td>
          <td colspan="2"></td>
        </tr>
      </tbody>
    </table>
  <?php endif; ?>
<?php require dirname(__DIR__) . '/partials/print-document-end.php'; ?>
