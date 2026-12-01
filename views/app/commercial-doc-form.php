<?php
$kind = (string) ($kind ?? 'quote');
$basePath = (string) ($basePath ?? '/app/preventivi');
$doc = is_array($doc ?? null) ? $doc : null;
$editing = $doc !== null;
$lines = is_array($lines ?? null) ? $lines : [['description' => '', 'unit' => 'n', 'qty' => '1', 'price' => '']];
$old = is_array($old ?? null) ? $old : [];
$current = static function (string $key, mixed $fallback = '') use ($old, $doc) {
    if (array_key_exists($key, $old)) {
        return $old[$key];
    }
    if ($doc !== null && array_key_exists($key, $doc) && $doc[$key] !== null) {
        return $doc[$key];
    }

    return $fallback;
};
$status = (string) $current('status', 'bozza');
$currency = (string) $current('currency', 'EUR');
$shared = (string) $current('shared_with_family', '1') === '1';
$invoiceType = (string) ($invoiceType ?? $current('invoice_type', 'fiscale'));
if ($invoiceType === '') {
    $invoiceType = 'fiscale';
}
$suggestedNumber = (string) ($suggestedNumber ?? '');
$suggestedFiscal = (string) ($suggestedFiscal ?? '');
$suggestedProforma = (string) ($suggestedProforma ?? '');
$numberValue = (string) $current('number', $editing ? '' : $suggestedNumber);
$isInvoice = $kind === 'invoice';
$isProforma = $isInvoice && $invoiceType === 'proforma';
$isFiscal = $isInvoice && $invoiceType === 'fiscale';
?>
<section class="card">
  <p><a href="<?= e($basePath) ?>">← Torna all’elenco</a></p>
  <h2><?= $editing ? 'Modifica documento' : 'Nuovo documento' ?></h2>
  <form
    class="form"
    method="post"
    action="<?= e($editing ? $basePath . '/' . (int) $doc['id'] : $basePath) ?>"
    data-report-form
    <?php if ($isInvoice): ?>
      data-invoice-form
      data-suggest-fiscale="<?= e($suggestedFiscal) ?>"
      data-suggest-proforma="<?= e($suggestedProforma) ?>"
    <?php endif; ?>
  >
    <?= csrf_field() ?>
    <div class="grid-2">
      <?php if ($isInvoice): ?>
        <div class="field">
          <label>Tipo fattura</label>
          <select name="invoice_type" data-invoice-type>
            <?php foreach (\App\Models\CommercialDoc::INVOICE_TYPES as $value => $label): ?>
              <option value="<?= e($value) ?>" <?= $invoiceType === $value ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>
      <div class="field">
        <label>Numero</label>
        <input name="number" maxlength="80" value="<?= e($numberValue) ?>" placeholder="<?= e($isInvoice ? ($invoiceType === 'proforma' ? 'PF/2026/001' : 'FT/2026/001') : 'Es. 2026/001') ?>" data-invoice-number>
        <?php if ($isInvoice): ?>
          <p class="muted" style="margin:6px 0 0">Numerazione separata: fiscali <code>FT/…</code>, pro forma <code>PF/…</code>.</p>
        <?php endif; ?>
      </div>
      <div class="field">
        <label>Data</label>
        <input type="date" name="doc_date" required value="<?= e((string) $current('doc_date', date('Y-m-d'))) ?>">
      </div>
      <div class="field">
        <label>Cliente</label>
        <input name="customer_name" maxlength="200" value="<?= e((string) $current('customer_name')) ?>" placeholder="Ragione sociale o nome">
      </div>
      <div class="field">
        <label>P. IVA / CF</label>
        <input name="customer_vat" maxlength="40" value="<?= e((string) $current('customer_vat')) ?>">
      </div>
      <div class="field field-span">
        <label>Indirizzo</label>
        <input name="customer_address" maxlength="2000" value="<?= e((string) $current('customer_address')) ?>">
      </div>
      <div class="field">
        <label>Stato</label>
        <select name="status">
          <?php foreach (['bozza' => 'Bozza', 'inviato' => 'Inviato', 'confermato' => 'Confermato', 'pagato' => 'Pagato', 'annullato' => 'Annullato'] as $value => $label): ?>
            <option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Valuta</label>
        <select name="currency">
          <?php foreach (document_currencies() as $code => $label): ?>
            <option value="<?= e($code) ?>" <?= $currency === $code ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <h3 style="margin-top:18px">Righe</h3>
    <?php if (!empty($errors['lines'])): ?><p class="field-error"><?= e($errors['lines']) ?></p><?php endif; ?>
    <div class="report-section commercial-lines" data-rows="commercial-lines">
      <?php foreach ($lines as $row): ?>
        <div class="commercial-line-row" data-row>
          <div class="field commercial-line-desc"><label>Descrizione</label><input name="line_description[]" value="<?= e((string) ($row['description'] ?? '')) ?>"></div>
          <div class="field commercial-line-unit"><label>U.M.</label><input name="line_unit[]" value="<?= e((string) ($row['unit'] ?? 'n')) ?>"></div>
          <div class="field commercial-line-qty"><label>Q.tà</label><input name="line_qty[]" inputmode="decimal" data-amount-it value="<?= e(isset($row['qty']) && $row['qty'] !== '' ? format_amount_it((float) $row['qty']) : '1') ?>"></div>
          <div class="field commercial-line-price"><label>Prezzo</label><input name="line_price[]" inputmode="decimal" data-amount-it value="<?= e(isset($row['price']) && $row['price'] !== '' ? format_amount_it((float) $row['price']) : '') ?>"></div>
          <button class="btn btn-ghost btn-sm commercial-line-remove" type="button" data-remove-row aria-label="Rimuovi riga"><?= icon('trash', 'btn-icon') ?></button>
        </div>
      <?php endforeach; ?>
    </div>
    <p><button class="btn btn-ghost btn-sm" type="button" data-add-row="commercial-lines"><?= icon('plus', 'btn-icon') ?> Aggiungi riga</button></p>

    <div class="field">
      <label>Note</label>
      <textarea name="notes" rows="3"><?= e((string) $current('notes')) ?></textarea>
    </div>
    <label class="check">
      <input type="checkbox" name="shared_with_family" value="1" <?= $shared ? 'checked' : '' ?>>
      Condividi con l’azienda
    </label>
    <div class="row-actions">
      <button class="btn btn-primary" type="submit"><?= icon('check', 'btn-icon') ?> Salva</button>
      <?php if ($editing && $isProforma): ?>
        <button class="btn btn-accent" type="submit" formaction="<?= e($basePath . '/' . (int) $doc['id'] . '/converti') ?>" formmethod="post" data-confirm="Creare una fattura fiscale con gli stessi dati e la nota di saldo della pro forma?"><?= icon('invoice', 'btn-icon') ?> Converti in fattura</button>
      <?php endif; ?>
      <?php if ($editing && $isFiscal): ?>
        <a class="btn btn-ghost" href="<?= e($basePath . '/' . (int) $doc['id'] . '/xml') ?>"><?= icon('download', 'btn-icon') ?> Scarica XML</a>
      <?php endif; ?>
      <a class="btn btn-ghost" href="<?= e($basePath) ?>">Annulla</a>
    </div>
  </form>
</section>
<template id="tpl-commercial-lines">
  <div class="commercial-line-row" data-row>
    <div class="field commercial-line-desc"><label>Descrizione</label><input name="line_description[]" value=""></div>
    <div class="field commercial-line-unit"><label>U.M.</label><input name="line_unit[]" value="n"></div>
    <div class="field commercial-line-qty"><label>Q.tà</label><input name="line_qty[]" inputmode="decimal" data-amount-it value="1"></div>
    <div class="field commercial-line-price"><label>Prezzo</label><input name="line_price[]" inputmode="decimal" data-amount-it value=""></div>
    <button class="btn btn-ghost btn-sm commercial-line-remove" type="button" data-remove-row aria-label="Rimuovi riga"><?= icon('trash', 'btn-icon') ?></button>
  </div>
</template>
