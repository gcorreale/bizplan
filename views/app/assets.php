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
    : 'Tutti i file visibili: caricati qui, dalla Rubrica, Bacheca, Rapportini, Prima nota, Schede contabili e Componenti. I documenti aziendali restano solo in Azienda → Documenti.';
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
$folderCounts = is_array($folderCounts ?? null) ? $folderCounts : [];
$folderBreadcrumb = is_array($folderBreadcrumb ?? null) ? $folderBreadcrumb : [];
$folderId = isset($folderId) && $folderId !== null && (int) $folderId > 0 ? (int) $folderId : null;
$canManageFolders = !empty($canManageFolders);
$folderCreatePath = (string) ($folderCreatePath ?? (
    $basePath . '/cartelle/nuova' . ($folderId !== null ? ('?cartella=' . $folderId) : '')
));
$itemsLabel = $isDocuments ? 'Documenti' : 'File';
$bulkPostPath = $postPath . '/massive';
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
$insideFolder = $folderId !== null;
$currentFolderName = $insideFolder && $folderBreadcrumb !== []
    ? (string) ($folderBreadcrumb[count($folderBreadcrumb) - 1]['name'] ?? 'Cartella')
    : '';
$parentFolderId = null;
if ($insideFolder && count($folderBreadcrumb) >= 2) {
    $parentFolderId = (int) $folderBreadcrumb[count($folderBreadcrumb) - 2]['id'];
}
$folderEmpty = $insideFolder && $folders === [] && $items === [] && !$hasFilters;
?>
<div class="page-action page-action-mobile-sticky">
  <a class="btn btn-accent" href="<?= e($createPath) ?>"><?= icon('plus', 'btn-icon') ?> <?= e($createLabel) ?></a>
  <?php if ($canManageFolders): ?>
    <a class="btn btn-ghost" href="<?= e($folderCreatePath) ?>"><?= icon('folder', 'btn-icon') ?> Nuova cartella</a>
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
      <?php if ($insideFolder): ?>
        <h2 class="asset-folder-heading">
          <span class="asset-folder-heading-icon" aria-hidden="true"><?= icon('folder', 'nav-icon') ?></span>
          Cartella: <?= e($currentFolderName !== '' ? $currentFolderName : 'Cartella') ?>
        </h2>
        <p class="muted"><?= e($heading) ?> · stai navigando nelle cartelle.</p>
      <?php else: ?>
        <h2><?= e($heading) ?></h2>
        <p class="muted"><?= e($lede) ?></p>
      <?php endif; ?>
    </div>
  </div>
  <nav class="asset-breadcrumb" aria-label="Percorso cartelle">
    <?php if ($insideFolder): ?>
      <a class="asset-breadcrumb-root" href="<?= e($folderHref(null)) ?>"><?= icon('home', 'btn-icon') ?> Radice</a>
    <?php else: ?>
      <span class="asset-breadcrumb-current" aria-current="page"><?= icon('home', 'btn-icon') ?> Radice</span>
    <?php endif; ?>
    <?php foreach ($folderBreadcrumb as $crumb): ?>
      <span class="asset-breadcrumb-sep" aria-hidden="true">›</span>
      <?php if ((int) $crumb['id'] === (int) ($folderId ?? 0)): ?>
        <span class="asset-breadcrumb-current" aria-current="page"><?= e((string) $crumb['name']) ?></span>
      <?php else: ?>
        <a href="<?= e($folderHref((int) $crumb['id'])) ?>"><?= e((string) $crumb['name']) ?></a>
      <?php endif; ?>
    <?php endforeach; ?>
  </nav>
  <?php if ($insideFolder || $folderOptions !== []): ?>
    <div class="asset-folder-nav">
      <?php if ($insideFolder): ?>
        <a class="btn btn-ghost btn-sm" href="<?= e($folderHref(null)) ?>"><?= icon('home', 'btn-icon') ?> Torna a Radice</a>
        <a class="btn btn-ghost btn-sm" href="<?= e($folderHref($parentFolderId)) ?>"><?= icon('chevron-up', 'btn-icon') ?> Cartella superiore</a>
      <?php endif; ?>
      <?php if ($folderOptions !== []): ?>
        <form class="asset-folder-jump" method="get" action="<?= e($basePath) ?>">
          <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>
          <?php if ($shareFilter !== ''): ?><input type="hidden" name="condivisione" value="<?= e($shareFilter) ?>"><?php endif; ?>
          <?php if ($typeFilter !== ''): ?><input type="hidden" name="tipo" value="<?= e($typeFilter) ?>"><?php endif; ?>
          <?php if ($sourceFilter !== ''): ?><input type="hidden" name="origine" value="<?= e($sourceFilter) ?>"><?php endif; ?>
          <?php if ($perPage !== 25): ?><input type="hidden" name="per_page" value="<?= (int) $perPage ?>"><?php endif; ?>
          <label for="asset-folder-jump">Tutte le cartelle</label>
          <select id="asset-folder-jump" name="cartella" data-asset-folder-jump>
            <option value="0" <?= !$insideFolder ? 'selected' : '' ?>>Radice</option>
            <?php foreach ($folderOptions as $opt): ?>
              <option value="<?= (int) $opt['id'] ?>" <?= $folderId === (int) $opt['id'] ? 'selected' : '' ?>><?= e((string) $opt['label']) ?></option>
            <?php endforeach; ?>
          </select>
          <button class="btn btn-ghost btn-sm" type="submit">Vai</button>
        </form>
      <?php endif; ?>
    </div>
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
    <?php if ($folderEmpty): ?>
      <div class="asset-empty-folder">
        <p class="asset-empty-folder-title"><?= icon('folder', 'btn-icon') ?> Questa cartella è vuota</p>
        <p class="muted">Non ci sono sottocartelle né <?= $isDocuments ? 'documenti' : 'file' ?> in «<?= e($currentFolderName !== '' ? $currentFolderName : 'Cartella') ?>».</p>
        <div class="row-actions">
          <a class="btn btn-primary btn-sm" href="<?= e($createPath) ?>"><?= icon('plus', 'btn-icon') ?> <?= e($createLabel) ?></a>
          <?php if ($canManageFolders): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e($folderCreatePath) ?>"><?= icon('folder', 'btn-icon') ?> Nuova sottocartella</a>
          <?php endif; ?>
          <a class="btn btn-ghost btn-sm" href="<?= e($folderHref($parentFolderId)) ?>"><?= icon('chevron-up', 'btn-icon') ?> Cartella superiore</a>
          <a class="btn btn-ghost btn-sm" href="<?= e($folderHref(null)) ?>"><?= icon('home', 'btn-icon') ?> Torna a Radice</a>
        </div>
      </div>
    <?php else: ?>
      <p class="muted">Nessun elemento ancora. <a href="<?= e($createPath) ?>"><?= $isDocuments ? 'Aggiungi il primo documento' : 'Carica il primo' ?></a><?php if ($canManageFolders): ?> oppure <a href="<?= e($folderCreatePath) ?>">crea una cartella</a><?php endif; ?>.</p>
    <?php endif; ?>
  <?php else: ?>
    <?php if ($folders !== []): ?>
      <div class="asset-section">
        <div class="asset-section-head">
          <h3>Cartelle</h3>
          <p class="muted"><?= count($folders) === 1 ? '1 cartella in questa posizione' : (count($folders) . ' cartelle in questa posizione') ?></p>
        </div>
        <div class="asset-list asset-folder-list">
          <?php foreach ($folders as $folderRow):
            $fid = (int) ($folderRow['id'] ?? 0);
            $fname = (string) ($folderRow['name'] ?? 'Cartella');
            $counts = is_array($folderCounts[$fid] ?? null) ? $folderCounts[$fid] : ['folders' => 0, 'assets' => 0, 'total' => 0];
            $totalInside = (int) ($counts['total'] ?? 0);
            $countLabel = $totalInside === 0
                ? 'Vuota'
                : ($totalInside === 1 ? '1 elemento' : ($totalInside . ' elementi'));
            $subParts = [];
            if ((int) ($counts['folders'] ?? 0) > 0) {
                $n = (int) $counts['folders'];
                $subParts[] = $n === 1 ? '1 sottocartella' : ($n . ' sottocartelle');
            }
            if ((int) ($counts['assets'] ?? 0) > 0) {
                $n = (int) $counts['assets'];
                $subParts[] = $n === 1
                    ? ($isDocuments ? '1 documento' : '1 file')
                    : ($n . ($isDocuments ? ' documenti' : ' file'));
            }
          ?>
            <article class="asset-card asset-folder-card" id="folder-edit-<?= $fid ?>">
              <div class="asset-row">
                <a class="asset-main asset-folder-open" href="<?= e($folderHref($fid)) ?>">
                  <span class="asset-icon asset-icon-folder" aria-hidden="true"><?= icon('folder', 'nav-icon') ?></span>
                  <span class="asset-copy">
                    <strong class="asset-title-row"><span><?= e($fname) ?></span></strong>
                    <span class="muted asset-meta">
                      Cartella · <?= e($countLabel) ?>
                      <?php if ($subParts !== []): ?> (<?= e(implode(', ', $subParts)) ?>)<?php endif; ?>
                    </span>
                  </span>
                </a>
                <div class="asset-actions asset-actions-labeled">
                  <a class="btn btn-ghost btn-sm" href="<?= e($folderHref($fid)) ?>"><?= icon('folder', 'btn-icon') ?> Apri</a>
                  <?php if ($canManageFolders): ?>
                    <button class="btn btn-ghost btn-sm" type="button" data-folder-toggle="<?= $fid ?>"><?= icon('pencil', 'btn-icon') ?> Rinomina</button>
                    <form method="post" action="<?= e($folderPostPath . '/' . $fid . '/elimina') ?>" data-confirm="Eliminare la cartella «<?= e($fname) ?>»? Il contenuto verrà spostato nella cartella superiore.">
                      <?= csrf_field() ?>
                      <button class="btn btn-ghost btn-sm asset-btn-danger" type="submit"><?= icon('trash', 'btn-icon') ?> Elimina</button>
                    </form>
                  <?php endif; ?>
                </div>
              </div>
              <?php if ($canManageFolders): ?>
                <details class="asset-share" data-folder-details="<?= $fid ?>">
                  <summary class="asset-panel-summary">Rinomina cartella</summary>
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
        </div>
      </div>
    <?php endif; ?>

    <div class="asset-section">
      <div class="asset-section-head">
        <h3><?= e($itemsLabel) ?></h3>
        <p class="muted">
          <?php if ($items === []): ?>
            Nessun <?= $isDocuments ? 'documento' : 'file' ?> in questa posizione
          <?php else: ?>
            <?= count($items) === 1
                ? ('1 ' . ($isDocuments ? 'documento' : 'file') . ' in questa pagina')
                : (count($items) . ' ' . ($isDocuments ? 'documenti' : 'file') . ' in questa pagina') ?>
          <?php endif; ?>
        </p>
      </div>
      <?php if ($items === []): ?>
        <p class="muted">Carica da <a href="<?= e($createPath) ?>"><?= e($createLabel) ?></a>.</p>
      <?php else: ?>
        <form
          id="asset-bulk-form"
          method="post"
          action="<?= e($bulkPostPath) ?>"
          class="asset-bulk-form"
          data-asset-bulk
          data-asset-bulk-delete-one="<?= e($isDocuments ? 'Eliminare 1 documento selezionato?' : 'Spostare 1 file selezionato nel cestino?') ?>"
          data-asset-bulk-delete-many-prefix="<?= e($isDocuments ? 'Eliminare ' : 'Spostare nel cestino ') ?>"
          data-asset-bulk-delete-many-suffix="<?= e($isDocuments ? ' documenti selezionati?' : ' file selezionati?') ?>"
        >
          <?= csrf_field() ?>
          <?php if ($folderId !== null): ?>
            <input type="hidden" name="cartella" value="<?= (int) $folderId ?>">
          <?php endif; ?>
          <div class="asset-bulk-toolbar">
            <label class="check asset-bulk-selectall">
              <input type="checkbox" data-asset-select-all>
              Seleziona tutto
            </label>
            <div class="asset-bulk-bar" data-asset-bulk-bar hidden>
              <span class="asset-bulk-count" data-asset-bulk-count>0 selezionati</span>
              <span class="asset-bulk-dest">
                <label for="asset-bulk-folder">Sposta in:</label>
                <select id="asset-bulk-folder" name="folder_id" data-asset-bulk-folder>
                  <option value="0">Radice</option>
                  <?php foreach ($folderOptions as $opt): ?>
                    <option value="<?= (int) $opt['id'] ?>"><?= e((string) $opt['label']) ?></option>
                  <?php endforeach; ?>
                </select>
                <button class="btn btn-ghost btn-sm" type="submit" name="azione" value="sposta" data-asset-bulk-move><?= icon('move', 'btn-icon') ?> Sposta</button>
              </span>
              <button class="btn btn-ghost btn-sm asset-btn-danger" type="submit" name="azione" value="elimina" data-asset-bulk-delete data-confirm="Eliminare gli elementi selezionati?"><?= icon('trash', 'btn-icon') ?> Elimina</button>
              <button class="btn btn-ghost btn-sm" type="button" data-asset-bulk-clear>Deseleziona</button>
            </div>
          </div>
        </form>
        <div class="asset-list asset-file-list" data-asset-bulk-list>
      <?php foreach ($items as $row):
        if ($libraryMode) {
            $mine = (int) ($row['user_id'] ?? 0) === $currentUserId;
            $mode = (string) ($row['share_mode'] ?? 'private');
            $assetId = (int) ($row['asset_id'] ?? 0);
            $manageable = !empty($row['manageable']) && $assetId > 0 && (
                $mine || \App\Models\HouseholdAccess::isPrincipalOf($currentUserId, (int) ($row['user_id'] ?? 0))
            );
            $path = (string) ($row['path'] ?? '#');
            $itemTitle = (string) (($row['title'] ?? '') !== '' ? $row['title'] : ($row['original_name'] ?? 'File'));
            $original = (string) ($row['original_name'] ?? $itemTitle);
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
            $manageable = $assetId > 0 && (
                $mine || \App\Models\HouseholdAccess::canEditAsset($currentUserId, $row)
            );
            $path = (string) ($row['path'] ?? '#');
            $itemTitle = (string) ($row['title'] ?: $row['original_name']);
            $original = (string) ($row['original_name'] ?? $itemTitle);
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
        $assetFolderId = isset($raw['folder_id']) && $raw['folder_id'] !== null && (int) $raw['folder_id'] > 0
            ? (int) $raw['folder_id']
            : 0;
      ?>
        <article class="asset-card asset-file-card"<?= $manageable ? ' id="asset-edit-' . $assetId . '"' : '' ?>>
          <div class="asset-row">
            <?php if ($manageable): ?>
              <label class="asset-pick">
                <input type="checkbox" name="ids[]" value="<?= $assetId ?>" form="asset-bulk-form" data-asset-pick>
              </label>
            <?php else: ?>
              <span class="asset-pick is-empty" aria-hidden="true"></span>
            <?php endif; ?>
            <a class="asset-main" href="<?= e($path) ?>" target="_blank" rel="noopener">
              <span class="asset-icon"><?= e($ext !== '' ? $ext : 'FILE') ?></span>
              <span class="asset-copy">
                <strong class="asset-title-row">
                  <span><?= e($itemTitle) ?></span>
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
            <div class="asset-actions asset-actions-labeled">
              <?php
                $previewExt = strtolower((string) pathinfo($original, PATHINFO_EXTENSION));
                $canInlinePreview = in_array($previewExt, [
                    'pdf', 'docx', 'doc', 'xlsx', 'p7m', 'p7s',
                    'png', 'jpg', 'jpeg', 'webp', 'gif',
                    'txt', 'csv', 'json', 'xml', 'md', 'log',
                ], true);
              ?>
              <?php if ($canInlinePreview && ($assetId > 0 || ($path !== '' && $path !== '#'))): ?>
                <button
                  type="button"
                  class="btn btn-ghost btn-sm"
                  data-file-preview
                  data-preview-id="<?= (int) $assetId ?>"
                  data-preview-kind="<?= $isDocuments ? 'document' : 'file' ?>"
                  data-preview-name="<?= e($original) ?>"
                  data-preview-title="<?= e($itemTitle) ?>"
                  data-preview-path="<?= e($path) ?>"
                  data-download-url="<?= e($downloadHref) ?>"
                ><?= icon('eye', 'btn-icon') ?> Anteprima</button>
              <?php else: ?>
                <a class="btn btn-ghost btn-sm" href="<?= e($path) ?>" target="_blank" rel="noopener"><?= icon('eye', 'btn-icon') ?> Anteprima</a>
              <?php endif; ?>
              <?php if (!$isDocuments): ?>
                <a class="btn btn-ghost btn-sm" href="<?= e($downloadHref) ?>"<?= str_starts_with($downloadHref, '/app/file/') ? '' : ' download="' . e($original) . '"' ?>><?= icon('download', 'btn-icon') ?> Scarica</a>
              <?php endif; ?>
              <?php if ($manageable): ?>
                <button class="btn btn-ghost btn-sm" type="button" data-asset-toggle="<?= $assetId ?>"><?= icon('pencil', 'btn-icon') ?> Modifica</button>
                <button class="btn btn-ghost btn-sm" type="button" data-asset-move-toggle="<?= $assetId ?>"><?= icon('move', 'btn-icon') ?> Sposta</button>
                <form method="post" action="<?= e($postPath . '/' . $assetId . '/elimina') ?>" data-confirm="<?= $isDocuments ? 'Eliminare questo documento?' : 'Spostare questo file nel cestino?' ?>">
                  <?= csrf_field() ?>
                  <button class="btn btn-ghost btn-sm asset-btn-danger" type="submit"><?= icon('trash', 'btn-icon') ?> Elimina</button>
                </form>
              <?php elseif ($sourceUrl !== ''): ?>
                <a class="btn btn-ghost btn-sm" href="<?= e($sourceUrl) ?>"><?= icon('pencil', 'btn-icon') ?> Modifica</a>
              <?php endif; ?>
            </div>
          </div>
          <?php if ($manageable): ?>
            <details class="asset-share asset-move-panel" data-asset-move="<?= $assetId ?>">
              <summary class="asset-panel-summary">Sposta in cartella</summary>
              <form method="post" action="<?= e($postPath . '/' . $assetId . '/sposta') ?>" class="asset-inline-move">
                <?= csrf_field() ?>
                <label for="asset-move-folder-<?= $assetId ?>">Sposta in</label>
                <select id="asset-move-folder-<?= $assetId ?>" name="folder_id" required>
                  <option value="0" <?= $assetFolderId === 0 ? 'selected' : '' ?>>Radice</option>
                  <?php foreach ($folderOptions as $opt): ?>
                    <option value="<?= (int) $opt['id'] ?>" <?= $assetFolderId === (int) $opt['id'] ? 'selected' : '' ?>><?= e((string) $opt['label']) ?></option>
                  <?php endforeach; ?>
                </select>
                <button class="btn btn-primary btn-sm" type="submit"><?= icon('move', 'btn-icon') ?> Conferma</button>
                <button class="btn btn-ghost btn-sm" type="button" data-asset-move-cancel="<?= $assetId ?>">Annulla</button>
              </form>
            </details>
            <details class="asset-share" data-asset-details="<?= $assetId ?>">
              <summary class="asset-panel-summary"><?= $isDocuments ? 'Dettagli' : 'Modifica' ?></summary>
              <form method="post" action="<?= e($postPath . '/' . $assetId . '/condividi') ?>">
                <?= csrf_field() ?>
                <div class="field">
                  <label>Titolo</label>
                  <input name="title" value="<?= e((string) ($raw['title'] ?? $itemTitle)) ?>">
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
                    <?php $jobSelected = (int) ($raw['job_id'] ?? 0); $jobFieldId = 'asset-job-' . $assetId; require __DIR__ . '/../partials/job-select.php'; ?>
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
      <?php endif; ?>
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

<dialog class="file-viewer" id="file-viewer" aria-labelledby="file-viewer-title">
  <div class="file-viewer-shell">
    <header class="file-viewer-bar">
      <div class="file-viewer-meta">
        <strong id="file-viewer-title">Anteprima</strong>
        <span class="muted" data-file-viewer-type></span>
      </div>
      <div class="file-viewer-tools" data-file-viewer-tools hidden>
        <button type="button" class="btn btn-ghost btn-sm" data-fv-prev title="Pagina precedente">‹</button>
        <span class="file-viewer-page muted" data-fv-page>1 / 1</span>
        <button type="button" class="btn btn-ghost btn-sm" data-fv-next title="Pagina successiva">›</button>
        <button type="button" class="btn btn-ghost btn-sm" data-fv-zoom-out title="Riduci">−</button>
        <button type="button" class="btn btn-ghost btn-sm" data-fv-zoom-in title="Ingrandisci">+</button>
        <label class="file-viewer-search">
          <span class="visually-hidden">Cerca</span>
          <input type="search" data-fv-search placeholder="Cerca…" autocomplete="off">
        </label>
        <button type="button" class="btn btn-ghost btn-sm" data-fv-search-go>Trova</button>
      </div>
      <div class="file-viewer-actions">
        <a class="btn btn-ghost btn-sm" data-file-viewer-download href="#"><?= icon('download', 'btn-icon') ?> Scarica</a>
        <a class="btn btn-ghost btn-sm" data-file-viewer-extract hidden href="#"><?= icon('download', 'btn-icon') ?> Estratto</a>
        <button type="button" class="btn btn-ghost btn-sm" data-file-viewer-pdf><?= icon('page', 'btn-icon') ?> Salva come PDF</button>
        <button type="button" class="btn btn-primary btn-sm" data-file-viewer-close><?= icon('close', 'btn-icon') ?> Chiudi</button>
      </div>
    </header>
    <div class="file-viewer-sheets" data-file-viewer-sheets hidden></div>
    <div class="file-viewer-body" data-file-viewer-body>
      <p class="muted file-viewer-status" data-file-viewer-status>Caricamento…</p>
    </div>
  </div>
</dialog>
<script type="application/json" id="file-viewer-csrf"><?= json_encode(['token' => \App\Core\Csrf::token()], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<script src="/assets/js/file-viewer.js?v=4"></script>
