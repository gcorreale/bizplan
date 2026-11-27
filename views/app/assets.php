<?php
$kind = (string) ($kind ?? 'document');
$basePath = (string) ($basePath ?? '/app/documenti');
$items = is_array($items ?? null) ? $items : [];
$members = is_array($members ?? null) ? $members : [];
$currentUserId = (int) ($currentUserId ?? 0);
$isDocuments = $kind === 'document';
$heading = $isDocuments ? 'Documenti aziendali' : 'File';
$lede = $isDocuments
    ? 'Carica contratti, certificati e documenti ufficiali. Condividili con tutta l’azienda o solo con alcuni colleghi.'
    : 'Carica allegati di lavoro, foto e materiali. Scegli chi può vederli.';
$shareLabels = [
    'private' => 'Solo io',
    'company' => 'Tutta l’azienda',
    'selected' => 'Colleghi selezionati',
];
?>
<section class="card upload-hero">
  <div class="section-head">
    <div>
      <p class="eyebrow"><?= $isDocuments ? 'Archivio ufficiale' : 'Spazio di lavoro' ?></p>
      <h2><?= e($heading) ?></h2>
      <p class="muted"><?= e($lede) ?></p>
    </div>
  </div>

  <form class="upload-dropzone" method="post" action="<?= e($basePath) ?>" enctype="multipart/form-data" data-upload-form>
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
      <div class="field">
        <label for="asset-share">Condivisione</label>
        <select id="asset-share" name="share_mode" data-share-mode>
          <option value="private">Solo io</option>
          <option value="company">Tutta l’azienda</option>
          <option value="selected">Colleghi selezionati</option>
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

<section class="card" style="margin-top:18px">
  <div class="section-head">
    <h2><?= $isDocuments ? 'Archivio' : 'I tuoi file' ?></h2>
  </div>
  <?php if ($items === []): ?>
    <p class="muted">Nessun elemento ancora. Carica il primo qui sopra.</p>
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
                <?php if (!$mine): ?> · di <?= e((string) ($row['owner_name'] ?? 'Collega')) ?><?php endif; ?>
              </span>
            </span>
          </a>
          <?php if ($mine): ?>
            <details class="asset-share">
              <summary>Condividi</summary>
              <form method="post" action="<?= e($basePath . '/' . (int) $row['id'] . '/condividi') ?>">
                <?= csrf_field() ?>
                <div class="field">
                  <label>Titolo</label>
                  <input name="title" value="<?= e((string) $row['title']) ?>">
                </div>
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
                  <button class="btn btn-ghost btn-sm" type="submit" formaction="<?= e($basePath . '/' . (int) $row['id'] . '/elimina') ?>" data-confirm="Eliminare questo elemento?"><?= icon('trash', 'btn-icon') ?> Elimina</button>
                </div>
              </form>
            </details>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
