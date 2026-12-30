<?php
$report = $report ?? null;
$editing = $report !== null;
$lines = is_array($lines ?? null) ? $lines : [];
$personnel = $lines['personnel'] ?? [['role' => '', 'count' => '1', 'hours' => '8']];
$equipment = $lines['equipment'] ?? [['label' => '', 'count' => '1', 'hours' => '8']];
$materials = $lines['materials'] ?? [['delivery_note' => '', 'description' => '', 'unit' => '', 'quantity' => '', 'origin' => '', 'via' => '']];
$subcontractors = $lines['subcontractors'] ?? [];
if ($personnel === []) {
    $personnel = [['role' => '', 'count' => '1', 'hours' => '8']];
}
if ($equipment === []) {
    $equipment = [['label' => '', 'count' => '1', 'hours' => '8']];
}
if ($materials === []) {
    $materials = [['delivery_note' => '', 'description' => '', 'unit' => '', 'quantity' => '', 'origin' => '', 'via' => '']];
}
$durationMinutes = (int) ($report['duration_minutes'] ?? 0);
$durationHours = $durationMinutes > 0 ? intdiv($durationMinutes, 60) : 8;
$durationMins = $durationMinutes > 0 ? $durationMinutes % 60 : 0;
$action = $editing ? '/app/rapportini/' . (int) $report['id'] : '/app/rapportini';
$backHref = $editing ? '/app/rapportini/' . (int) $report['id'] : '/app/rapportini';
$old = is_array($old ?? null) ? $old : [];
$attachments = is_array($attachments ?? null) ? $attachments : [];
$contacts = is_array($contacts ?? null) ? $contacts : [];
$warehouseProducts = is_array($warehouseProducts ?? null) ? $warehouseProducts : [];
if (array_key_exists('shared_with_family', $old)) {
    $shareChecked = !empty($old['shared_with_family']);
} elseif ($editing) {
    $shareChecked = !empty($report['shared_with_family']);
} else {
    $shareChecked = true;
}
?>
<section class="card report-form-card">
  <p><a href="<?= e($backHref) ?>"><?= $editing ? '← Rapportino' : '← Tutti i rapportini' ?></a></p>
  <div class="section-head">
    <div>
      <p class="eyebrow">Produzione giornaliera</p>
      <h2><?= $editing ? 'Modifica rapportino' : 'Nuovo rapportino' ?></h2>
      <p class="muted">Compila la giornata di cantiere: meteo, personale, mezzi, lavori eseguiti e materiali.</p>
    </div>
  </div>

  <form class="form report-form" method="post" action="<?= e($action) ?>" enctype="multipart/form-data" data-report-form>
    <?= csrf_field() ?>

    <div class="report-hero-fields">
      <div class="field">
        <label for="report-date">Data</label>
        <input id="report-date" type="date" name="report_date" required value="<?= e((string) ($report['report_date'] ?? date('Y-m-d'))) ?>">
      </div>
      <div class="field">
        <label for="report-weather">Condizioni meteo</label>
        <input id="report-weather" name="weather" maxlength="80" value="<?= e((string) ($report['weather'] ?? 'Buono')) ?>" placeholder="Buono, Pioggia, Variabile…">
      </div>
      <div class="field">
        <label for="report-job">Numero commessa</label>
        <input id="report-job" name="job_number" maxlength="80" value="<?= e((string) ($report['job_number'] ?? '')) ?>" placeholder="Es. CO/069-26">
      </div>
      <div class="field">
        <label for="report-client">Cliente</label>
        <input id="report-client" name="client_name" maxlength="160" value="<?= e((string) ($report['client_name'] ?? '')) ?>" placeholder="Ragione sociale o nome">
      </div>
      <div class="field">
        <label for="report-contact">Contatto in rubrica</label>
        <select id="report-contact" name="contact_id">
          <option value="0">Nessuno</option>
          <?php foreach ($contacts as $contact): ?>
            <option value="<?= (int) $contact['id'] ?>" <?= (int) ($report['contact_id'] ?? 0) === (int) $contact['id'] ? 'selected' : '' ?>><?= e((string) ($contact['display_as'] ?? $contact['company'] ?? '')) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php $jobSelected = (int) ($report['job_id'] ?? 0); $jobFieldId = 'report-job-id'; require __DIR__ . '/../partials/job-select.php'; ?>
      <div class="field">
        <label for="report-supervisor">Responsabile</label>
        <input id="report-supervisor" name="supervisor_name" maxlength="160" value="<?= e((string) ($report['supervisor_name'] ?? ($authUser['name'] ?? ''))) ?>">
      </div>
      <div class="field duration-fields">
        <label>Durata</label>
        <div class="duration-row">
          <input type="number" name="duration_hours" min="0" max="24" step="1" value="<?= (int) $durationHours ?>" aria-label="Ore">
          <span>h</span>
          <input type="number" name="duration_minutes" min="0" max="59" step="5" value="<?= (int) $durationMins ?>" aria-label="Minuti">
          <span>m</span>
        </div>
      </div>
    </div>

    <div class="field">
      <label for="report-site">Cantiere / descrizione</label>
      <textarea id="report-site" name="site_description" rows="3" maxlength="2000" placeholder="Indirizzo o descrizione del cantiere"><?= e((string) ($report['site_description'] ?? '')) ?></textarea>
    </div>

    <div class="report-section">
      <div class="section-head">
        <h3>Personale presente</h3>
        <button class="btn btn-ghost btn-sm" type="button" data-add-row="personnel"><?= icon('plus', 'btn-icon') ?> Riga</button>
      </div>
      <div class="report-rows" data-rows="personnel">
        <?php foreach ($personnel as $row): ?>
          <div class="report-row grid-3">
            <div class="field"><label>Qualifica</label><input name="personnel_role[]" value="<?= e((string) ($row['role'] ?? '')) ?>" placeholder="Es. Operaio comune"></div>
            <div class="field"><label>N°</label><input type="number" min="0" name="personnel_count[]" value="<?= e((string) ($row['count'] ?? '1')) ?>"></div>
            <div class="field"><label>Ore</label><input name="personnel_hours[]" value="<?= e((string) ($row['hours'] ?? '8')) ?>"></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="report-section">
      <div class="section-head">
        <h3>Mezzi d'opera</h3>
        <button class="btn btn-ghost btn-sm" type="button" data-add-row="equipment"><?= icon('plus', 'btn-icon') ?> Riga</button>
      </div>
      <div class="report-rows" data-rows="equipment">
        <?php foreach ($equipment as $row): ?>
          <div class="report-row grid-3">
            <div class="field"><label>Mezzo / modello</label><input name="equipment_label[]" value="<?= e((string) ($row['label'] ?? '')) ?>" placeholder="Es. Furgone, mini-escavatore…"></div>
            <div class="field"><label>N°</label><input type="number" min="0" name="equipment_count[]" value="<?= e((string) ($row['count'] ?? '1')) ?>"></div>
            <div class="field"><label>Ore</label><input name="equipment_hours[]" value="<?= e((string) ($row['hours'] ?? '8')) ?>"></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="report-section">
      <div class="section-head">
        <h3>Subappalto</h3>
        <button class="btn btn-ghost btn-sm" type="button" data-add-row="sub"><?= icon('plus', 'btn-icon') ?> Riga</button>
      </div>
      <div class="report-rows" data-rows="sub">
        <?php if ($subcontractors === []): ?>
          <div class="report-row grid-3">
            <div class="field"><label>Impresa</label><input name="sub_label[]" value="" placeholder="Facoltativo"></div>
            <div class="field"><label>N°</label><input type="number" min="0" name="sub_count[]" value=""></div>
            <div class="field"><label>Ore</label><input name="sub_hours[]" value=""></div>
          </div>
        <?php else: ?>
          <?php foreach ($subcontractors as $row): ?>
            <div class="report-row grid-3">
              <div class="field"><label>Impresa</label><input name="sub_label[]" value="<?= e((string) ($row['label'] ?? '')) ?>"></div>
              <div class="field"><label>N°</label><input type="number" min="0" name="sub_count[]" value="<?= e((string) ($row['count'] ?? '')) ?>"></div>
              <div class="field"><label>Ore</label><input name="sub_hours[]" value="<?= e((string) ($row['hours'] ?? '')) ?>"></div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

    <div class="field">
      <label for="report-work">Lavori eseguiti e quantità</label>
      <textarea id="report-work" name="work_description" rows="5" maxlength="8000" placeholder="Descrivi le attività della giornata…"><?= e((string) ($report['work_description'] ?? '')) ?></textarea>
    </div>

    <div class="report-section">
      <div class="section-head">
        <h3>Materiali</h3>
        <button class="btn btn-ghost btn-sm" type="button" data-add-row="materials"><?= icon('plus', 'btn-icon') ?> Riga</button>
      </div>
      <div class="report-rows" data-rows="materials">
        <?php foreach ($materials as $row): ?>
          <div class="report-row material-row">
            <div class="field"><label>N° bolla</label><input name="material_delivery_note[]" value="<?= e((string) ($row['delivery_note'] ?? '')) ?>"></div>
            <?php if ($warehouseProducts !== []): ?>
              <div class="field">
                <label>Prodotto</label>
                <select name="material_product_id[]">
                  <option value="0">Nessuno</option>
                  <?php foreach ($warehouseProducts as $product): ?>
                    <option value="<?= (int) $product['id'] ?>" <?= (int) ($row['product_id'] ?? 0) === (int) $product['id'] ? 'selected' : '' ?>><?= e((string) ($product['name'] ?? '')) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            <?php else: ?>
              <input type="hidden" name="material_product_id[]" value="0">
            <?php endif; ?>
            <div class="field field-grow"><label>Descrizione</label><input name="material_description[]" value="<?= e((string) ($row['description'] ?? '')) ?>" placeholder="Materiale impiegato"></div>
            <div class="field"><label>U.M.</label><input name="material_unit[]" value="<?= e((string) ($row['unit'] ?? '')) ?>" placeholder="kg, mc…"></div>
            <div class="field"><label>Quantità</label><input name="material_quantity[]" value="<?= e((string) ($row['quantity'] ?? '')) ?>"></div>
            <div class="field"><label>Provenienza</label><input name="material_origin[]" value="<?= e((string) ($row['origin'] ?? '')) ?>"></div>
            <div class="field"><label>A mezzo</label><input name="material_via[]" value="<?= e((string) ($row['via'] ?? '')) ?>" placeholder="Cedente / proprio"></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="field">
      <label for="report-notes">Note</label>
      <textarea id="report-notes" name="notes" rows="3" maxlength="4000"><?= e((string) ($report['notes'] ?? '')) ?></textarea>
    </div>

    <div class="report-section">
      <div class="section-head">
        <h3>Allegati</h3>
      </div>
      <?php if ($attachments !== []): ?>
        <ul class="report-attachments">
          <?php foreach ($attachments as $file): ?>
            <li>
              <a href="<?= e((string) ($file['path'] ?? '')) ?>" target="_blank" rel="noopener">
                <?= e((string) ($file['original_name'] ?? 'file')) ?>
              </a>
              <label class="check">
                <input type="checkbox" name="remove_attachments[]" value="<?= (int) ($file['id'] ?? 0) ?>">
                Rimuovi
              </label>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <div class="upload-dropzone report-upload" data-upload-form>
        <input
          class="upload-input"
          id="report-attachments"
          type="file"
          name="attachments[]"
          accept="image/*,application/pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip,.png,.jpg,.jpeg,.webp,.gif"
          multiple
          data-upload-input
        >
        <label class="upload-panel" for="report-attachments" data-upload-panel>
          <span class="upload-icon"><?= icon('folder') ?></span>
          <strong>Trascina qui o clicca per scegliere</strong>
          <span
            class="muted"
            data-upload-hint
            data-upload-empty="PDF, immagini, Office o ZIP · più file · anche foto da smartphone"
          >PDF, immagini, Office o ZIP · più file · anche foto da smartphone</span>
        </label>
      </div>
    </div>

    <label class="check">
      <input type="checkbox" name="shared_with_family" value="1" <?= $shareChecked ? 'checked' : '' ?>>
      Condividi con l'azienda
    </label>

    <div class="row-actions">
      <button class="btn btn-primary" type="submit"><?= icon('check', 'btn-icon') ?> Salva rapportino</button>
      <?php if ($editing): ?>
        <button class="btn btn-ghost" type="submit" formaction="/app/rapportini/<?= (int) $report['id'] ?>/elimina" formmethod="post" data-confirm="Eliminare questo rapportino?"><?= icon('trash', 'btn-icon') ?> Elimina</button>
      <?php endif; ?>
    </div>
  </form>
