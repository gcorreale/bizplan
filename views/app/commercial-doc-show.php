<?php
$kind = (string) ($kind ?? 'quote');
$basePath = (string) ($basePath ?? '/app/preventivi');
$doc = is_array($doc ?? null) ? $doc : [];
$lines = is_array($lines ?? null) ? $lines : [];
$canEdit = !empty($canEdit);
$isOwner = !empty($isOwner);
$totals = \App\Models\CommercialDoc::totals($lines);
$currency = (string) ($doc['currency'] ?? 'EUR');
$number = trim((string) ($doc['number'] ?? '')) !== '' ? (string) $doc['number'] : ('#' . (int) ($doc['id'] ?? 0));
$typeLabel = \App\Models\CommercialDoc::invoiceTypeLabel($doc + ['kind' => $kind]);
$statuses = ['bozza' => 'Bozza', 'inviato' => 'Inviato', 'confermato' => 'Confermato', 'pagato' => 'Pagato', 'annullato' => 'Annullato', 'emessa' => 'Emessa', 'sdi_scartata' => 'Scartata SDI'];
$status = $statuses[(string) ($doc['status'] ?? '')] ?? (string) ($doc['status'] ?? '');
$locked = !empty($locked);
$missingXml = is_array($missingXml ?? null) ? $missingXml : [];
$events = is_array($events ?? null) ? $events : [];
$collections = is_array($collections ?? null) ? $collections : [];
$accounts = is_array($accounts ?? null) ? $accounts : [];
$collected = (string) ($collected ?? '0.00');
$isFiscalDoc = $kind === 'invoice' && \App\Models\CommercialDoc::isFiscal($doc + ['kind' => $kind]);
$isIssuedDoc = $isFiscalDoc && \App\Models\CommercialDoc::isIssued($doc);
$sdiEnabled = !empty($sdiEnabled);
$sdiVisible = !empty($sdiVisible);
$sdiCanSend = !empty($sdiCanSend);
$canManageSdi = !empty($canManageSdi);
$sdiTransmissions = is_array($sdiTransmissions ?? null) ? $sdiTransmissions : [];
$sdiRecipient = (string) ($sdiRecipient ?? 'JKKZDGR');
$sdiLatest = $sdiTransmissions[0] ?? null;
?>
<section class="card">
  <p><a href="<?= e($basePath) ?>">← Torna all’elenco</a></p>
  <div class="section-head">
    <div>
      <p class="eyebrow"><?= e(\App\Models\CommercialDoc::KINDS[$kind] ?? 'Documento') ?></p>
      <h2><?= e($number) ?></h2>
      <p class="muted">
        <?php if ($typeLabel !== ''): ?><?= e($typeLabel) ?> · <?php endif; ?>
        <?= e(date('d/m/Y', strtotime((string) ($doc['doc_date'] ?? '')) ?: time())) ?>
        · <?= e($status) ?>
      </p>
    </div>
    <div class="row-actions">
      <a class="btn btn-ghost" href="<?= e($basePath . '/' . (int) $doc['id'] . '?stampa=1') ?>" data-print-sheet><?= icon('print', 'btn-icon') ?> Stampa</a>
      <button class="btn btn-ghost" type="button" data-email-doc data-email-action="<?= e($basePath . '/' . (int) $doc['id'] . '/email') ?>"><?= icon('mail', 'btn-icon') ?> Email</button>
      <?php if ($canEdit): ?>
        <a class="btn btn-primary" href="<?= e($basePath . '/' . (int) $doc['id'] . '/modifica') ?>"><?= icon('pencil', 'btn-icon') ?> Modifica</a>
      <?php endif; ?>
      <?php if ($isFiscalDoc && !$isIssuedDoc && $isOwner): ?>
        <form method="post" action="<?= e($basePath . '/' . (int) $doc['id'] . '/emetti') ?>">
          <?= csrf_field() ?>
          <button class="btn btn-accent" type="submit">Emetti fattura</button>
        </form>
      <?php endif; ?>
      <?php if ($isIssuedDoc): ?>
        <a class="btn btn-ghost" href="<?= e($basePath . '/' . (int) $doc['id'] . '/xml') ?>"><?= icon('download', 'btn-icon') ?> Scarica XML</a>
      <?php endif; ?>
      <?php if ($isIssuedDoc && $sdiCanSend && $canManageSdi): ?>
        <form method="post" action="<?= e($basePath . '/' . (int) $doc['id'] . '/invia-sdi') ?>">
          <?= csrf_field() ?>
          <button class="btn btn-accent" type="submit">Invia allo SDI</button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <div class="grid-2" style="margin-top:12px">
    <div>
      <p class="muted" style="margin:0 0 4px">Cliente</p>
      <strong><?= e((string) ($doc['customer_name'] ?: '—')) ?></strong>
      <?php if (trim((string) ($doc['customer_vat'] ?? '')) !== ''): ?>
        <p class="muted" style="margin:4px 0 0"><?= e((string) $doc['customer_vat']) ?></p>
      <?php endif; ?>
      <?php if (trim((string) ($doc['customer_address'] ?? '')) !== ''): ?>
        <p style="margin:4px 0 0"><?= e((string) $doc['customer_address']) ?></p>
      <?php endif; ?>
    </div>
    <div class="commercial-totals">
      <div><span>Totale</span><strong><?= e(money($totals['net'], $currency)) ?></strong></div>
      <div><span>IVA</span><strong><?= e(money($totals['vat'], $currency)) ?></strong></div>
      <div><span>Totale ivato</span><strong><?= e(money($totals['gross'], $currency)) ?></strong></div>
    </div>
  </div>

  <div class="table-wrap" style="margin-top:18px">
    <table class="table">
      <thead>
        <tr>
          <th>Descrizione</th>
          <th>U.M.</th>
          <th>Q.tà</th>
          <?php if (isset($lines[0]['qty_remaining'])): ?><th>Residuo</th><?php endif; ?>
          <th>Prezzo</th>
          <th>IVA %</th>
          <th>Totale</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($lines as $row): ?>
          <tr>
            <td><?= e((string) ($row['description'] ?? '')) ?></td>
            <td><?= e(\App\Models\CommercialDoc::normalizeUnit((string) ($row['unit'] ?? 'Pz'))) ?></td>
            <td><?= e(format_amount_it((float) ($row['qty'] ?? 0))) ?></td>
            <?php if (isset($row['qty_remaining'])): ?><td><?= e(format_amount_it((float) $row['qty_remaining'])) ?></td><?php endif; ?>
            <td><?= e(money((float) ($row['price'] ?? 0), $currency)) ?></td>
            <td><?= e(format_amount_it((float) ($row['vat'] ?? 0))) ?></td>
            <td><?= e(money(\App\Models\CommercialDoc::lineNet($row), $currency)) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?php if ($isFiscalDoc && $missingXml !== []): ?>
    <div class="alert-banner">
      <p><strong>Dati mancanti per l’emissione</strong></p>
      <ul>
        <?php foreach ($missingXml as $miss): ?>
          <li><?= e((string) $miss) ?></li>
        <?php endforeach; ?>
      </ul>
      <p class="muted">Completa anagrafica azienda in Azienda → Configurazione e i dati cliente sulla bozza.</p>
    </div>
  <?php endif; ?>

  <?php if ($sdiVisible): ?>
    <p><a href="/app/fatture/sdi">Configura SDI</a> · <a href="/app/fatture/passive">Fatture passive</a> · codice destinatario <?= e($sdiRecipient) ?></p>
  <?php endif; ?>

  <?php if ($isIssuedDoc): ?>
    <?php if ($sdiEnabled): ?>
      <p class="muted">Puoi inviare la fattura allo SDI oppure scaricare l’XML. BizPlan non sostituisce la conservazione a norma.</p>
      <?php if (is_array($sdiLatest)): ?>
        <?php
          $sdiStatusLabels = ['sending' => 'in invio', 'sent' => 'inviata', 'timeout' => 'in attesa di esito', 'pending' => 'in attesa', 'delivered' => 'consegnata', 'rejected' => 'scartata', 'failed' => 'errore'];
          $sdiStatusLabel = $sdiStatusLabels[(string) ($sdiLatest['status'] ?? '')] ?? (string) ($sdiLatest['status'] ?? '');
        ?>
        <p>Stato SDI: <strong><?= e($sdiStatusLabel) ?></strong>
          <?php if (trim((string) ($sdiLatest['uuid'] ?? '')) !== ''): ?> · UUID <?= e((string) $sdiLatest['uuid']) ?><?php endif; ?>
          <?php if (trim((string) ($sdiLatest['environment'] ?? '')) !== ''): ?> · <?= e((string) $sdiLatest['environment']) ?><?php endif; ?>
        </p>
        <?php if (trim((string) ($sdiLatest['reject_reason'] ?? '')) !== ''): ?>
          <p class="alert-banner">Motivo dello scarto: <?= e((string) $sdiLatest['reject_reason']) ?></p>
        <?php endif; ?>
      <?php endif; ?>
    <?php else: ?>
      <p class="muted">Scarica l’XML e caricalo sul portale Fatture e Corrispettivi dell’Agenzia delle Entrate. BizPlan non sostituisce la conservazione a norma e non invia allo SDI.</p>
    <?php endif; ?>
    <?php if ($locked && $isOwner): ?>
      <form method="post" action="<?= e($basePath . '/' . (int) $doc['id'] . '/scarto-sdi') ?>">
        <?= csrf_field() ?>
        <button class="btn btn-ghost" type="submit" data-confirm="Segnare la fattura come scartata dallo SDI? Potrai correggerla mantenendo numero e data.">Segna scarto SDI</button>
      </form>
    <?php endif; ?>
    <?php if (\App\Models\CommercialDoc::normalizeDocumentType((string) ($doc['document_type'] ?? '')) !== 'TD04' && $isOwner): ?>
      <form method="post" action="<?= e($basePath . '/' . (int) $doc['id'] . '/nota-credito') ?>">
        <?= csrf_field() ?>
        <button class="btn btn-ghost" type="submit">Crea nota di credito</button>
      </form>
    <?php endif; ?>
    <?php if (\App\Models\CommercialDoc::normalizeDocumentType((string) ($doc['document_type'] ?? '')) !== 'TD04'): ?>
      <h3>Incassi</h3>
      <p>Incassato <?= e($collected) ?> · stato <?= e((string) ($doc['collection_status'] ?? 'da_incassare')) ?></p>
      <?php if ($accounts !== [] && $isOwner): ?>
        <form class="form" method="post" action="<?= e($basePath . '/' . (int) $doc['id'] . '/incasso') ?>">
          <?= csrf_field() ?>
          <div class="commercial-pair">
            <div class="field">
              <label>Conto</label>
              <select name="account_id" required>
                <?php foreach ($accounts as $account): ?>
                  <option value="<?= (int) $account['id'] ?>"><?= e((string) $account['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label>Importo</label>
              <input name="amount" inputmode="decimal" required>
            </div>
          </div>
          <div class="commercial-pair">
            <div class="field">
              <label>Data</label>
              <input type="date" name="collected_on" value="<?= e(date('Y-m-d')) ?>">
            </div>
            <div class="field">
              <label>Note</label>
              <input name="notes" maxlength="500">
            </div>
          </div>
          <button class="btn btn-primary" type="submit">Registra incasso</button>
        </form>
      <?php elseif ($accounts === []): ?>
        <p class="muted">Crea un conto in Prima nota per registrare gli incassi.</p>
      <?php endif; ?>
      <p><a href="/app/fatture/scadenzario">Scadenzario clienti</a> · <a href="<?= e($basePath . '/' . (int) $doc['id'] . '/sollecito') ?>">Sollecito email</a></p>
    <?php endif; ?>
  <?php endif; ?>

  <?php if ($events !== []): ?>
    <h3>Registro</h3>
    <ul>
      <?php foreach ($events as $event): ?>
        <li><?= e((string) ($event['created_at'] ?? '')) ?> · <?= e((string) ($event['event_type'] ?? '')) ?> · <?= e((string) ($event['detail'] ?? '')) ?></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>

  <?php
    $linkedDocs = is_array($linkedDocs ?? null) ? $linkedDocs : [];
    $warehouseMoves = is_array($warehouseMoves ?? null) ? $warehouseMoves : [];
    $nextKind = (string) ($nextKind ?? '');
    $canConvert = $canEdit || ($kind !== 'invoice' && !empty($isOwner));
  ?>
  <?php if ($kind !== 'invoice' && $canEdit): ?>
    <div class="row-actions" style="margin-top:16px">
      <?php if ($kind === 'quote'): ?>
        <a class="btn btn-accent" href="<?= e($basePath . '/' . (int) $doc['id'] . '/converti?verso=order') ?>">Converti in ordine</a>
        <a class="btn btn-ghost" href="<?= e($basePath . '/' . (int) $doc['id'] . '/converti?verso=invoice') ?>">Converti in fattura</a>
      <?php elseif ($nextKind !== ''): ?>
        <a class="btn btn-accent" href="<?= e($basePath . '/' . (int) $doc['id'] . '/converti') ?>">Converti in <?= e(\App\Models\CommercialDoc::KINDS[$nextKind] ?? $nextKind) ?></a>
      <?php endif; ?>
    </div>
  <?php endif; ?>
  <?php if ($linkedDocs !== []): ?>
    <h3>Documenti collegati</h3>
    <ul>
      <?php foreach ($linkedDocs as $linked): ?>
        <li>
          <a href="<?= e((\App\Models\CommercialDoc::PATHS[(string) ($linked['kind'] ?? '')] ?? '/app') . '/' . (int) $linked['id']) ?>">
            <?= e(\App\Models\CommercialDoc::KINDS[(string) ($linked['kind'] ?? '')] ?? 'Documento') ?>
            <?= e(trim((string) ($linked['number'] ?? '')) ?: ('#' . (int) $linked['id'])) ?>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
  <?php if ($warehouseMoves !== []): ?>
    <h3>Movimenti di magazzino</h3>
    <ul>
      <?php foreach ($warehouseMoves as $move): ?>
        <li><?= e((string) ($move['happened_on'] ?? '')) ?> · <?= e((string) ($move['product_name'] ?? '')) ?> · <?= e((string) ($move['kind'] ?? '')) ?> <?= e(\App\Models\Warehouse::formatQty((float) ($move['qty'] ?? 0))) ?></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>

  <?php if (trim((string) ($doc['notes'] ?? '')) !== ''): ?>
    <div style="margin-top:16px">
      <p class="muted" style="margin:0 0 4px">Note</p>
      <p style="margin:0; white-space:pre-wrap"><?= e((string) $doc['notes']) ?></p>
    </div>
  <?php endif; ?>
</section>
<template id="tpl-email-doc-csrf"><?= csrf_field() ?></template>
