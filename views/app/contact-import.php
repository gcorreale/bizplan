<?php
$preview = is_array($preview ?? null) ? $preview : null;
$contacts = is_array($preview['contacts'] ?? null) ? $preview['contacts'] : [];
$token = (string) ($preview['token'] ?? '');
$duplicates = (int) ($preview['duplicates'] ?? 0);
$skipped = (int) ($preview['skipped'] ?? 0);
$selectable = 0;
foreach ($contacts as $row) {
    if (!empty($row['_selectable'])) {
        $selectable++;
    }
}
?>
<section class="card">
  <p><a href="/app/rubrica">← Torna alla rubrica</a></p>
  <h2>Importa vCard (Outlook)</h2>
  <p class="lede">Carica un file <strong>.vcf</strong> esportato da Outlook (vCard 2.1 / 3.0 / 4.0). Un file può contenere più contatti. Si mappano nome, cognome, titolo, società, posizione, telefoni, email, indirizzi, note e foto se presente. I duplicati sensati (stessa email, stesso telefono o stesso nome+cognome) restano deselezionati.</p>

  <form class="form" method="post" action="/app/rubrica/importa" enctype="multipart/form-data" style="max-width:560px;margin-top:12px">
    <?= csrf_field() ?>
    <div class="field">
      <label for="vcard-import-file">File vCard (.vcf)</label>
      <div class="upload-dropzone report-upload" data-upload-form>
        <input
          class="upload-input"
          id="vcard-import-file"
          type="file"
          name="file"
          accept=".vcf,.vcard,text/vcard,text/x-vcard"
          required
          data-upload-input
        >
        <label class="upload-panel" for="vcard-import-file" data-upload-panel>
          <span class="upload-icon"><?= icon('folder') ?></span>
          <strong>Trascina qui o clicca per scegliere</strong>
          <span
            class="muted"
            data-upload-hint
            data-upload-empty="Solo file .vcf · max 8 MB"
          >Solo file .vcf · max 8 MB</span>
        </label>
      </div>
    </div>
    <button class="btn btn-primary" type="submit"><?= icon('search', 'btn-icon') ?> Carica e anteprima</button>
  </form>
</section>

<?php if ($preview !== null && $contacts !== []): ?>
<section class="card" style="margin-top:18px">
  <div class="section-head">
    <div>
      <h2>Anteprima</h2>
      <p class="muted">
        <?= count($contacts) ?> letti
        <?php if ($selectable > 0): ?> · <?= $selectable ?> da importare<?php endif; ?>
        <?php if ($duplicates > 0): ?> · <?= $duplicates ?> duplicati<?php endif; ?>
        <?php if ($skipped > 0): ?> · <?= $skipped ?> non validi<?php endif; ?>
      </p>
    </div>
  </div>

  <form class="form" method="post" action="/app/rubrica/importa/conferma">
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <ul class="vcard-preview-list">
      <?php foreach ($contacts as $i => $row):
        $label = trim((string) ($row['display_as'] ?? ''));
        if ($label === '') {
            $label = trim(trim((string) ($row['last_name'] ?? '')) . ' ' . trim((string) ($row['first_name'] ?? '')));
        }
        if ($label === '') {
            $label = trim((string) ($row['company'] ?? ''));
        }
        if ($label === '') {
            $label = 'Contatto ' . ((int) $i + 1);
        }
        $meta = [];
        if (trim((string) ($row['job_title'] ?? '')) !== '') {
            $meta[] = (string) $row['job_title'];
        }
        if (trim((string) ($row['company'] ?? '')) !== '' && $label !== trim((string) $row['company'])) {
            $meta[] = (string) $row['company'];
        }
        if (trim((string) ($row['email'] ?? '')) !== '') {
            $meta[] = (string) $row['email'];
        }
        $phone = trim((string) ($row['phone_mobile'] ?? $row['phone_business'] ?? $row['phone_home'] ?? $row['phone'] ?? ''));
        if ($phone !== '') {
            $meta[] = $phone;
        }
        if (!empty($row['_has_photo'])) {
            $meta[] = 'foto';
        }
        $isDup = !empty($row['_duplicate']);
        $canSelect = !empty($row['_selectable']);
        $reason = trim((string) ($row['_skip_reason'] ?? ''));
      ?>
        <li class="vcard-preview-item<?= $isDup ? ' is-duplicate' : '' ?><?= !$canSelect && !$isDup ? ' is-skipped' : '' ?>">
          <label class="vcard-preview-check">
            <?php if ($canSelect): ?>
              <input type="checkbox" name="import[]" value="<?= (int) $i ?>" checked>
            <?php else: ?>
              <input type="checkbox" disabled<?= $isDup ? ' title="Duplicato"' : '' ?>>
            <?php endif; ?>
            <span>
              <strong><?= e($label) ?></strong>
              <?php if ($meta !== []): ?>
                <span class="muted"> · <?= e(implode(' · ', $meta)) ?></span>
              <?php endif; ?>
              <?php if ($reason !== ''): ?>
                <span class="vcard-preview-reason"><?= e($reason) ?></span>
              <?php endif; ?>
            </span>
          </label>
        </li>
      <?php endforeach; ?>
    </ul>

    <div class="vcard-preview-actions">
      <label class="check"><input type="checkbox" name="shared_with_family" value="1"> Condividi i contatti importati con l’azienda</label>
      <div class="row-actions" style="margin-top:12px">
        <button class="btn btn-primary" type="submit"<?= $selectable === 0 ? ' disabled' : '' ?>><?= icon('check', 'btn-icon') ?> Importa selezionati</button>
      </div>
    </div>
  </form>

  <form method="post" action="/app/rubrica/importa/annulla" style="margin-top:10px">
    <?= csrf_field() ?>
    <button class="btn btn-ghost btn-sm" type="submit">Annulla anteprima</button>
  </form>
</section>
<?php endif; ?>
