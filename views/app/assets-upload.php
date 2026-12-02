<?php
$kind = (string) ($kind ?? 'file');
$basePath = (string) ($basePath ?? '/app/file');
$members = is_array($members ?? null) ? $members : [];
$currentUserId = (int) ($currentUserId ?? 0);
$postPath = '/app/file';
$fileTypes = is_array($fileTypes ?? null) ? $fileTypes : file_types();
?>
<section class="card upload-hero">
  <p><a href="<?= e($basePath) ?>">← Torna ai file</a></p>
  <div class="section-head">
    <div>
      <p class="eyebrow">Spazio di lavoro</p>
      <h2>Carica file</h2>
      <p class="muted">Carica allegati di lavoro, foto e materiali. Scegli tipo e chi può vederli.</p>
    </div>
  </div>

  <form class="upload-dropzone" method="post" action="<?= e($postPath) ?>" enctype="multipart/form-data" data-upload-form>
    <?= csrf_field() ?>
    <input class="upload-input" type="file" name="asset" id="asset-file" required data-upload-input
           accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip,.png,.jpg,.jpeg,.webp,.gif,application/pdf,image/*">
    <label class="upload-panel" for="asset-file" data-upload-panel>
      <span class="upload-icon"><?= icon('folder') ?></span>
      <strong>Trascina qui o clicca per scegliere</strong>
      <span class="muted" data-upload-hint>PDF, Office, immagini, testo o ZIP · max 20 MB</span>
    </label>
    <div class="upload-fields">
      <div class="field">
        <label for="asset-title">Titolo</label>
        <input id="asset-title" name="title" maxlength="200" placeholder="Facoltativo: usa il nome del file">
      </div>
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
      <a class="btn btn-ghost" href="<?= e($basePath) ?>">Annulla</a>
    </div>
  </form>
</section>
