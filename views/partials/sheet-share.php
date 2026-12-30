<?php
$sharePdfUrl = trim((string) ($sharePdfUrl ?? ''));
$sharePdfFilename = trim((string) ($sharePdfFilename ?? 'scheda.pdf'));
$sharePdfTitle = trim((string) ($sharePdfTitle ?? 'Scheda'));
if ($sharePdfUrl === '') {
    return;
}
if ($sharePdfFilename === '') {
    $sharePdfFilename = 'scheda.pdf';
}
if (!str_ends_with(strtolower($sharePdfFilename), '.pdf')) {
    $sharePdfFilename .= '.pdf';
}
?>
<details class="share-menu">
  <summary class="btn btn-ghost btn-sm btn-icon-only" title="Condividi" aria-label="Condividi">
    <?= icon('share', 'btn-icon') ?>
  </summary>
  <div class="share-menu-panel" role="menu">
    <button
      type="button"
      class="share-menu-item"
      role="menuitem"
      data-share-pdf="email"
      data-share-url="<?= e($sharePdfUrl) ?>"
      data-share-filename="<?= e($sharePdfFilename) ?>"
      data-share-title="<?= e($sharePdfTitle) ?>"
    ><?= icon('mail', 'btn-icon') ?> Email</button>
    <button
      type="button"
      class="share-menu-item"
      role="menuitem"
      data-share-pdf="whatsapp"
      data-share-url="<?= e($sharePdfUrl) ?>"
      data-share-filename="<?= e($sharePdfFilename) ?>"
      data-share-title="<?= e($sharePdfTitle) ?>"
    ><?= icon('whatsapp', 'btn-icon') ?> WhatsApp</button>
  </div>
</details>
