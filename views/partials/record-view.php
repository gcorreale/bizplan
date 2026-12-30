<?php
$recordViewKind = (string) ($recordViewKind ?? '');
$recordViewId = (int) ($recordViewId ?? 0);
$recordViewUrls = [
    'event' => '/app/avvenimenti/' . $recordViewId . '/dettaglio',
    'deadline' => '/app/scadenze/' . $recordViewId . '/dettaglio',
    'ledger' => '/app/schede-contabili/' . $recordViewId . '/dettaglio',
    'report' => '/app/rapportini/' . $recordViewId . '/dettaglio',
    'invoice' => '/app/fatture/' . $recordViewId . '/dettaglio',
    'transaction' => '/app/movimenti/' . $recordViewId . '/dettaglio',
];
$recordViewUrl = $recordViewUrls[$recordViewKind] ?? '';
if ($recordViewUrl === '' || $recordViewId < 1) {
    return;
}
?>
<button class="btn btn-ghost btn-sm btn-icon-only" type="button" data-record-view data-record-url="<?= e($recordViewUrl) ?>" title="Visualizza" aria-label="Visualizza" aria-haspopup="dialog"><?= icon('eye', 'btn-icon') ?></button>
