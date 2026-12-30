<?php
$shareKind = (string) ($shareKind ?? '');
$shareRow = is_array($shareRow ?? null) ? $shareRow : [];
if ($shareRow === [] || ($shareKind !== 'deadline' && $shareKind !== 'ledger')) {
    return;
}

$fmtShareDate = static function (string $raw): string {
    if ($raw === '') {
        return '';
    }
    $ts = strtotime($raw);

    return $ts ? date('d/m/Y', $ts) : $raw;
};

if ($shareKind === 'deadline') {
    $title = trim((string) ($shareRow['title'] ?? ''));
    if ($title === '') {
        $title = 'Scadenza';
    }
    $mailTitle = 'Scadenza: ' . $title;
    $due = $fmtShareDate((string) ($shareRow['due_on'] ?? ''));
    $amount = ($shareRow['amount'] ?? null) !== null && $shareRow['amount'] !== ''
        ? money((float) $shareRow['amount'])
        : '';
    $party = trim((string) ($shareRow['recipient'] ?? ''));
    $lines = array_values(array_filter([
        $title,
        $due !== '' ? 'Data: ' . $due : '',
        $amount !== '' ? 'Importo: ' . $amount : '',
        $party !== '' ? 'Destinatario: ' . $party : '',
    ]));
} else {
    $description = trim((string) ($shareRow['description'] ?? ''));
    $party = trim((string) ($shareRow['subject'] ?? ''));
    $title = $description !== '' ? $description : ($party !== '' ? $party : 'Scheda contabile');
    $mailTitle = 'Scheda contabile: ' . $title;
    $invoiceOn = $fmtShareDate((string) ($shareRow['invoice_on'] ?? ''));
    $lines = array_values(array_filter([
        $title,
        $invoiceOn !== '' ? 'Data: ' . $invoiceOn : '',
        'Importo: ' . money((float) ($shareRow['total_amount'] ?? 0)),
        $party !== '' ? 'Soggetto: ' . $party : '',
    ]));
}

$body = implode("\n", $lines);
$mailSubject = rawurlencode($mailTitle);
$mailBody = rawurlencode($body);
$waText = rawurlencode($body);
?>
<details class="share-menu">
  <summary class="btn btn-ghost btn-sm btn-icon-only" title="Condividi" aria-label="Condividi">
    <?= icon('share', 'btn-icon') ?>
  </summary>
  <div class="share-menu-panel" role="menu">
    <a class="share-menu-item" role="menuitem" href="mailto:?subject=<?= e($mailSubject) ?>&body=<?= e($mailBody) ?>">
      <?= icon('mail', 'btn-icon') ?> Email
    </a>
    <a class="share-menu-item" role="menuitem" href="https://wa.me/?text=<?= e($waText) ?>" target="_blank" rel="noopener noreferrer">
      <?= icon('whatsapp', 'btn-icon') ?> WhatsApp
    </a>
  </div>
</details>
