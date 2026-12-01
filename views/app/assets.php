<?php
$kind = (string) ($kind ?? 'document');
$basePath = (string) ($basePath ?? '/app/documenti');
$items = is_array($items ?? null) ? $items : [];
$members = is_array($members ?? null) ? $members : [];
$currentUserId = (int) ($currentUserId ?? 0);
$isDocuments = $kind === 'document';
$listOnly = !empty($listOnly) || !$isDocuments;
$heading = $isDocuments ? 'Documenti aziendali' : 'Files';
$postPath = $isDocuments ? '/app/documenti' : '/app/file';
$lede = $isDocuments
    ? 'Carica contratti, certificati e documenti ufficiali. Condividili con tutta l’azienda o solo con alcuni colleghi.'
    : 'Allegati di lavoro, foto e materiali condivisi con l’azienda.';
$shareLabels = [
    'private' => 'Solo io',
    'company' => 'Tutta l’azienda',
    'selected' => 'Colleghi selezionati',
];
$q = (string) ($q ?? '');
$shareFilter = (string) ($shareFilter ?? '');
$perPage = (int) ($perPage ?? 25);
$page = (int) ($page ?? 1);
$totalPages = (int) ($totalPages ?? 1);
$totalRows = (int) ($totalRows ?? count($items));
$queryBase = array_filter([
    'q' => $q !== '' ? $q : null,
    'condivisione' => $shareFilter !== '' ? $shareFilter : null,
    'per_page' => $perPage !== 25 ? (string) $perPage : null,
], static fn ($v) => $v !== null && $v !== '');
$pageHref = static function (int $target) use ($basePath, $queryBase): string {
    $query = $queryBase;
    if ($target > 1) {
        $query['page'] = (string) $target;
    }

    return $basePath . ($query !== [] ? '?' . http_build_query($query) : '');
};
?>
<?php if (!$listOnly): ?>
<section class="card upload-hero">
  <div class="section-head">
    <div>
      <p class="eyebrow">Archivio ufficiale</p>
      <h2><?= e($heading) ?></h2>
      <p class="muted"><?= e($lede) ?></p>
    </div>
  </div>

  <form class="upload-dropzone" method="post" action="<?= e($postPath) ?>" enctype="multipart/form-data" data-upload-form>
    <?= csrf_field() ?>
    <input class="upload-input" type="file" name="asset" id="asset-file" required data-upload-input
           accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip,.png,.jpg,.jpeg,.webp,.gif,application/pdf,image/*">
    <label class="upload-panel" for="asset-file" data-upload-panel>
      <span class="upload-icon"><?= icon('page') ?></span>
      <strong>Trascina qui o clicca per scegliere</strong>
      <span class="muted" data-upload-hint>PDF, Office, immagini, testo o ZIP · max 20 MB</span>
    </label>
    <div class="upload-fields">
      <div class="field">
        <label for="asset-title">Titolo</label>
        <input id="asset-title" name="title" maxlength="200" placeholder="Facoltativo: usa il nome del file">
      </div>
      <div class="field">
        <label for="asset-share">Condivisione</label>
        <select id="asset-share" name="share_mode" data-share-mode>
          <option value="private">Solo io</option>
          <option value="company">Tutta l’azienda</option>
          <option value="selected">Colleghi selezionati</option>
        </select>
      </div>
    </div>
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
    </div>
    <div class="share-picks" data-share-picks hidden>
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
      <button class="btn btn-primary" type="submit"><?= icon('plus', 'btn-icon') ?> Carica</button>
    </div>
  </form>
</section>
<?php else: ?>
<div class="page-action page-action-mobile-sticky">
  <a class="btn btn-accent" href="<?= e($basePath) ?>/carica"><?= icon('plus', 'btn-icon') ?> Carica file</a>
</div>
<?php endif; ?>

<section class="card" style="margin-top:<?= $listOnly ? '0' : '18px' ?>">
  <div class="section-head">
    <div>
      <?php if ($listOnly): ?>
        <p class="eyebrow">Spazio di lavoro</p>
        <h2><?= e($heading) ?></h2>
        <p class="muted"><?= e($lede) ?></p>
      <?php else: ?>
        <h2>Archivio</h2>
      <?php endif; ?>
    </div>
  </div>
  <?php if ($listOnly): ?>
    <form class="filters" method="get" action="<?= e($basePath) ?>" style="margin-bottom:14px">
      <div class="deadline-search-row">
        <div class="field" style="margin:0">
          <label for="file-q">Cerca</label>
          <input id="file-q" name="q" value="<?= e($q) ?>" placeholder="Titolo, nome file…" autocomplete="off">
        </div>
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
          <?php if ($q !== '' || $shareFilter !== '' || $perPage !== 25): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e($basePath) ?>">Azzera</a>
          <?php endif; ?>
        </div>
      </div>
    </form>
  <?php endif; ?>
  <?php if ($items === []): ?>
    <p class="muted">Nessun elemento ancora. <?php if ($listOnly): ?><a href="<?= e($basePath) ?>/carica">Carica il primo</a>.<?php else: ?>Carica il primo qui sopra.<?php endif; ?></p>
  <?php else: ?>
    <div class="asset-list">
      <?php foreach ($items as $row):
        $mine = (int) ($row['user_id'] ?? 0) === $currentUserId;
        $mode = (string) ($row['share_mode'] ?? 'private');
        $sharedIds = $mine ? \App\Models\CompanyAsset::sharedUserIds((int) $row['id']) : [];
        $ext = strtoupper((string) pathinfo((string) ($row['original_name'] ?? ''), PATHINFO_EXTENSION));
      ?>
        <article class="asset-card">
          <a class="asset-main" href="<?= e((string) $row['path']) ?>" target="_blank" rel="noopener">
            <span class="asset-icon"><?= e($ext !== '' ? $ext : 'FILE') ?></span>
            <span class="asset-copy">
              <strong><?= e((string) ($row['title'] ?: $row['original_name'])) ?></strong>
              <span class="muted">
                <?= e(\App\Models\CompanyAsset::formatSize((int) ($row['size_bytes'] ?? 0))) ?>
                · <?= e($shareLabels[$mode] ?? $mode) ?>
                <?php if ($isDocuments && trim((string) ($row['supplier'] ?? '')) !== ''): ?> · <?= e((string) $row['supplier']) ?><?php endif; ?>
                <?php if ($isDocuments && trim((string) ($row['invoice_number'] ?? '')) !== ''): ?> · Fatt. <?= e((string) $row['invoice_number']) ?><?php endif; ?>
                <?php if ($isDocuments && !empty($row['document_date'])): ?> · <?= e(date('d/m/Y', strtotime((string) $row['document_date']) ?: time())) ?><?php endif; ?>
                <?php if ($isDocuments && trim((string) ($row['cost_center'] ?? '')) !== ''): ?> · CdC <?= e((string) $row['cost_center']) ?><?php endif; ?>
                <?php if (!$mine): ?> · di <?= e((string) ($row['owner_name'] ?? 'Collega')) ?><?php endif; ?>
              </span>
            </span>
          </a>
          <?php if ($mine): ?>
            <details class="asset-share">
              <summary><?= $isDocuments ? 'Dettagli' : 'Condividi' ?></summary>
              <form method="post" action="<?= e($postPath . '/' . (int) $row['id'] . '/condividi') ?>">
                <?= csrf_field() ?>
                <div class="field">
                  <label>Titolo</label>
                  <input name="title" value="<?= e((string) $row['title']) ?>">
                </div>
                <?php if ($isDocuments): ?>
                  <div class="upload-fields upload-fields-doc">
                    <div class="field">
                      <label>Fornitore</label>
                      <input name="supplier" maxlength="200" value="<?= e((string) ($row['supplier'] ?? '')) ?>">
                    </div>
                    <div class="field">
                      <label>Categoria</label>
                      <input name="category" maxlength="160" value="<?= e((string) ($row['category'] ?? '')) ?>">
                    </div>
                    <div class="field">
                      <label>Centro di costo</label>
                      <input name="cost_center" maxlength="120" value="<?= e((string) ($row['cost_center'] ?? '')) ?>" placeholder="(opzionale)">
                    </div>
                    <div class="field">
                      <label>Descrizione</label>
                      <input name="description" maxlength="2000" value="<?= e((string) ($row['description'] ?? '')) ?>">
                    </div>
                    <div class="field">
                      <label>N° fattura acquisto</label>
                      <input name="invoice_number" maxlength="80" value="<?= e((string) ($row['invoice_number'] ?? '')) ?>">
                    </div>
                    <div class="field">
                      <label>Data</label>
                      <input type="date" name="document_date" value="<?= e((string) ($row['document_date'] ?? '')) ?>">
                    </div>
                    <div class="field">
                      <label>Valuta</label>
                      <?php $currency = (string) ($row['currency'] ?? 'EUR'); ?>
                      <select name="currency">
                        <?php foreach (document_currencies() as $code => $label): ?>
                          <option value="<?= e($code) ?>" <?= $currency === $code ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                      </select>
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
                  <button class="btn btn-ghost btn-sm" type="submit" formaction="<?= e($postPath . '/' . (int) $row['id'] . '/elimina') ?>" data-confirm="Eliminare questo elemento?"><?= icon('trash', 'btn-icon') ?> Elimina</button>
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
