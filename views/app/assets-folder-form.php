<?php
$kind = (string) ($kind ?? 'file');
$isDocuments = $kind === 'document';
$basePath = (string) ($basePath ?? ($isDocuments ? '/app/documenti' : '/app/file'));
$postPath = $basePath . '/cartelle';
$folderOptions = is_array($folderOptions ?? null) ? $folderOptions : [];
$folderId = isset($folderId) && $folderId !== null && (int) $folderId > 0 ? (int) $folderId : null;
$folderBreadcrumb = is_array($folderBreadcrumb ?? null) ? $folderBreadcrumb : [];
$backHref = $basePath . ($folderId !== null ? ('?cartella=' . $folderId) : '');
$eyebrow = $isDocuments ? 'Archivio ufficiale' : 'Spazio di lavoro';
$lede = $isDocuments
    ? 'Organizza i documenti aziendali in cartelle. Scegli il nome e la cartella superiore.'
    : 'Organizza i file in cartelle. Scegli il nome e la cartella superiore.';
$backLabel = $isDocuments ? '← Torna ai documenti' : '← Torna ai file';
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
      <strong>Verrà creata in:</strong>
      <span data-asset-dest-label><?= e($destLabel) ?></span>
      <p class="muted asset-dest-banner-hint">Puoi cambiare la cartella superiore dal selettore. Annulla torna all’elenco nella cartella corrente.</p>
    </div>
  </div>
  <div class="section-head">
    <div>
      <p class="eyebrow"><?= e($eyebrow) ?></p>
      <h2>Nuova cartella</h2>
      <p class="muted"><?= e($lede) ?></p>
    </div>
  </div>

  <form class="form asset-folder-create-form" method="post" action="<?= e($postPath) ?>">
    <?= csrf_field() ?>
    <div class="upload-fields">
      <div class="field">
        <label for="folder-name">Nome cartella</label>
        <input id="folder-name" name="name" maxlength="160" required placeholder="Es. Contratti 2026" autocomplete="off" autofocus>
      </div>
      <div class="field">
        <label for="folder-parent">Cartella superiore</label>
        <select id="folder-parent" name="parent_id">
          <option value="0" <?= $folderId === null ? 'selected' : '' ?>>Radice</option>
          <?php foreach ($folderOptions as $opt): ?>
            <option value="<?= (int) $opt['id'] ?>" <?= $folderId === (int) $opt['id'] ? 'selected' : '' ?>><?= e((string) $opt['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="row-actions">
      <button class="btn btn-primary" type="submit"><?= icon('check', 'btn-icon') ?> Salva</button>
      <a class="btn btn-ghost" href="<?= e($backHref) ?>">Annulla</a>
    </div>
  </form>
</section>
