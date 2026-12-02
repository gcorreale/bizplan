<?php
$post = is_array($post ?? null) ? $post : null;
$editing = $post !== null;
$old = is_array($old ?? null) ? $old : [];
$errors = is_array($errors ?? null) ? $errors : [];
$attachments = is_array($attachments ?? null) ? $attachments : [];
$current = static function (string $key, mixed $fallback = '') use ($old, $post) {
    if (array_key_exists($key, $old)) {
        return $old[$key];
    }
    if ($post !== null && array_key_exists($key, $post) && $post[$key] !== null) {
        return $post[$key];
    }
    return $fallback;
};
// Default ON in creazione.
$sharedOn = (string) $current('shared_with_family', '1') === '1';
$color = \App\Models\BoardPost::normalizeColor((string) $current('color', '#F7E9A0'));
$colors = \App\Models\BoardPost::colors();
?>
<section class="card">
  <p><a href="<?= $editing ? '/app/bacheca/' . (int) $post['id'] : '/app/bacheca' ?>">← Bacheca</a></p>
  <div class="section-head">
    <h2><?= $editing ? 'Modifica post-it' : 'Nuovo post-it' ?></h2>
  </div>

  <form class="form" method="post" action="<?= $editing ? '/app/bacheca/' . (int) $post['id'] : '/app/bacheca' ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field field-span">
        <label for="board-title">Titolo</label>
        <input id="board-title" name="title" maxlength="200" value="<?= e((string) $current('title')) ?>" placeholder="Opzionale">
      </div>
      <div class="field field-span">
        <label for="board-body">Testo</label>
        <?php $bodyHtml = (string) $current('body'); ?>
        <div class="rich-editor" data-rich-editor>
          <div class="rich-toolbar" role="toolbar" aria-label="Formattazione testo">
            <button type="button" class="rich-btn" data-rich-cmd="bold" title="Grassetto"><strong>B</strong></button>
            <button type="button" class="rich-btn" data-rich-cmd="italic" title="Corsivo"><em>I</em></button>
            <button type="button" class="rich-btn" data-rich-cmd="underline" title="Sottolineato"><span style="text-decoration:underline">U</span></button>
            <button type="button" class="rich-btn" data-rich-cmd="insertUnorderedList" title="Elenco">• Elenco</button>
            <button type="button" class="rich-btn" data-rich-cmd="insertOrderedList" title="Elenco numerato">1. Elenco</button>
            <button type="button" class="rich-btn" data-rich-cmd="createLink" title="Link">Link</button>
            <button type="button" class="rich-btn" data-rich-cmd="removeFormat" title="Rimuovi formato">Pulisci</button>
          </div>
          <div
            class="rich-surface"
            id="board-body"
            contenteditable="true"
            role="textbox"
            aria-multiline="true"
            data-rich-surface
            data-placeholder="Scrivi il messaggio…"
          ><?= $bodyHtml !== '' && $bodyHtml !== strip_tags($bodyHtml) ? rich_text($bodyHtml) : nl2br(e($bodyHtml)) ?></div>
          <textarea name="body" hidden data-rich-input><?= e($bodyHtml) ?></textarea>
        </div>
        <?php if (!empty($errors['body'])): ?><span class="field-error"><?= e($errors['body']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label for="board-color">Colore</label>
        <select id="board-color" name="color">
          <?php foreach ($colors as $hex => $label): ?>
            <option value="<?= e($hex) ?>" <?= strtoupper($color) === strtoupper($hex) ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field" style="display:flex;align-items:flex-end">
        <label class="check">
          <input type="checkbox" name="shared_with_family" value="1" <?= $sharedOn ? 'checked' : '' ?>>
          Condividi con azienda
        </label>
      </div>
      <div class="field field-span">
        <label for="board-files">Allegati</label>
        <div class="upload-dropzone" data-upload-form>
          <input
            class="upload-input"
            id="board-files"
            type="file"
            name="attachments[]"
            accept="image/*,application/pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip,.png,.jpg,.jpeg,.webp,.gif"
            multiple
            data-upload-input
          >
          <label class="upload-panel" for="board-files" data-upload-panel>
            <span class="upload-icon"><?= icon('folder') ?></span>
            <strong>Trascina qui o clicca per scegliere</strong>
            <span
              class="muted"
              data-upload-hint
              data-upload-empty="PDF, Office, immagini, testo o ZIP · max 10 MB ciascuno"
            >PDF, Office, immagini, testo o ZIP · max 10 MB ciascuno</span>
          </label>
        </div>
      </div>
    </div>

    <?php if ($editing && $attachments !== []): ?>
      <h3>Allegati già presenti</h3>
      <ul class="board-att-list">
        <?php foreach ($attachments as $att): ?>
          <li class="board-att-row">
            <a href="<?= e((string) ($att['path'] ?? '#')) ?>" target="_blank" rel="noopener"><?= e((string) ($att['original_name'] ?? 'File')) ?></a>
            <form method="post" action="/app/bacheca/<?= (int) $post['id'] ?>/allegati/<?= (int) $att['id'] ?>/elimina" data-confirm="Eliminare questo allegato?">
              <?= csrf_field() ?>
              <button class="btn btn-ghost btn-sm" type="submit"><?= icon('trash', 'btn-icon') ?> Elimina</button>
            </form>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <div class="form-actions">
      <button class="btn btn-primary" type="submit"><?= $editing ? 'Salva modifiche' : 'Pubblica post-it' ?></button>
      <a class="btn btn-ghost" href="<?= $editing ? '/app/bacheca/' . (int) $post['id'] : '/app/bacheca' ?>">Annulla</a>
    </div>
  </form>
</section>
