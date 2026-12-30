<?php
$kind = (string) ($kind ?? 'file');
$isDocuments = $kind === 'document';
$basePath = (string) ($basePath ?? ($isDocuments ? '/app/documenti' : '/app/file'));
$members = is_array($members ?? null) ? $members : [];
$currentUserId = (int) ($currentUserId ?? 0);
$postPath = $isDocuments ? '/app/documenti' : '/app/file';
$fileTypes = is_array($fileTypes ?? null) ? $fileTypes : ($isDocuments ? [] : file_types());
$defaultShareMode = (string) ($defaultShareMode ?? ($isDocuments ? 'company' : 'private'));
if (!in_array($defaultShareMode, ['private', 'company', 'selected'], true)) {
    $defaultShareMode = $isDocuments ? 'company' : 'private';
}
$heading = $isDocuments ? 'Aggiungi documento aziendale' : 'Carica file';
$eyebrow = $isDocuments ? 'Archivio ufficiale' : 'Spazio di lavoro';
$lede = $isDocuments
    ? 'Carica contratti, certificati e documenti ufficiali. La condivisione predefinita è tutta l’azienda.'
    : 'Carica allegati di lavoro, foto e materiali. Scegli tipo e chi può vederli.';
$backLabel = $isDocuments ? '← Torna ai documenti' : '← Torna ai file';
$submitLabel = $isDocuments ? 'Carica documento' : 'Carica';
$folderOptions = is_array($folderOptions ?? null) ? $folderOptions : [];
$folderId = isset($folderId) && $folderId !== null && (int) $folderId > 0 ? (int) $folderId : null;
$folderBreadcrumb = is_array($folderBreadcrumb ?? null) ? $folderBreadcrumb : [];
$backHref = $basePath . ($folderId !== null ? ('?cartella=' . $folderId) : '');
$destParts = ['Radice'];
foreach ($folderBreadcrumb as $crumb) {
    $destParts[] = (string) ($crumb['name'] ?? '');
}
$destLabel = implode(' / ', array_filter($destParts, static fn (string $p): bool => $p !== ''));
?>
<section class="card upload-hero">
  <p><a href="<?= e($backHref) ?>"><?= e($backLabel) ?></a></p>
  <div class="asset-dest-banner" role="status">
    <span class="asset-dest-banner-icon" aria-hidden="true"><?= icon('folder', 'btn-icon') ?></span>
    <div>
      <strong>Verrà salvato in:</strong>
      <span data-asset-dest-label><?= e($destLabel) ?></span>
      <p class="muted asset-dest-banner-hint">Puoi cambiare cartella dal selettore qui sotto. Annulla torna all’elenco nella cartella corrente.</p>
    </div>
  </div>
  <div class="section-head">
    <div>
      <p class="eyebrow"><?= e($eyebrow) ?></p>
      <h2><?= e($heading) ?></h2>
      <p class="muted"><?= e($lede) ?></p>
    </div>
  </div>

  <form class="upload-dropzone" method="post" action="<?= e($postPath) ?>" enctype="multipart/form-data" data-upload-form>
    <?= csrf_field() ?>
    <input class="upload-input" type="file" name="asset" id="asset-file" required data-upload-input
           accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip,.png,.jpg,.jpeg,.webp,.gif,application/pdf,image/*">
    <label class="upload-panel" for="asset-file" data-upload-panel>
      <span class="upload-icon"><?= icon($isDocuments ? 'page' : 'folder') ?></span>
      <strong>Trascina qui o clicca per scegliere</strong>
      <span class="muted" data-upload-hint>PDF, Office, immagini, testo o ZIP · max 20 MB</span>
    </label>
    <div class="upload-fields">
      <div class="field">
        <label for="asset-title">Titolo</label>
        <input id="asset-title" name="title" maxlength="200" placeholder="Facoltativo: usa il nome del file">
      </div>
      <?php if (!$isDocuments): ?>
        <div class="field">
          <label for="asset-type">Tipo file</label>
          <select id="asset-type" name="file_type">
            <option value="">— Nessuno —</option>
            <?php foreach ($fileTypes as $value => $label): ?>
              <option value="<?= e((string) $value) ?>"><?= e((string) $label) ?></option>
            <?php endforeach; ?>
          </select>
          <p class="muted field-hint">Gestisci le voci in Azienda → Parametri → Tipo file.</p>
        </div>
      <?php endif; ?>
      <div class="field">
        <label for="asset-folder">Cartella</label>
        <select id="asset-folder" name="folder_id">
          <option value="0" <?= $folderId === null ? 'selected' : '' ?>>Radice</option>
          <?php foreach ($folderOptions as $opt): ?>
            <option value="<?= (int) $opt['id'] ?>" <?= $folderId === (int) $opt['id'] ? 'selected' : '' ?>><?= e((string) $opt['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="asset-share">Condivisione</label>
        <select id="asset-share" name="share_mode" data-share-mode>
          <option value="private" <?= $defaultShareMode === 'private' ? 'selected' : '' ?>>Solo io</option>
          <option value="company" <?= $defaultShareMode === 'company' ? 'selected' : '' ?>>Tutta l’azienda</option>
          <option value="selected" <?= $defaultShareMode === 'selected' ? 'selected' : '' ?>>Colleghi selezionati</option>
        </select>
      </div>
    </div>
    <?php if ($isDocuments): ?>
      <div class="upload-fields upload-fields-doc">
        <div class="field">
          <label for="asset-supplier">Fornitore</label>
          <input id="asset-supplier" name="supplier" maxlength="200" placeholder="Es. fornitore o ragione sociale">
        </div>
        <div class="field">
          <label for="asset-category">Categoria</label>
          <input id="asset-category" name="category" maxlength="160" placeholder="Es. merci c/acquisti">
        </div>
        <div class="field">
          <label for="asset-cost-center">Centro di costo <span class="muted">(opzionale)</span></label>
          <input id="asset-cost-center" name="cost_center" maxlength="120" placeholder="(opzionale)">
        </div>
        <?php $jobSelected = 0; $jobFieldId = 'asset-job-id'; require __DIR__ . '/../partials/job-select.php'; ?>
        <div class="field">
          <label for="asset-description">Descrizione</label>
          <input id="asset-description" name="description" maxlength="2000" placeholder="Breve descrizione">
        </div>
        <div class="field">
          <label for="asset-invoice">N° fattura acquisto</label>
          <input id="asset-invoice" name="invoice_number" maxlength="80" placeholder="Es. 291">
        </div>
        <div class="field">
          <label for="asset-doc-date">Data</label>
          <input id="asset-doc-date" type="date" name="document_date" value="<?= e(date('Y-m-d')) ?>">
        </div>
        <div class="field">
          <label for="asset-currency">Valuta</label>
          <select id="asset-currency" name="currency">
            <?php foreach (document_currencies() as $code => $label): ?>
              <option value="<?= e($code) ?>" <?= $code === 'EUR' ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="asset-expires">Data scadenza</label>
          <input id="asset-expires" type="date" name="expires_on">
        </div>
        <div class="field field-check">
          <label class="check" for="asset-remind">
            <input id="asset-remind" type="checkbox" name="remind_expiry" value="1" checked>
            Ricorda scadenza
          </label>
          <p class="muted field-hint">Se attivo e c’è una data scadenza, crea una voce in Scadenze (visibile anche nel Calendario).</p>
        </div>
      </div>
    <?php endif; ?>
    <div class="share-picks" data-share-picks <?= $defaultShareMode === 'selected' ? '' : 'hidden' ?>>
      <p class="muted">Seleziona i colleghi che possono vedere questo elemento:</p>
      <div class="share-grid">
        <?php foreach ($members as $person):
          if ((int) $person['id'] === $currentUserId) {
              continue;
          }
        ?>
          <label class="check">
            <input type="checkbox" name="share_with[]" value="<?= (int) $person['id'] ?>">
            <?= e((string) $person['name']) ?>
          </label>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="row-actions">
      <button class="btn btn-primary" type="submit"><?= icon('plus', 'btn-icon') ?> <?= e($submitLabel) ?></button>
      <a class="btn btn-ghost" href="<?= e($backHref) ?>">Annulla</a>
    </div>
  </form>
</section>
