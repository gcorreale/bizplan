<?php
$attachments = is_array($attachments ?? null) ? $attachments : [];
$attachmentInputId = (string) ($attachmentInputId ?? 'record-attachments');
$attachmentCanEdit = !empty($attachmentCanEdit);
$attachmentHref = is_callable($attachmentHref ?? null) ? $attachmentHref : null;
?>
<div class="field field-span record-attachments">
  <label>Allegati</label>
  <?php if ($attachments !== []): ?>
    <ul class="report-attachments">
      <?php foreach ($attachments as $file):
        $href = $attachmentHref !== null
            ? (string) $attachmentHref($file)
            : (string) ($file['path'] ?? '');
      ?>
        <li>
          <a href="<?= e($href) ?>" target="_blank" rel="noopener">
            <?= e((string) ($file['original_name'] ?? 'file')) ?>
          </a>
          <?php if ($attachmentCanEdit): ?>
            <label class="check">
              <input type="checkbox" name="remove_attachments[]" value="<?= (int) ($file['id'] ?? 0) ?>">
              Rimuovi
            </label>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php elseif (!$attachmentCanEdit): ?>
    <p class="muted">Nessun allegato.</p>
  <?php endif; ?>
  <?php if ($attachmentCanEdit): ?>
    <div class="upload-dropzone report-upload" data-upload-form>
      <input
        class="upload-input"
        id="<?= e($attachmentInputId) ?>"
        type="file"
        name="attachments[]"
        accept="image/*,application/pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip,.png,.jpg,.jpeg,.webp,.gif,.p7m"
        multiple
        data-upload-input
      >
      <label class="upload-panel" for="<?= e($attachmentInputId) ?>" data-upload-panel>
        <span class="upload-icon"><?= icon('folder') ?></span>
        <strong>Trascina qui o clicca per scegliere</strong>
        <span
          class="muted"
          data-upload-hint
          data-upload-empty="PDF, immagini, Office o ZIP · più file · max 10 MB · anche foto da smartphone"
        >PDF, immagini, Office o ZIP · più file · max 10 MB · anche foto da smartphone</span>
      </label>
    </div>
  <?php endif; ?>
</div>
