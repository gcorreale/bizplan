<?php
$kind = (string) ($kind ?? 'document');
$basePath = (string) ($basePath ?? '/app/documenti');
$items = is_array($items ?? null) ? $items : [];
$members = is_array($members ?? null) ? $members : [];
$currentUserId = (int) ($currentUserId ?? 0);
$isDocuments = $kind === 'document';
$listOnly = !empty($listOnly) || !$isDocuments;
$libraryMode = !empty($libraryMode) && !$isDocuments;
$heading = $isDocuments ? 'Documenti aziendali' : 'Files';
$postPath = $isDocuments ? '/app/documenti' : '/app/file';
$createPath = (string) ($createPath ?? ($basePath . '/carica'));
$lede = $isDocuments
    ? 'Contratti, certificati e documenti ufficiali. Visualizza, modifica o elimina; aggiungi da pagina dedicata.'
    : 'Tutti i file visibili: caricati qui, dalla Rubrica, Bacheca, Rapportini, Prima nota e Componenti. I documenti aziendali restano solo in Azienda → Documenti.';
$shareLabels = [
    'private' => 'Solo io',
    'company' => 'Tutta l’azienda',
    'selected' => 'Colleghi selezionati',
];
$q = (string) ($q ?? '');
$shareFilter = (string) ($shareFilter ?? '');
$typeFilter = (string) ($typeFilter ?? '');
$sourceFilter = (string) ($sourceFilter ?? '');
$fileTypes = is_array($fileTypes ?? null) ? $fileTypes : [];
$sourceLabels = is_array($sourceLabels ?? null) ? $sourceLabels : [];
$folders = is_array($folders ?? null) ? $folders : [];
$folderOptions = is_array($folderOptions ?? null) ? $folderOptions : [];
$folderBreadcrumb = is_array($folderBreadcrumb ?? null) ? $folderBreadcrumb : [];
$folderId = isset($folderId) && $folderId !== null && (int) $folderId > 0 ? (int) $folderId : null;
$canManageFolders = !empty($canManageFolders);
$perPage = (int) ($perPage ?? 25);
$page = (int) ($page ?? 1);
$totalPages = (int) ($totalPages ?? 1);
$totalRows = (int) ($totalRows ?? count($items));
$queryBase = array_filter([
    'cartella' => $folderId !== null ? (string) $folderId : null,
    'q' => $q !== '' ? $q : null,
    'condivisione' => $shareFilter !== '' ? $shareFilter : null,
    'tipo' => $typeFilter !== '' ? $typeFilter : null,
    'origine' => $sourceFilter !== '' ? $sourceFilter : null,
    'per_page' => $perPage !== 25 ? (string) $perPage : null,
], static fn ($v) => $v !== null && $v !== '');
$pageHref = static function (int $target) use ($basePath, $queryBase): string {
    $query = $queryBase;
    if ($target > 1) {
        $query['page'] = (string) $target;
    }

    return $basePath . ($query !== [] ? '?' . http_build_query($query) : '');
};
$folderHref = static function (?int $targetFolder = null) use ($basePath, $q, $shareFilter, $typeFilter, $sourceFilter, $perPage): string {
    $query = array_filter([
        'cartella' => $targetFolder !== null && $targetFolder > 0 ? (string) $targetFolder : null,
        'q' => $q !== '' ? $q : null,
        'condivisione' => $shareFilter !== '' ? $shareFilter : null,
        'tipo' => $typeFilter !== '' ? $typeFilter : null,
        'origine' => $sourceFilter !== '' ? $sourceFilter : null,
        'per_page' => $perPage !== 25 ? (string) $perPage : null,
    ], static fn ($v) => $v !== null && $v !== '');

    return $basePath . ($query !== [] ? '?' . http_build_query($query) : '');
};
$hasFilters = $q !== '' || $shareFilter !== '' || $typeFilter !== '' || $sourceFilter !== '' || $perPage !== 25;
$createLabel = $isDocuments ? 'Aggiungi documento aziendale' : 'Carica file';
$listOnly = true; // elenco + pagina dedicata per il caricamento
$readNotices = is_array($readNotices ?? null) ? $readNotices : [];
$readersByAsset = is_array($readersByAsset ?? null) ? $readersByAsset : [];
$noticeBase = $isDocuments ? '/app/documenti' : '/app/file';
$folderPostPath = $postPath . '/cartelle';
?>
<div class="page-action page-action-mobile-sticky">
  <a class="btn btn-accent" href="<?= e($createPath) ?>"><?= icon('plus', 'btn-icon') ?> <?= e($createLabel) ?></a>
  <?php if ($canManageFolders): ?>
    <button class="btn btn-ghost" type="button" data-folder-open-create><?= icon('folder', 'btn-icon') ?> Nuova cartella</button>
  <?php endif; ?>
