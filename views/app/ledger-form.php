<?php
$ledger = $ledger ?? null;
$duplicate = is_array($duplicate ?? null) ? $duplicate : null;
$editing = $ledger !== null;
$source = $ledger ?? $duplicate;
$sourceAttachments = (int) ($sourceAttachments ?? 0);
$old = is_array($old ?? null) ? $old : [];
$errors = is_array($errors ?? null) ? $errors : [];
$attachments = is_array($attachments ?? null) ? $attachments : [];
$current = static function (string $key, mixed $fallback = '') use ($old, $source) {
    if (array_key_exists($key, $old)) {
        return $old[$key];
    }
    if ($source !== null && array_key_exists($key, $source) && $source[$key] !== null) {
        return $source[$key];
    }

    return $fallback;
};
$amountValue = static function (string $key) use ($current, $source): string {
    $raw = $current($key, $source !== null ? '' : '0');
    if (is_numeric($raw) && !is_string($raw)) {
        return format_amount_it((float) $raw);
    }
    $parsed = parse_signed_amount_it($raw);
    if ($parsed !== null && (string) $raw !== '' && !str_contains((string) $raw, ',')) {
        return format_amount_it($parsed);
    }

    return (string) $raw;
};
$percentValue = static function (string $key) use ($current): string {
    $raw = $current($key, '');
    if (is_numeric($raw) && (!is_string($raw) || !str_contains($raw, ','))) {
        return format_amount_it((float) $raw);
    }

    return (string) $raw;
};
if ($editing) {
    $heading = 'Modifica scheda contabile';
} elseif ($duplicate !== null) {
    $heading = 'Duplica scheda contabile';
} else {
    $heading = 'Nuova Scheda contabile';
}
$taxableNow = parse_signed_amount_it($current('taxable_amount', '0')) ?? 0.0;
$fundPercentValue = $percentValue('pension_fund_percent');
$vatPercentValue = $percentValue('vat_percent');
if ($vatPercentValue === '' && $source !== null && !array_key_exists('vat_percent', $old)) {
    $vatPercentValue = format_amount_it(\App\Models\AccountingLedger::vatPercentFromAmounts(
        $taxableNow,
        (float) ($source['vat_amount'] ?? 0)
    ));
}
$withholdingPercentValue = $percentValue('withholding_percent');
foreach (['fundPercentValue', 'vatPercentValue', 'withholdingPercentValue'] as $var) {
    if ($$var === '') {
        $$var = '0';
    }
}
$manualFlags = array_fill_keys(array_keys(\App\Models\AccountingLedger::DERIVED_AMOUNTS), false);
if ($old !== []) {
    foreach (array_keys($manualFlags) as $field) {
        $manualFlags[$field] = (string) ($old[$field . '_manual'] ?? '0') === '1';
    }
} elseif ($source !== null) {
    $manualFlags = \App\Models\AccountingLedger::manualFlags($source);
}
$manualNow = [];
foreach ($manualFlags as $field => $isManual) {
    $parsed = $isManual ? parse_signed_amount_it($current($field, '0')) : null;
    if ($parsed !== null) {
        $manualNow[$field] = $parsed;
    }
}
$calcNow = \App\Models\AccountingLedger::amounts(
    $taxableNow,
    parse_amount_it($fundPercentValue) ?? 0.0,
    parse_amount_it($vatPercentValue) ?? 0.0,
    parse_amount_it($withholdingPercentValue) ?? 0.0,
    $manualNow
);
$derivedInput = static function (string $name, string $id) use ($manualFlags, $calcNow, $old, $errors): void {
    $isManual = $manualFlags[$name] ?? false;
    $value = $isManual && array_key_exists($name, $old) ? (string) $old[$name] : format_amount_it($calcNow[$name]);
    $label = \App\Models\AccountingLedger::DERIVED_AMOUNTS[$name];
    ?>
      <div class="field ledger-derived<?= $isManual ? ' is-manual' : '' ?>" data-ledger-derived="<?= e($name) ?>">
        <label for="<?= e($id) ?>"><?= e($label) ?> <span class="ledger-derived-tag" data-ledger-tag><?= $isManual ? 'manuale' : 'calcolato' ?></span></label>
        <input id="<?= e($id) ?>" name="<?= e($name) ?>" autocomplete="off" value="<?= e($value) ?>" data-ledger-signed>
        <input type="hidden" name="<?= e($name) ?>_manual" value="<?= $isManual ? '1' : '0' ?>" data-ledger-manual="<?= e($name) ?>">
        <button class="ledger-recalc" type="button" data-ledger-recalc="<?= e($name) ?>"<?= $isManual ? '' : ' hidden' ?>><?= icon('undo', 'btn-icon') ?> Ricalcola</button>
        <?php if (!empty($errors[$name])): ?><span class="field-error"><?= e($errors[$name]) ?></span><?php endif; ?>
      </div>
    <?php
};
$backTo = safe_app_path((string) ($backTo ?? '/app/schede-contabili'), '/app/schede-contabili');
$returnQuery = $backTo !== '/app/schede-contabili' ? '?' . http_build_query(['to' => $backTo]) : '';
$formAction = $editing ? '/app/schede-contabili/' . (int) $ledger['id'] : '/app/schede-contabili';
$fmtSourceDate = static function (string $raw): string {
    $ts = $raw !== '' ? strtotime($raw) : false;

    return $ts ? date('d/m/Y', $ts) : $raw;
};
?>
<section class="card">
  <p><a href="<?= e($backTo) ?>">← Schede contabili</a></p>
  <div class="section-head">
    <h2><?= e($heading) ?></h2>
    <?php if ($editing): ?>
      <a class="btn btn-ghost btn-sm" href="/app/schede-contabili/<?= (int) $ledger['id'] ?>/duplica<?= e($returnQuery) ?>"><?= icon('plus', 'btn-icon') ?> Duplica</a>
    <?php endif; ?>
  </div>
  <?php if ($duplicate !== null): ?>
    <p class="ledger-duplicate-note" data-ledger-duplicate-note>
      Copia di <strong><?= e((string) ($duplicate['subject'] ?? '')) ?></strong> del <?= e($fmtSourceDate((string) ($duplicate['invoice_on'] ?? ''))) ?>.
      Modifica i campi e premi <strong>Registra</strong>: viene creata una nuova scheda, l'originale non cambia.
      <?php if ($sourceAttachments > 0): ?>
        Gli allegati dell'originale (<?= $sourceAttachments ?>) non vengono copiati: se servono, caricali qui sotto.
      <?php endif; ?>
    </p>
  <?php endif; ?>
  <p class="muted">Registra la riga di partitario: soggetto, data e descrizione fattura, imponibile, cassa %, IVA %, totale, ritenuta d'acconto, dare, avere, descrizione pagamento, centro di costo e note. Puoi allegare un file.</p>
  <form class="form ledger-form" method="post" action="<?= e($formAction) ?>" enctype="multipart/form-data" data-ledger-form>
    <?= csrf_field() ?>
    <?php if ($returnQuery !== ''): ?>
      <input type="hidden" name="to" value="<?= e($backTo) ?>">
    <?php endif; ?>
    <?php if ($duplicate !== null): ?>
      <input type="hidden" name="duplicate_of" value="<?= (int) ($duplicate['id'] ?? 0) ?>">
    <?php endif; ?>
    <div class="grid-2">
      <div class="field">
        <label for="ledger-subject">Soggetto</label>
        <input id="ledger-subject" name="subject" required maxlength="160" value="<?= e((string) $current('subject')) ?>" placeholder="Cliente o fornitore">
        <?php if (!empty($errors['subject'])): ?><span class="field-error"><?= e($errors['subject']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label for="ledger-invoice-on">Data fattura</label>
        <input id="ledger-invoice-on" type="date" name="invoice_on" required value="<?= e((string) $current('invoice_on', date('Y-m-d'))) ?>">
        <?php if (!empty($errors['invoice_on'])): ?><span class="field-error"><?= e($errors['invoice_on']) ?></span><?php endif; ?>
      </div>
      <div class="field field-span ledger-description-field">
        <label for="ledger-description">Descrizione</label>
        <input id="ledger-description" name="description" maxlength="240" value="<?= e((string) $current('description')) ?>">
        <?php if (!empty($errors['description'])): ?><span class="field-error"><?= e($errors['description']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label for="ledger-cost">Centro di costo</label>
        <input id="ledger-cost" name="cost_center" required maxlength="120" value="<?= e((string) $current('cost_center')) ?>" placeholder="Es. sede, progetto, reparto…">
        <?php if (!empty($errors['cost_center'])): ?><span class="field-error"><?= e($errors['cost_center']) ?></span><?php endif; ?>
      </div>
    </div>
    <div class="ledger-amounts-row">
      <div class="field">
        <label for="ledger-taxable">Imponibile</label>
        <input id="ledger-taxable" name="taxable_amount" required autocomplete="off" value="<?= e($amountValue('taxable_amount')) ?>" placeholder="Es. 1.000,00 o -1.000,00" data-ledger-signed>
        <?php if (!empty($errors['taxable_amount'])): ?><span class="field-error"><?= e($errors['taxable_amount']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label for="ledger-fund">Cassa %</label>
        <input id="ledger-fund" name="pension_fund_percent" inputmode="decimal" value="<?= e($fundPercentValue) ?>" placeholder="Es. 4">
        <?php if (!empty($errors['pension_fund_percent'])): ?><span class="field-error"><?= e($errors['pension_fund_percent']) ?></span><?php endif; ?>
      </div>
      <?php $derivedInput('pension_fund_amount', 'ledger-fund-amount'); ?>
      <div class="field">
        <label for="ledger-vat">IVA %</label>
        <input id="ledger-vat" name="vat_percent" required inputmode="decimal" value="<?= e($vatPercentValue) ?>" placeholder="Es. 22">
        <?php if (!empty($errors['vat_percent'])): ?><span class="field-error"><?= e($errors['vat_percent']) ?></span><?php endif; ?>
      </div>
      <?php $derivedInput('vat_amount', 'ledger-vat-amount'); ?>
    </div>
    <div class="ledger-totals-row">
      <?php $derivedInput('total_amount', 'ledger-total'); ?>
      <div class="field">
        <label for="ledger-withholding">Ritenuta d'acconto %</label>
        <input id="ledger-withholding" name="withholding_percent" inputmode="decimal" value="<?= e($withholdingPercentValue) ?>" placeholder="Es. 20">
        <?php if (!empty($errors['withholding_percent'])): ?><span class="field-error"><?= e($errors['withholding_percent']) ?></span><?php endif; ?>
      </div>
      <?php $derivedInput('withholding_amount', 'ledger-withholding-amount'); ?>
      <?php $derivedInput('net_amount', 'ledger-net'); ?>
      <div class="field">
        <label for="ledger-debit">Dare</label>
        <input id="ledger-debit" name="debit_amount" required autocomplete="off" value="<?= e($amountValue('debit_amount')) ?>" data-ledger-signed>
        <?php if (!empty($errors['debit_amount'])): ?><span class="field-error"><?= e($errors['debit_amount']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label for="ledger-credit">Avere</label>
        <input id="ledger-credit" name="credit_amount" required autocomplete="off" value="<?= e($amountValue('credit_amount')) ?>" data-ledger-signed>
        <?php if (!empty($errors['credit_amount'])): ?><span class="field-error"><?= e($errors['credit_amount']) ?></span><?php endif; ?>
      </div>
    </div>
    <div class="ledger-pay-row">
      <div class="field">
        <label for="ledger-paid">Data</label>
        <input id="ledger-paid" type="date" name="paid_on" value="<?= e((string) $current('paid_on')) ?>">
      </div>
      <div class="field">
        <label for="ledger-days">gg incasso</label>
        <input id="ledger-days" name="collection_days" inputmode="numeric" value="<?= e((string) $current('collection_days')) ?>" placeholder="Dalla data incasso">
        <?php if (!empty($errors['collection_days'])): ?><span class="field-error"><?= e($errors['collection_days']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label for="ledger-pay-desc">Descrizione pagamento</label>
        <input id="ledger-pay-desc" name="payment_description" required maxlength="240" value="<?= e((string) $current('payment_description')) ?>">
        <?php if (!empty($errors['payment_description'])): ?><span class="field-error"><?= e($errors['payment_description']) ?></span><?php endif; ?>
      </div>
    </div>
    <div class="ledger-withholding-box" aria-live="polite">
      <p><span>Base IVA (imponibile + cassa)</span> <strong data-ledger-vat-base><?= e(money($taxableNow + $calcNow['pension_fund_amount'])) ?></strong></p>
      <p class="muted">Importo cassa = imponibile × cassa %. Importo IVA = (imponibile + cassa) × IVA %. Totale fattura = imponibile + cassa + IVA. Importo ritenuta = imponibile × ritenuta %. Netto = totale fattura − ritenuta.</p>
      <p class="muted">Gli importi <strong>calcolato</strong> si aggiornano da soli. Se ne scrivi uno a mano diventa <strong>manuale</strong> e resta così finché non cambi l'imponibile o la percentuale da cui dipende; <strong>Ricalcola</strong> torna al calcolo automatico. Gli importi possono essere negativi (es. nota di credito: -1.000,00).</p>
    </div>
    <div class="ledger-notes-box">
      <h3>NOTE</h3>
      <label for="ledger-notes">Note</label>
      <textarea id="ledger-notes" name="notes" rows="5" maxlength="4000" placeholder="Annotazioni sulla scheda contabile"><?= e((string) $current('notes')) ?></textarea>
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
        id="ledger-attachments"
        type="file"
        name="attachments[]"
        accept="image/*,application/pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip,.png,.jpg,.jpeg,.webp,.gif,.p7m"
        multiple
        data-upload-input
      >
      <label class="upload-panel" for="ledger-attachments" data-upload-panel>
        <span class="upload-icon"><?= icon('folder') ?></span>
        <strong>Trascina qui o clicca per scegliere</strong>
        <span
          class="muted"
          data-upload-hint
          data-upload-empty="PDF, immagini, Office o ZIP · più file · anche foto da smartphone"
        >PDF, immagini, Office o ZIP · più file · anche foto da smartphone</span>
      </label>
    </div>
    <label class="check">
      <input type="checkbox" name="hide_from_family" value="1" <?= (string) $current('hide_from_family', '0') === '1' ? 'checked' : '' ?>>
      Nascondi all'azienda
    </label>
    <p class="muted">Se è attivo, questa scheda resta solo tua: gli altri componenti non la vedono. Il referente la vede comunque.</p>
    <button class="btn btn-primary" type="submit"><?= icon('check', 'btn-icon') ?> <?= $editing ? 'Salva' : 'Registra' ?></button>
  </form>
</section>
