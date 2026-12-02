<?php
/** @var array<string, mixed> $event */
$event = is_array($event ?? null) ? $event : [];
$title = trim((string) ($event['title'] ?? 'Appuntamento'));
$start = (string) ($event['start_at'] ?? '');
$end = (string) ($event['end_at'] ?? '');
$location = trim((string) ($event['location'] ?? ''));
$description = trim((string) ($event['description'] ?? ''));
$when = '';
if ($start !== '') {
    $ts = strtotime($start);
    $when = $ts ? date('d/m/Y H:i', $ts) : $start;
    if ($end !== '') {
        $te = strtotime($end);
        if ($te) {
            $when .= ' – ' . date('H:i', $te);
        }
    }
}
$lines = array_values(array_filter([
    $title,
    $when !== '' ? 'Quando: ' . $when : '',
    $location !== '' ? 'Dove: ' . $location : '',
    $description !== '' ? $description : '',
]));
$body = implode("\n", $lines);
$mailSubject = rawurlencode('Appuntamento: ' . $title);
$mailBody = rawurlencode($body);
$waText = rawurlencode($body);
?>
<details class="share-menu">
  <summary class="btn btn-ghost btn-sm" title="Condividi" aria-label="Condividi avvenimento">
    <?= icon('share', 'btn-icon') ?> Condividi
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