</div>

<?php if ($readNotices !== []): ?>
  <section class="card board-notices">
    <h2>Letture recenti</h2>
    <ul class="board-notice-list">
      <?php foreach ($readNotices as $notice):
        $when = (string) ($notice['read_at'] ?? '');
        $whenLabel = $when !== '' ? date('d/m/Y H:i', strtotime($when) ?: time()) : '';
      ?>
        <li>
          <strong><?= e((string) ($notice['reader_name'] ?? 'Un collega')) ?></strong>
          ha letto
          <a href="<?= e($noticeBase) ?>">«<?= e((string) ($notice['title'] ?? ($isDocuments ? 'Documento' : 'File'))) ?>»</a>
          <?php if ($whenLabel !== ''): ?><span class="muted"> · <?= e($whenLabel) ?></span><?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>
<?php endif; ?>

<section class="card" style="margin-top:0">
  <div class="section-head">
    <div>
      <p class="eyebrow"><?= $isDocuments ? 'Archivio ufficiale' : 'Spazio di lavoro' ?></p>
      <h2><?= e($heading) ?></h2>
      <p class="muted"><?= e($lede) ?></p>
    </div>
  </div>
  <nav class="asset-breadcrumb" aria-label="Percorso cartelle">
    <a href="<?= e($folderHref(null)) ?>">Radice</a>
    <?php foreach ($folderBreadcrumb as $crumb): ?>
      <span class="asset-breadcrumb-sep" aria-hidden="true">/</span>
      <?php if ((int) $crumb['id'] === (int) ($folderId ?? 0)): ?>
        <span aria-current="page"><?= e((string) $crumb['name']) ?></span>
      <?php else: ?>
        <a href="<?= e($folderHref((int) $crumb['id'])) ?>"><?= e((string) $crumb['name']) ?></a>
      <?php endif; ?>
    <?php endforeach; ?>
  </nav>
  <?php if ($canManageFolders): ?>
    <details class="asset-folder-create" data-folder-create>
      <summary>Nuova cartella</summary>
      <form method="post" action="<?= e($folderPostPath) ?>" class="asset-folder-form">
        <?= csrf_field() ?>
        <?php if ($folderId !== null): ?>
          <input type="hidden" name="parent_id" value="<?= (int) $folderId ?>">
        <?php endif; ?>
        <div class="field" style="margin:0">
          <label for="folder-name-new">Nome cartella</label>
          <input id="folder-name-new" name="name" maxlength="160" required placeholder="Es. Contratti 2026" autocomplete="off">
        </div>
        <button class="btn btn-primary btn-sm" type="submit"><?= icon('plus', 'btn-icon') ?> Crea</button>
      </form>
    </details>
  <?php endif; ?>
  <?php if ($listOnly): ?>
    <form class="filters" method="get" action="<?= e($basePath) ?>" style="margin-bottom:14px">
      <?php if ($folderId !== null): ?>
        <input type="hidden" name="cartella" value="<?= (int) $folderId ?>">
      <?php endif; ?>
      <div class="deadline-search-row">
        <div class="field" style="margin:0">
          <label for="file-q">Cerca</label>
          <input id="file-q" name="q" value="<?= e($q) ?>" placeholder="Titolo, nome file…" autocomplete="off">
        </div>
        <?php if ($libraryMode): ?>
          <div class="field" style="margin:0">
            <label for="file-type">Tipo file</label>
            <select id="file-type" name="tipo">
              <option value="">Tutti</option>
              <?php foreach ($fileTypes as $value => $label): ?>
                <option value="<?= e((string) $value) ?>" <?= $typeFilter === (string) $value ? 'selected' : '' ?>><?= e((string) $label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field" style="margin:0">
            <label for="file-source">Origine</label>
            <select id="file-source" name="origine">
              <option value="">Tutte</option>
              <?php foreach ($sourceLabels as $value => $label): ?>
                <option value="<?= e((string) $value) ?>" <?= $sourceFilter === (string) $value ? 'selected' : '' ?>><?= e((string) $label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>
        <div class="field" style="margin:0">
          <label for="file-share">Condivisione</label>
          <select id="file-share" name="condivisione">
            <option value="">Tutti</option>
            <?php foreach ($shareLabels as $value => $label): ?>
              <option value="<?= e($value) ?>" <?= $shareFilter === $value ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field" style="margin:0">
          <label for="file-per-page">Risultati per pagina</label>
          <select id="file-per-page" name="per_page">
            <?php foreach (per_page_choices() as $n): ?>
              <option value="<?= $n ?>" <?= $perPage === $n ? 'selected' : '' ?>><?= e(per_page_label($n)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="deadline-search-actions">
          <button class="btn btn-primary btn-sm" type="submit"><?= icon('search', 'btn-icon') ?> Filtra</button>
          <?php if ($hasFilters): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e($folderHref($folderId)) ?>">Azzera</a>
          <?php endif; ?>
        </div>
      </div>
    </form>
  <?php endif; ?>
  <?php if ($folders === [] && $items === []): ?>
    <p class="muted">Nessun elemento ancora. <a href="<?= e($createPath) ?>"><?= $isDocuments ? 'Aggiungi il primo documento' : 'Carica il primo' ?></a><?= $canManageFolders ? ' oppure crea una cartella' : '' ?>.</p>
  <?php else: ?>
    <div class="asset-list">
      <?php foreach ($folders as $folderRow):
        $fid = (int) ($folderRow['id'] ?? 0);
        $fname = (string) ($folderRow['name'] ?? 'Cartella');
      ?>
        <article class="asset-card asset-folder-card" id="folder-edit-<?= $fid ?>">
          <div class="asset-row">
            <a class="asset-main" href="<?= e($folderHref($fid)) ?>">
              <span class="asset-icon asset-icon-folder"><?= icon('folder', 'nav-icon') ?></span>
              <span class="asset-copy">
                <strong class="asset-title-row"><span><?= e($fname) ?></span></strong>
                <span class="muted asset-meta">Cartella</span>
              </span>
            </a>
            <div class="asset-actions">
              <a class="icon-action" href="<?= e($folderHref($fid)) ?>" aria-label="Apri <?= e($fname) ?>" title="Apri"><?= icon('folder', 'nav-icon') ?></a>
              <?php if ($canManageFolders): ?>
                <button class="icon-action" type="button" data-folder-toggle="<?= $fid ?>" aria-label="Rinomina <?= e($fname) ?>" title="Modifica"><?= icon('pencil', 'nav-icon') ?></button>
                <form method="post" action="<?= e($folderPostPath . '/' . $fid . '/elimina') ?>" data-confirm="Eliminare la cartella «<?= e($fname) ?>»? Il contenuto verrà spostato nella cartella superiore.">
                  <?= csrf_field() ?>
                  <button class="icon-action icon-action-danger" type="submit" aria-label="Elimina <?= e($fname) ?>" title="Elimina"><?= icon('trash', 'nav-icon') ?></button>
                </form>
              <?php endif; ?>
            </div>
          </div>
          <?php if ($canManageFolders): ?>
            <details class="asset-share" data-folder-details="<?= $fid ?>">
              <summary>Rinomina cartella</summary>
              <form method="post" action="<?= e($folderPostPath . '/' . $fid) ?>">
                <?= csrf_field() ?>
                <div class="field">
                  <label for="folder-name-<?= $fid ?>">Nome</label>
                  <input id="folder-name-<?= $fid ?>" name="name" maxlength="160" required value="<?= e($fname) ?>">
                </div>
                <div class="field">
                  <label for="folder-parent-<?= $fid ?>">Cartella superiore</label>
                  <?php
                  $moveOptions = \App\Models\CompanyAssetFolder::optionsTree(
                      (int) ($folderRow['household_id'] ?? 0),
                      (string) ($folderRow['kind'] ?? $kind),
                      $fid
                  );
                  $currentParent = isset($folderRow['parent_id']) && $folderRow['parent_id'] !== null && (int) $folderRow['parent_id'] > 0
                      ? (int) $folderRow['parent_id']
                      : 0;
                  ?>
                  <select id="folder-parent-<?= $fid ?>" name="parent_id">
                    <option value="0" <?= $currentParent === 0 ? 'selected' : '' ?>>Radice</option>
                    <?php foreach ($moveOptions as $opt): ?>
                      <option value="<?= (int) $opt['id'] ?>" <?= $currentParent === (int) $opt['id'] ? 'selected' : '' ?>><?= e((string) $opt['label']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="row-actions">
                  <button class="btn btn-primary btn-sm" type="submit">Salva</button>
                  <button class="btn btn-ghost btn-sm" type="submit" formaction="<?= e($folderPostPath . '/' . $fid . '/elimina') ?>" data-confirm="Eliminare la cartella «<?= e($fname) ?>»? Il contenuto verrà spostato nella cartella superiore."><?= icon('trash', 'btn-icon') ?> Elimina</button>
                </div>
              </form>
            </details>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
      <?php foreach ($items as $row):
        if ($libraryMode) {
            $mine = (int) ($row['user_id'] ?? 0) === $currentUserId;
            $mode = (string) ($row['share_mode'] ?? 'private');
            $assetId = (int) ($row['asset_id'] ?? 0);
            $manageable = !empty($row['manageable']) && $mine && $assetId > 0;
            $path = (string) ($row['path'] ?? '#');
            $title = (string) (($row['title'] ?? '') !== '' ? $row['title'] : ($row['original_name'] ?? 'File'));
            $original = (string) ($row['original_name'] ?? $title);
            $ext = strtoupper((string) pathinfo($original, PATHINFO_EXTENSION));
            $sizeLabel = \App\Models\CompanyAsset::formatSize((int) ($row['size_bytes'] ?? 0));
            $typeLabel = file_type_label((string) ($row['file_type'] ?? ''));
            $sourceLabel = (string) ($row['source_label'] ?? '');
            $sourceUrl = (string) ($row['source_url'] ?? '');
            $detail = (string) ($row['detail'] ?? '');
            $downloadHref = $manageable
                ? ('/app/file/' . $assetId . '/scarica')
                : $path;
            $editHref = $manageable ? ('#asset-edit-' . $assetId) : $sourceUrl;
            $sharedIds = $manageable ? \App\Models\CompanyAsset::sharedUserIds($assetId) : [];
            $raw = is_array($row['raw'] ?? null) ? $row['raw'] : [];
        } else {
            $mine = (int) ($row['user_id'] ?? 0) === $currentUserId;
            $mode = (string) ($row['share_mode'] ?? 'private');
            $assetId = (int) ($row['id'] ?? 0);
            $manageable = $mine && $assetId > 0;
            $path = (string) ($row['path'] ?? '#');
            $title = (string) ($row['title'] ?: $row['original_name']);
            $original = (string) ($row['original_name'] ?? $title);
            $ext = strtoupper((string) pathinfo($original, PATHINFO_EXTENSION));
            $sizeLabel = \App\Models\CompanyAsset::formatSize((int) ($row['size_bytes'] ?? 0));
            $typeLabel = '';
            $sourceLabel = '';
            $sourceUrl = '';
            $detail = '';
            $downloadHref = $path;
            $editHref = '#asset-edit-' . $assetId;
            $sharedIds = $mine ? \App\Models\CompanyAsset::sharedUserIds($assetId) : [];
            $raw = $row;
        }
        $readers = ($mine && $assetId > 0 && in_array($mode, ['company', 'selected'], true))
            ? (is_array($readersByAsset[$assetId] ?? null) ? $readersByAsset[$assetId] : [])
            : [];
        $readerNames = array_values(array_filter(array_map(
            static fn (array $r): string => trim((string) ($r['name'] ?? '')),
            $readers
        ), static fn (string $n): bool => $n !== ''));
        $readerCount = count($readerNames);
        $readerTip = $readerCount > 0
            ? ('Letto da: ' . implode(', ', $readerNames))
            : 'Non ancora letto da nessuno';
      ?>
        <article class="asset-card"<?= $manageable ? ' id="asset-edit-' . $assetId . '"' : '' ?>>
          <div class="asset-row">
            <a class="asset-main" href="<?= e($path) ?>" target="_blank" rel="noopener">
              <span class="asset-icon"><?= e($ext !== '' ? $ext : 'FILE') ?></span>
              <span class="asset-copy">
                <strong class="asset-title-row">
                  <span><?= e($title) ?></span>
                  <?php if ($mine && in_array($mode, ['company', 'selected'], true)): ?>
                    <span
                      class="board-read-badge asset-read-badge<?= $readerCount === 0 ? ' is-empty' : '' ?>"
                      tabindex="0"
                      title="<?= e($readerTip) ?>"
                      aria-label="<?= e($readerTip) ?>"
                      data-tip="<?= e($readerTip) ?>"
                    >
                      <?= icon('eye', 'btn-icon board-ico') ?>
                      <span class="board-read-count"><?= $readerCount ?></span>
                    </span>
                  <?php endif; ?>
                </strong>
                <span class="muted asset-meta">
                  <span class="asset-size"><?= e($sizeLabel) ?></span>
                  <?php if ($typeLabel !== ''): ?> · <?= e($typeLabel) ?><?php endif; ?>
                  <?php if ($sourceLabel !== ''): ?> · <?= e($sourceLabel) ?><?php endif; ?>
                  · <?= e($shareLabels[$mode] ?? $mode) ?>
                  <?php if ($isDocuments && trim((string) ($row['supplier'] ?? '')) !== ''): ?> · <?= e((string) $row['supplier']) ?><?php endif; ?>
                  <?php if ($isDocuments && trim((string) ($row['invoice_number'] ?? '')) !== ''): ?> · Fatt. <?= e((string) $row['invoice_number']) ?><?php endif; ?>
                  <?php if ($isDocuments && !empty($row['document_date'])): ?> · <?= e(date('d/m/Y', strtotime((string) $row['document_date']) ?: time())) ?><?php endif; ?>
                  <?php if ($isDocuments && !empty($row['expires_on'])): ?> · Scade <?= e(date('d/m/Y', strtotime((string) $row['expires_on']) ?: time())) ?><?php endif; ?>
                  <?php if ($isDocuments && (int) ($row['remind_expiry'] ?? 0) === 1 && !empty($row['expires_on'])): ?> · Promemoria<?php endif; ?>
                  <?php if ($detail !== ''): ?> · <?= e($detail) ?><?php endif; ?>
                  <?php if (!$mine && (string) ($row['owner_name'] ?? '') !== ''): ?> · di <?= e((string) $row['owner_name']) ?><?php endif; ?>
                </span>
              </span>
            </a>
            <div class="asset-actions">
              <a class="icon-action" href="<?= e($path) ?>" target="_blank" rel="noopener" aria-label="Visualizza <?= e($title) ?>" title="Visualizza"><?= icon('eye', 'nav-icon') ?></a>
              <?php if (!$isDocuments): ?>
                <a class="icon-action" href="<?= e($downloadHref) ?>"<?= str_starts_with($downloadHref, '/app/file/') ? '' : ' download="' . e($original) . '"' ?> aria-label="Scarica <?= e($title) ?>" title="Scarica"><?= icon('download', 'nav-icon') ?></a>
              <?php endif; ?>
              <?php if ($manageable): ?>
                <button class="icon-action" type="button" data-asset-toggle="<?= $assetId ?>" aria-label="Modifica <?= e($title) ?>" title="Modifica"><?= icon('pencil', 'nav-icon') ?></button>
                <form method="post" action="<?= e($postPath . '/' . $assetId . '/elimina') ?>" data-confirm="<?= $isDocuments ? 'Eliminare questo documento?' : 'Spostare questo file nel cestino?' ?>">
                  <?= csrf_field() ?>
                  <button class="icon-action icon-action-danger" type="submit" aria-label="Elimina <?= e($title) ?>" title="Elimina"><?= icon('trash', 'nav-icon') ?></button>
                </form>
              <?php elseif ($sourceUrl !== ''): ?>
                <a class="icon-action" href="<?= e($sourceUrl) ?>" aria-label="Apri origine <?= e($title) ?>" title="Modifica"><?= icon('pencil', 'nav-icon') ?></a>
              <?php endif; ?>
            </div>
          </div>
          <?php if ($manageable): ?>
            <details class="asset-share" data-asset-details="<?= $assetId ?>">
              <summary><?= $isDocuments ? 'Dettagli' : 'Modifica' ?></summary>
              <form method="post" action="<?= e($postPath . '/' . $assetId . '/condividi') ?>">
                <?= csrf_field() ?>
                <div class="field">
                  <label>Titolo</label>
                  <input name="title" value="<?= e((string) ($raw['title'] ?? $title)) ?>">
                </div>
                <?php if (!$isDocuments): ?>
                  <div class="field">
                    <label for="asset-type-<?= $assetId ?>">Tipo file</label>
                    <select id="asset-type-<?= $assetId ?>" name="file_type">
                      <option value="">— Nessuno —</option>
                      <?php foreach ($fileTypes as $value => $label): ?>
                        <option value="<?= e((string) $value) ?>" <?= (string) ($raw['file_type'] ?? '') === (string) $value ? 'selected' : '' ?>><?= e((string) $label) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                <?php endif; ?>
                <div class="field">
                  <label for="asset-folder-<?= $assetId ?>">Cartella</label>
                  <?php
                  $assetFolderId = isset($raw['folder_id']) && $raw['folder_id'] !== null && (int) $raw['folder_id'] > 0
                      ? (int) $raw['folder_id']
                      : 0;
                  ?>
                  <select id="asset-folder-<?= $assetId ?>" name="folder_id">
                    <option value="0" <?= $assetFolderId === 0 ? 'selected' : '' ?>>Radice</option>
                    <?php foreach ($folderOptions as $opt): ?>
                      <option value="<?= (int) $opt['id'] ?>" <?= $assetFolderId === (int) $opt['id'] ? 'selected' : '' ?>><?= e((string) $opt['label']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <?php if ($isDocuments): ?>
                  <div class="upload-fields upload-fields-doc">
                    <div class="field">
                      <label>Fornitore</label>
                      <input name="supplier" maxlength="200" value="<?= e((string) ($raw['supplier'] ?? '')) ?>">
                    </div>
                    <div class="field">
                      <label>Categoria</label>
                      <input name="category" maxlength="160" value="<?= e((string) ($raw['category'] ?? '')) ?>">
                    </div>
                    <div class="field">
                      <label>Centro di costo</label>
                      <input name="cost_center" maxlength="120" value="<?= e((string) ($raw['cost_center'] ?? '')) ?>" placeholder="(opzionale)">
                    </div>
                    <div class="field">
                      <label>Descrizione</label>
                      <input name="description" maxlength="2000" value="<?= e((string) ($raw['description'] ?? '')) ?>">
                    </div>
                    <div class="field">
                      <label>N° fattura acquisto</label>
                      <input name="invoice_number" maxlength="80" value="<?= e((string) ($raw['invoice_number'] ?? '')) ?>">
                    </div>
                    <div class="field">
                      <label>Data</label>
                      <input type="date" name="document_date" value="<?= e((string) ($raw['document_date'] ?? '')) ?>">
                    </div>
                    <div class="field">
                      <label>Valuta</label>
                      <?php $currency = (string) ($raw['currency'] ?? 'EUR'); ?>
                      <select name="currency">
                        <?php foreach (document_currencies() as $code => $label): ?>
                          <option value="<?= e($code) ?>" <?= $currency === $code ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="field">
                      <label>Data scadenza</label>
                      <input type="date" name="expires_on" value="<?= e((string) ($raw['expires_on'] ?? '')) ?>">
                    </div>
                    <div class="field field-check">
                      <label class="check">
                        <input type="checkbox" name="remind_expiry" value="1" <?= (int) ($raw['remind_expiry'] ?? 1) === 1 ? 'checked' : '' ?>>
                        Ricorda scadenza
                      </label>
                      <p class="muted field-hint">Crea o aggiorna la scadenza collegata (anche sul Calendario).</p>
                    </div>
                  </div>
                <?php endif; ?>
                <div class="field">
                  <label>Visibilità</label>
                  <select name="share_mode" data-share-mode>
                    <option value="private" <?= $mode === 'private' ? 'selected' : '' ?>>Solo io</option>
                    <option value="company" <?= $mode === 'company' ? 'selected' : '' ?>>Tutta l’azienda</option>
                    <option value="selected" <?= $mode === 'selected' ? 'selected' : '' ?>>Colleghi selezionati</option>
                  </select>
                </div>
                <div class="share-picks" data-share-picks <?= $mode === 'selected' ? '' : 'hidden' ?>>
                  <div class="share-grid">
                    <?php foreach ($members as $person):
                      if ((int) $person['id'] === $currentUserId) {
                          continue;
                      }
                      $pid = (int) $person['id'];
                    ?>
                      <label class="check">
                        <input type="checkbox" name="share_with[]" value="<?= $pid ?>" <?= in_array($pid, $sharedIds, true) ? 'checked' : '' ?>>
                        <?= e((string) $person['name']) ?>
                      </label>
                    <?php endforeach; ?>
                  </div>
                </div>
                <div class="row-actions">
                  <button class="btn btn-primary btn-sm" type="submit">Salva</button>
                  <button class="btn btn-ghost btn-sm" type="submit" formaction="<?= e($postPath . '/' . $assetId . '/elimina') ?>" data-confirm="<?= $isDocuments ? 'Eliminare questo elemento?' : 'Spostare questo file nel cestino?' ?>"><?= icon('trash', 'btn-icon') ?> Elimina</button>
                </div>
              </form>
            </details>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
    <?php if ($listOnly && $totalPages > 1): ?>
      <nav class="deadline-pager" style="margin-top:14px">
        <?php if ($page > 1): ?><a class="btn btn-ghost btn-sm" href="<?= e($pageHref($page - 1)) ?>">Precedente</a><?php endif; ?>
        <span class="muted">Pagina <?= (int) $page ?> / <?= (int) $totalPages ?> · <?= (int) $totalRows ?></span>
        <?php if ($page < $totalPages): ?><a class="btn btn-ghost btn-sm" href="<?= e($pageHref($page + 1)) ?>">Successiva</a><?php endif; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</section>
<script>
document.querySelectorAll('[data-asset-toggle]').forEach((btn) => {
  btn.addEventListener('click', () => {
    const id = btn.getAttribute('data-asset-toggle');
    const details = document.querySelector('[data-asset-details="' + id + '"]');
    if (!(details instanceof HTMLDetailsElement)) return;
    details.open = !details.open;
    if (details.open) {
      details.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
  });
});
document.querySelectorAll('[data-folder-toggle]').forEach((btn) => {
  btn.addEventListener('click', () => {
    const id = btn.getAttribute('data-folder-toggle');
    const details = document.querySelector('[data-folder-details="' + id + '"]');
    if (!(details instanceof HTMLDetailsElement)) return;
    details.open = !details.open;
    if (details.open) {
      details.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      const input = details.querySelector('input[name="name"]');
      if (input instanceof HTMLInputElement) input.focus();
    }
  });
});
document.querySelectorAll('[data-folder-open-create]').forEach((btn) => {
  btn.addEventListener('click', () => {
    const box = document.querySelector('[data-folder-create]');
    if (!(box instanceof HTMLDetailsElement)) return;
    box.open = true;
    box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    const input = box.querySelector('input[name="name"]');
    if (input instanceof HTMLInputElement) input.focus();
  });
});
</script>
