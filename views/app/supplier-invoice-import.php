<?php
$preview = is_array($preview ?? null) ? $preview : null;
$contacts = is_array($contacts ?? null) ? $contacts : [];
?>
<section class="card">
  <p><a href="/app/fatture-fornitori">← Fatture fornitori</a></p>
  <h2>Importa XML</h2>
  <p class="muted">Carica uno o più file FatturaPA in XML, P7M o ZIP. Prima della conferma vedi l’anteprima. Massimo 20 file da 20 MB.</p>
  <form class="form" method="post" action="/app/fatture-fornitori/importa" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <div class="field">
      <label for="ff-files">File</label>
      <input id="ff-files" type="file" name="files[]" accept=".xml,.p7m,.p7s,.zip,application/xml,application/zip" multiple required>
    </div>
    <button class="btn btn-primary" type="submit">Mostra anteprima</button>
  </form>
</section>
<?php if (is_array($preview)): ?>
<section class="card">
  <h2>Anteprima importazione</h2>
  <form method="post" action="/app/fatture-fornitori/importa/conferma">
    <?= csrf_field() ?>
    <?php foreach (($preview['items'] ?? []) as $itemIndex => $file): ?>
      <h3><?= e((string) ($file['filename'] ?? 'File')) ?></h3>
      <?php if (empty($file['ok'])): ?>
        <p class="alert-banner"><?= e((string) ($file['error'] ?? 'File non valido.')) ?></p>
      <?php endif; ?>
      <?php foreach (($file['invoices'] ?? []) as $invIndex => $invoice): ?>
        <?php $key = $itemIndex . '-' . $invIndex; ?>
        <div class="supplier-preview-item">
          <?php if (empty($invoice['ok'])): ?>
            <p class="alert-banner"><?= e((string) ($invoice['error'] ?? 'Fattura non valida.')) ?></p>
          <?php else: ?>
            <p><strong><?= e((string) ($invoice['supplier_name'] ?? '')) ?></strong> · <?= e((string) ($invoice['number'] ?? '')) ?> · <?= e((string) ($invoice['date'] ?? '')) ?> · <?= e((string) ($invoice['document_type'] ?? '')) ?> · totale <?= e((string) ($invoice['total'] ?? '')) ?></p>
            <?php if (!empty($invoice['recipient_mismatch'])): ?>
              <p class="alert-banner">Il destinatario non coincide con l’azienda. Controlla partita IVA e codice fiscale.</p>
            <?php endif; ?>
            <?php if (!empty($invoice['duplicate'])): ?>
              <p class="alert-banner">Possibile duplicato già in archivio (origine <?= e((string) ($invoice['duplicate']['origin'] ?? '')) ?>). Se era stata inserita a mano, dopo l’import potrai unirle.</p>
            <?php endif; ?>
            <?php if (!empty($invoice['propose_create'])): ?>
              <p>Fornitore non trovato in rubrica per la partita IVA <?= e((string) ($invoice['supplier_vat'] ?? '')) ?>.</p>
              <label class="check"><input type="checkbox" name="choice[<?= e($key) ?>][create_supplier]" value="1" checked> Crea il fornitore</label>
            <?php else: ?>
              <p>Fornitore riconosciuto in rubrica.</p>
              <input type="hidden" name="choice[<?= e($key) ?>][contact_id]" value="<?= (int) ($invoice['contact_id'] ?? 0) ?>">
            <?php endif; ?>
            <label class="check"><input type="checkbox" name="choice[<?= e($key) ?>][skip]" value="1"> Non importare questa fattura</label>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    <?php endforeach; ?>
    <div class="page-action">
      <button class="btn btn-accent" type="submit">Conferma importazione</button>
    </div>
  </form>
  <form method="post" action="/app/fatture-fornitori/importa/annulla">
    <?= csrf_field() ?>
    <button class="btn btn-ghost" type="submit">Annulla</button>
  </form>
</section>
<?php endif; ?>