</section>

<template id="tpl-personnel">
  <div class="report-row grid-3">
    <div class="field"><label>Qualifica</label><input name="personnel_role[]" value="" placeholder="Es. Operaio comune"></div>
    <div class="field"><label>N°</label><input type="number" min="0" name="personnel_count[]" value="1"></div>
    <div class="field"><label>Ore</label><input name="personnel_hours[]" value="8"></div>
  </div>
</template>
<template id="tpl-equipment">
  <div class="report-row grid-3">
    <div class="field"><label>Mezzo / modello</label><input name="equipment_label[]" value=""></div>
    <div class="field"><label>N°</label><input type="number" min="0" name="equipment_count[]" value="1"></div>
    <div class="field"><label>Ore</label><input name="equipment_hours[]" value="8"></div>
  </div>
</template>
<template id="tpl-sub">
  <div class="report-row grid-3">
    <div class="field"><label>Impresa</label><input name="sub_label[]" value=""></div>
    <div class="field"><label>N°</label><input type="number" min="0" name="sub_count[]" value="1"></div>
    <div class="field"><label>Ore</label><input name="sub_hours[]" value="8"></div>
  </div>
</template>
<template id="tpl-materials">
  <div class="report-row material-row">
    <div class="field"><label>N° bolla</label><input name="material_delivery_note[]" value=""></div>
    <?php if ($warehouseProducts !== []): ?>
      <div class="field">
        <label>Prodotto</label>
        <select name="material_product_id[]">
          <option value="0">Nessuno</option>
          <?php foreach ($warehouseProducts as $product): ?>
            <option value="<?= (int) $product['id'] ?>"><?= e((string) ($product['name'] ?? '')) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php else: ?>
      <input type="hidden" name="material_product_id[]" value="0">
    <?php endif; ?>
    <div class="field field-grow"><label>Descrizione</label><input name="material_description[]" value=""></div>
    <div class="field"><label>U.M.</label><input name="material_unit[]" value=""></div>
    <div class="field"><label>Quantità</label><input name="material_quantity[]" value=""></div>
    <div class="field"><label>Provenienza</label><input name="material_origin[]" value=""></div>
    <div class="field"><label>A mezzo</label><input name="material_via[]" value=""></div>
  </div>
</template>
