<section class="card">
  <p><a href="/app/scadenze">← Torna alle scadenze</a></p>
  <h2>Importa da Excel</h2>
  <p class="lede">Scarica il template, compila le colonne <strong>data scad.</strong>, <strong>a favore di</strong>, <strong>descrizione</strong> e <strong>importo</strong> (le colonne «restano gg» e «restano s/do» sono ignorate), poi carica il file .xlsx. Righe già presenti (stessa data, titolo, destinatario e importo) o ripetute nel file vengono saltate.</p>
  <p><a class="btn btn-ghost" href="/app/scadenze/template.xlsx"><?= icon('download', 'btn-icon') ?> Scarica template</a></p>
  <form class="form" method="post" action="/app/scadenze/importa" enctype="multipart/form-data" style="max-width:560px;margin-top:12px">
    <?= csrf_field() ?>
    <div class="field">
      <label for="deadline-import-file">File Excel (.xlsx)</label>
      <div class="upload-dropzone report-upload" data-upload-form>
        <input
          class="upload-input"
          id="deadline-import-file"
          type="file"
          name="file"
          accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
          required
          data-upload-input
        >
        <label class="upload-panel" for="deadline-import-file" data-upload-panel>
          <span class="upload-icon"><?= icon('folder') ?></span>
          <strong>Trascina qui o clicca per scegliere</strong>
          <span
            class="muted"
            data-upload-hint
            data-upload-empty="Solo file Excel .xlsx · max 5 MB"
          >Solo file Excel .xlsx · max 5 MB</span>
        </label>
      </div>
    </div>
    <label class="check"><input type="checkbox" name="shared_with_family" value="1"> Condividi le scadenze importate con l’azienda</label>
    <button class="btn btn-primary" type="submit"><?= icon('check', 'btn-icon') ?> Importa scadenze</button>
  </form>
</section>
