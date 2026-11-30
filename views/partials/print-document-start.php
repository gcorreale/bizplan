<?php
/** @var string $title */
/** @var string|null $printHeading */
/** @var string|null $printMeta */
$site = (string) (($settings['site_name'] ?? null) ?: 'BizPlan');
$logo = setting('logo_path');
$authUserForPrint = \App\Core\Auth::user();
if ($authUserForPrint !== null) {
    $companyLogo = trim((string) (\App\Models\Household::branding((int) $authUserForPrint['id'])['logo_path'] ?? ''));
    if ($companyLogo !== '' && str_starts_with($companyLogo, '/uploads/')) {
        $logo = $companyLogo;
    }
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
  <title><?= e($title ?? 'Stampa') ?></title>
  <style>
    :root { color-scheme: light; }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      padding: 20px;
      color: #14221C;
      background: #EEF1F4;
      font-family: "Segoe UI", Tahoma, sans-serif;
      line-height: 1.45;
    }
    .actions { margin: 0 0 14px; display: flex; gap: 8px; flex-wrap: wrap; }
    .actions button {
      font: inherit; font-weight: 650; padding: 8px 14px; cursor: pointer;
      border-radius: 10px; border: 1px solid #c9d2cc; background: #fff; color: #14221C;
    }
    .actions button.primary { background: #1F5C45; border-color: #1F5C45; color: #fff; }
    .sheet {
      max-width: 980px; margin: 0 auto; background: #fff;
      border: 1px solid #d7ddd9; border-radius: 14px; padding: 22px 24px 28px;
      box-shadow: 0 10px 28px rgba(20, 34, 28, 0.06);
    }
    .brand {
      display: flex; align-items: center; gap: 10px; margin: 0 0 14px;
    }
    .brand img { height: 28px; width: auto; max-width: 180px; object-fit: contain; display: block; }
    .brand-mark {
      width: 28px; height: 28px; border-radius: 8px; background: #1F5C45; color: #fff;
      display: grid; place-items: center; font-weight: 700; font-size: 0.85rem;
    }
    .brand-name { font-weight: 700; font-size: 0.95rem; letter-spacing: -0.02em; }
    h1 { font-size: 1.28rem; margin: 0 0 6px; letter-spacing: -0.03em; }
    .meta { color: #5C6B63; font-size: 0.9rem; margin: 0 0 16px; }
    .empty { color: #5C6B63; margin: 8px 0 0; }
    table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
    th, td { border-bottom: 1px solid #e4e8e5; padding: 8px 6px; text-align: left; vertical-align: top; }
    th {
      font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.04em;
      color: #5C6B63; font-weight: 700;
      background: #f3f5f4;
    }
    table:not(.print-kv) tbody tr:nth-child(even) td { background: #f2f4f3; }
    table:not(.print-kv) tbody tr:nth-child(odd) td { background: #fff; }
    td.num, th.num { text-align: right; white-space: nowrap; }
    tfoot td { font-weight: 700; border-top: 2px solid #14221C; border-bottom: 0; background: #fff !important; }
    em { color: #5C6B63; font-style: italic; font-weight: 500; }
    .print-section {
      border: 1px solid #cfd5d1;
      margin: 0 0 14px;
      overflow: hidden;
    }
    .print-section-title {
      margin: 0;
      padding: 8px 10px;
      text-align: center;
      font-size: 0.95rem;
      font-weight: 650;
      background: #e8ece9;
      border-bottom: 1px solid #cfd5d1;
      letter-spacing: -0.01em;
    }
    .print-kv {
      width: 100%;
      border-collapse: collapse;
      margin: 0;
      font-size: 0.88rem;
    }
    .print-kv th,
    .print-kv td {
      border: 1px solid #d7ddd9;
      padding: 7px 10px;
      vertical-align: top;
      text-align: left;
      text-transform: none;
      letter-spacing: 0;
      font-size: 0.88rem;
      color: #14221C;
    }
    .print-kv th {
      width: 22%;
      background: #f0f2f1;
      font-weight: 600;
      color: #3d4a44;
    }
    .print-kv td {
      width: 28%;
      background: #fff;
      font-weight: 500;
    }
    .print-kv tr.full th { width: 22%; }
    .print-kv tr.full td { width: 78%; }
    .print-h2 {
      font-size: 1rem;
      margin: 18px 0 8px;
      letter-spacing: -0.02em;
    }
    @media print {
      body { background: #fff; padding: 0; }
      .actions { display: none !important; }
      .sheet {
        max-width: none; border: 0; border-radius: 0; box-shadow: none; padding: 0;
      }
      table:not(.print-kv) tbody tr:nth-child(even) td {
        background: #f2f4f3 !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
      }
      .print-section-title,
      .print-kv th,
      .print-kv td,
      th { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
  </style>
</head>
<body>
  <div class="actions">
    <button class="primary" type="button" data-print-action="print">Stampa</button>
    <button type="button" data-print-action="close">Chiudi</button>
  </div>
  <article class="sheet">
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
