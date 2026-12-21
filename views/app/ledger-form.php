<?php
$ledger = $ledger ?? null;
$editing = $ledger !== null;
$old = is_array($old ?? null) ? $old : [];
$errors = is_array($errors ?? null) ? $errors : [];
$attachments = is_array($attachments ?? null) ? $attachments : [];
$current = static function (string $key, mixed $fallback = '') use ($old, $ledger) {
    if (array_key_exists($key, $old)) {
        return $old[$key];
    }
    if ($ledger !== null && array_key_exists($key, $ledger) && $ledger[$key] !== null) {
        return $ledger[$key];
    }

    return $fallback;
};
$amountValue = static function (string $key) use ($current, $editing): string {
    $raw = $current($key, $editing ? '' : '0');
    if (is_numeric($raw) && !is_string($raw)) {
        return format_amount_it((float) $raw);
    }
    $parsed = parse_amount_it($raw);
    if ($parsed !== null && (string) $raw !== '' && !str_contains((string) $raw, ',')) {
        return format_amount_it($parsed);
    }

    return (string) $raw;
};
$heading = $editing ? 'Modifica scheda contabile' : 'Nuova Scheda contabile';
$percentRaw = $current('withholding_percent', $editing ? '0' : '0');
$percentValue = is_numeric($percentRaw) && !is_string($percentRaw)
    ? format_amount_it((float) $percentRaw)
    : (string) $percentRaw;
if ($percentValue === '') {
    $percentValue = '0';
}
$taxableNow = parse_amount_it($current('taxable_amount', '0')) ?? 0.0;
$vatAmountNow = parse_amount_it($current('vat_amount', '0')) ?? 0.0;
$vatPercentRaw = $current('vat_percent', '');
$vatPercentValue = is_numeric($vatPercentRaw) && !is_string($vatPercentRaw)
    ? format_amount_it((float) $vatPercentRaw)
    : (string) $vatPercentRaw;
if ($vatPercentValue === '' && $editing) {
    $vatPercentValue = format_amount_it(\App\Models\AccountingLedger::vatPercentFromAmounts($taxableNow, $vatAmountNow));
}
if ($vatPercentValue === '') {
    $vatPercentValue = '0';
}
$vatPercentNow = parse_amount_it($vatPercentValue) ?? 0.0;
$vatNow = \App\Models\AccountingLedger::vatParts($taxableNow, $vatPercentNow);
$totalNow = $vatNow['total_amount'];
$totalDisplay = format_amount_it($totalNow);
$percentNow = parse_amount_it($percentValue) ?? 0.0;
$partsNow = \App\Models\AccountingLedger::withholdingParts($taxableNow, $totalNow, $percentNow);
?>
<section class="card">
  <p><a href="/app/schede-contabili">← Schede contabili</a></p>
  <h2><?= e($heading) ?></h2>
  <p class="muted">Registra la riga di partitario: soggetto, data e descrizione fattura, imponibile, IVA %, totale, ritenuta d'acconto, dare, avere, descrizione pagamento, centro di costo e note. Puoi allegare un file.</p>
  <form class="form ledger-form" method="post" action="<?= $editing ? '/app/schede-contabili/' . (int) $ledger['id'] : '/app/schede-contabili' ?>" enctype="multipart/form-data" data-ledger-form>
    <?= csrf_field() ?>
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
      <div class="field">
        <label for="ledger-description">Descrizione</label>
        <input id="ledger-description" name="description" required maxlength="240" value="<?= e((string) $current('description')) ?>">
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
        <input id="ledger-taxable" name="taxable_amount" required inputmode="decimal" value="<?= e($amountValue('taxable_amount')) ?>">
        <?php if (!empty($errors['taxable_amount'])): ?><span class="field-error"><?= e($errors['taxable_amount']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label for="ledger-vat">IVA %</label>
        <input id="ledger-vat" name="vat_percent" required inputmode="decimal" value="<?= e($vatPercentValue) ?>" placeholder="Es. 22">
        <?php if (!empty($errors['vat_percent'])): ?><span class="field-error"><?= e($errors['vat_percent']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label for="ledger-total">Totale fattura</label>
        <input id="ledger-total" name="total_amount" required inputmode="decimal" readonly value="<?= e($totalDisplay) ?>">
        <?php if (!empty($errors['total_amount'])): ?><span class="field-error"><?= e($errors['total_amount']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label for="ledger-debit">Dare</label>
        <input id="ledger-debit" name="debit_amount" required inputmode="decimal" value="<?= e($amountValue('debit_amount')) ?>">
        <?php if (!empty($errors['debit_amount'])): ?><span class="field-error"><?= e($errors['debit_amount']) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label for="ledger-credit">Avere</label>
        <input id="ledger-credit" name="credit_amount" required inputmode="decimal" value="<?= e($amountValue('credit_amount')) ?>">
        <?php if (!empty($errors['credit_amount'])): ?><span class="field-error"><?= e($errors['credit_amount']) ?></span><?php endif; ?>
      </div>
    </div>
    <div class="ledger-pay-row">
      <div class="field">
        <label for="ledger-paid">Data incasso</label>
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
    <div class="grid-2 ledger-withholding-row">
      <div class="field">
        <label for="ledger-withholding">Ritenuta d'acconto %</label>
        <input id="ledger-withholding" name="withholding_percent" inputmode="decimal" value="<?= e($percentValue) ?>" placeholder="Es. 20">
        <?php if (!empty($errors['withholding_percent'])): ?><span class="field-error"><?= e($errors['withholding_percent']) ?></span><?php endif; ?>
      </div>
    </div>
    <div class="ledger-withholding-box" aria-live="polite">
      <p><span>Importo IVA</span> <strong data-ledger-vat-amount><?= e(money($vatNow['vat_amount'])) ?></strong></p>
      <p><span>Importo ritenuta</span> <strong data-ledger-withholding-amount><?= e(money($partsNow['withholding_amount'])) ?></strong></p>
      <p><span>Netto</span> <strong data-ledger-net><?= e(money($partsNow['net_amount'])) ?></strong></p>
      <p class="muted">Importo IVA = imponibile × IVA %. Totale fattura = imponibile + IVA. Importo ritenuta = imponibile × percentuale. Netto = totale fattura − ritenuta.</p>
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
