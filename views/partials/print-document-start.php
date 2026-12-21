<?php
/** @var string $title */
/** @var string|null $printHeading */
/** @var string|null $printMeta */
$site = (string) (($settings['site_name'] ?? null) ?: 'BizPlan');
$logo = setting('logo_path');
try {
    $authUserForPrint = \App\Core\Auth::user();
    if ($authUserForPrint !== null) {
        $companyLogo = trim((string) (\App\Models\Household::branding((int) $authUserForPrint['id'])['logo_path'] ?? ''));
        if ($companyLogo !== '' && str_starts_with($companyLogo, '/uploads/')) {
            $logo = $companyLogo;
        }
    }
} catch (Throwable) {
    // Logo aziendale opzionale: non bloccare la stampa.
}
if ($logo === '') {
    $logo = '/assets/img/logo.svg';
}
$printHeading = (string) ($printHeading ?? ($title ?? 'Stampa'));
$printMeta = trim((string) ($printMeta ?? ''));
?>
<!DOCTYPE html>
<html lang="it">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Anteprima · <?= e($title ?? 'Stampa') ?></title>
  <link rel="stylesheet" href="/assets/css/print-sheet.css?v=2">
  <?php $printLandscape = !empty($printLandscape); ?>
  <style id="print-page-rule">@page { size: A4 <?= $printLandscape ? 'landscape' : 'portrait' ?>; }</style>
</head>
<body<?= $printLandscape ? ' class="print-landscape"' : '' ?>>
  <div class="actions" role="toolbar" aria-label="Anteprima di stampa">
    <span class="actions-label">Anteprima di stampa</span>
    <label class="orient">
      Orientamento
      <select data-print-orientation aria-label="Orientamento pagina">
        <option value="portrait" <?= empty($printLandscape) ? 'selected' : '' ?>>Verticale</option>
        <option value="landscape" <?= !empty($printLandscape) ? 'selected' : '' ?>>Orizzontale</option>
      </select>
    </label>
    <button class="primary" type="button" data-print-action="print">Stampa</button>
    <button type="button" data-print-action="close">Chiudi</button>
  </div>
  <article class="sheet" data-print-preview-sheet>
    <div class="brand">
      <?php if ($logo !== ''): ?>
        <img src="<?= e($logo) ?>" alt="">
      <?php else: ?>
        <span class="brand-mark"><?= e(mb_strtoupper(mb_substr($site, 0, 1))) ?></span>
      <?php endif; ?>
      <span class="brand-name"><?= e($site) ?></span>
    </div>
    <h1><?= e($printHeading) ?></h1>
    <?php if ($printMeta !== ''): ?>
      <p class="meta"><?= $printMeta ?></p>
    <?php endif; ?>
