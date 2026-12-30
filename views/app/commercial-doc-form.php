<?php
$kind = (string) ($kind ?? 'quote');
$basePath = (string) ($basePath ?? '/app/preventivi');
$doc = is_array($doc ?? null) ? $doc : null;
$editing = $doc !== null;
$lines = is_array($lines ?? null) ? $lines : [['description' => '', 'unit' => 'Pz', 'qty' => '1', 'price' => '', 'vat' => '22']];
$old = is_array($old ?? null) ? $old : [];
$warehouseEnabled = !empty($warehouseEnabled);
$warehouseProducts = is_array($warehouseProducts ?? null) ? $warehouseProducts : [];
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
$isQuote = $kind === 'quote';
$isProforma = $isInvoice && $invoiceType === 'proforma';
$isFiscal = $isInvoice && $invoiceType === 'fiscale';
$notesPrintVisible = (string) $current('notes_print_visible', '1') !== '0';
$attachPdf = (string) $current('einvoice_attach_pdf', '0') === '1';
$publicAdmin = (string) $current('einvoice_pa', '0') === '1';
$recipientCode = (string) $current('recipient_code');
$pec = (string) $current('pec');
$vatCollectability = \App\Models\CommercialDoc::normalizeVatCollectability((string) $current('vat_collectability'));
$issuedFollowing = \App\Models\CommercialDoc::normalizeIssuedFollowing((string) $current('issued_following'));
$paymentMethod = \App\Models\CommercialDoc::normalizePaymentMethod((string) $current('payment_method'));
$bankName = (string) $current('bank_name');
$iban = (string) $current('iban');
$beneficiaryName = (string) $current('beneficiary_name');
$documentType = \App\Models\CommercialDoc::normalizeDocumentType((string) $current('document_type', 'TD01'));
$extraAttributes = (string) $current('extra_attributes');
$fundPercent = \App\Models\CommercialDoc::normalizePercent($current('pension_fund_percent', '0'));
$withholdingPercent = \App\Models\CommercialDoc::normalizePercent($current('withholding_percent', '0'));
$units = \App\Models\CommercialDoc::UNITS;
$normalizedLines = [];
foreach ($lines as $row) {
    $normalizedLines[] = [
        'description' => (string) ($row['description'] ?? ''),
        'unit' => \App\Models\CommercialDoc::normalizeUnit((string) ($row['unit'] ?? 'Pz')),
        'qty' => $row['qty'] ?? '1',
        'price' => $row['price'] ?? '',
        'vat' => $row['vat'] ?? '22',
        'product_id' => (int) ($row['product_id'] ?? 0),
        'line_key' => (string) ($row['line_key'] ?? ''),
        'natura' => (string) ($row['natura'] ?? ''),
        'riferimento_normativo' => (string) ($row['riferimento_normativo'] ?? ''),
        'discount_percent' => $row['discount_percent'] ?? '',
        'discount_amount' => $row['discount_amount'] ?? '',
    ];
}
$contacts = is_array($contacts ?? null) ? $contacts : [];
$contactId = (int) $current('contact_id', 0);
$installments = \App\Models\CommercialDoc::decodeInstallments($current('payment_installments_json', '[]'));
if ($installments === []) {
    $installments = [['due_on' => (string) $current('payment_due_on'), 'amount' => '']];
}
$lines = $normalizedLines;
$totals = \App\Models\CommercialDoc::totals(array_map(static function (array $row): array {
    return [
        'qty' => (float) (is_numeric($row['qty']) ? $row['qty'] : (parse_amount_it((string) $row['qty']) ?? 0)),
        'price' => (float) (is_numeric($row['price']) ? $row['price'] : (parse_amount_it((string) $row['price']) ?? 0)),
        'vat' => (float) (is_numeric($row['vat']) ? $row['vat'] : (parse_amount_it((string) $row['vat']) ?? 22)),
    ];
}, $lines));
$contributions = \App\Models\CommercialDoc::contributionAmounts((float) $totals['net'], $fundPercent, $withholdingPercent);
?>
<section class="card">
  <p><a href="<?= e($basePath) ?>">← Torna all’elenco</a></p>
  <h2><?= $editing ? 'Modifica documento' : 'Nuovo documento' ?></h2>
  <form
    class="form"
    method="post"
    action="<?= e($editing ? $basePath . '/' . (int) $doc['id'] : $basePath) ?>"
    data-report-form
    data-commercial-form
    <?php if ($isInvoice): ?>
      data-invoice-form
      data-suggest-fiscale="<?= e($suggestedFiscal) ?>"
      data-suggest-proforma="<?= e($suggestedProforma) ?>"
    <?php endif; ?>
  >
    <?= csrf_field() ?>
    <div class="commercial-head">
      <?php if ($isInvoice): ?>
        <div class="commercial-pair commercial-pair-hint">
          <div class="field">
            <label>Tipo fattura</label>
            <select name="invoice_type" data-invoice-type>
              <?php foreach (\App\Models\CommercialDoc::INVOICE_TYPES as $value => $label): ?>
                <option value="<?= e($value) ?>" <?= $invoiceType === $value ? 'selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label>Numero</label>
            <input name="number" maxlength="80" value="<?= e($isFiscal && !$editing ? '' : $numberValue) ?>" placeholder="<?= e($invoiceType === 'proforma' ? 'PF/2026/001' : 'Assegnato all’emissione') ?>" data-invoice-number <?= $isFiscal ? 'readonly' : '' ?>>
            <p class="muted commercial-hint"><?= $isFiscal ? 'La bozza non ha numero definitivo. Il progressivo si assegna all’emissione.' : 'Numerazione pro forma PF/…' ?></p>
          </div>
        </div>
        <div class="commercial-pair">
          <div class="field">
            <label>Data</label>
            <input type="date" name="doc_date" required value="<?= e((string) $current('doc_date', date('Y-m-d'))) ?>">
          </div>
          <div class="field">
            <label>Cliente</label>
            <input name="customer_name" maxlength="200" value="<?= e((string) $current('customer_name')) ?>" placeholder="Ragione sociale o nome">
          </div>
        </div>
        <div class="commercial-pair">
          <div class="field">
            <label>P. IVA</label>
            <input name="customer_vat" maxlength="40" value="<?= e((string) $current('customer_vat')) ?>">
          </div>
          <div class="field">
            <label>Codice fiscale</label>
            <input name="customer_tax_code" maxlength="16" value="<?= e((string) $current('customer_tax_code')) ?>">
          </div>
        </div>
        <div class="commercial-pair">
          <div class="field">
            <label>Contatto in rubrica</label>
            <select name="contact_id">
              <option value="0">Nessuno</option>
              <?php foreach ($contacts as $contactRow): ?>
                <?php $cid = (int) ($contactRow['id'] ?? 0); ?>
                <option value="<?= $cid ?>" <?= $contactId === $cid ? 'selected' : '' ?>><?= e((string) ($contactRow['display_as'] ?? $contactRow['company'] ?? '')) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label>Tipo soggetto</label>
            <select name="customer_subject_type">
              <?php foreach (['company' => 'Azienda', 'private' => 'Privato', 'pa' => 'PA'] as $value => $label): ?>
                <option value="<?= e($value) ?>" <?= (string) $current('customer_subject_type', 'company') === $value ? 'selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="commercial-pair">
          <div class="field">
            <label>Nome</label>
            <input name="customer_first_name" maxlength="60" value="<?= e((string) $current('customer_first_name')) ?>">
          </div>
          <div class="field">
            <label>Cognome</label>
            <input name="customer_last_name" maxlength="60" value="<?= e((string) $current('customer_last_name')) ?>">
          </div>
        </div>
        <div class="commercial-pair">
          <div class="field">
            <label>Indirizzo</label>
            <input name="customer_street" maxlength="60" value="<?= e((string) $current('customer_street')) ?>">
          </div>
          <div class="field">
            <label>Civico</label>
            <input name="customer_street_number" maxlength="8" value="<?= e((string) $current('customer_street_number')) ?>">
          </div>
        </div>
        <div class="commercial-pair">
          <div class="field">
            <label>CAP</label>
            <input name="customer_cap" maxlength="10" value="<?= e((string) $current('customer_cap')) ?>">
          </div>
          <div class="field">
            <label>Comune</label>
            <input name="customer_city" maxlength="60" value="<?= e((string) $current('customer_city')) ?>">
          </div>
        </div>
        <div class="commercial-pair">
          <div class="field">
            <label>Provincia</label>
            <input name="customer_province" maxlength="2" value="<?= e((string) $current('customer_province')) ?>">
          </div>
          <div class="field">
            <label>Nazione</label>
            <input name="customer_country" maxlength="2" value="<?= e((string) $current('customer_country', 'IT')) ?>">
          </div>
        </div>
        <input type="hidden" name="customer_address" value="<?= e((string) $current('customer_address')) ?>">
      <?php else: ?>
        <div class="commercial-pair">
          <div class="field">
            <label>Numero</label>
            <input name="number" maxlength="80" value="<?= e($numberValue) ?>" placeholder="Es. 2026/001" data-invoice-number>
          </div>
          <div class="field">
            <label>Data</label>
            <input type="date" name="doc_date" required value="<?= e((string) $current('doc_date', date('Y-m-d'))) ?>">
          </div>
        </div>
        <div class="commercial-pair">
          <div class="field">
            <label>Cliente</label>
            <input name="customer_name" maxlength="200" value="<?= e((string) $current('customer_name')) ?>" placeholder="Ragione sociale o nome">
          </div>
          <div class="field">
            <label>P. IVA / CF</label>
            <input name="customer_vat" maxlength="40" value="<?= e((string) $current('customer_vat')) ?>">
          </div>
        </div>
        <div class="field">
          <label>Indirizzo</label>
          <input name="customer_address" maxlength="2000" value="<?= e((string) $current('customer_address')) ?>">
        </div>
      <?php endif; ?>
      <?php
        $jobSelected = (int) $current('job_id', 0);
        $jobFieldId = 'doc-job-id';
        require __DIR__ . '/../partials/job-select.php';
      ?>
      <div class="commercial-pair">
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
    </div>

    <div class="section-head commercial-lines-head">
      <h3>Righe</h3>
      <?php if ($warehouseEnabled): ?>
        <div class="row-actions">
          <select data-warehouse-pick class="commercial-warehouse-pick">
            <option value="">Aggiungi da magazzino…</option>
            <?php foreach ($warehouseProducts as $product): ?>
              <option
                value="<?= (int) $product['id'] ?>"
                data-name="<?= e((string) $product['name']) ?>"
                data-unit="<?= e((string) $product['unit']) ?>"
                data-price="<?= e(format_amount_it((float) $product['price'])) ?>"
              ><?= e(trim(($product['sku'] !== '' ? $product['sku'] . ' · ' : '') . $product['name'])) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>
    </div>
    <?php if (!empty($errors['lines'])): ?><p class="field-error"><?= e($errors['lines']) ?></p><?php endif; ?>
    <div class="report-section commercial-lines" data-rows="commercial-lines" data-commercial-lines>
      <?php foreach ($lines as $row): ?>
        <?php
          $qty = is_numeric($row['qty']) ? (float) $row['qty'] : (parse_amount_it((string) $row['qty']) ?? 1.0);
          $price = $row['price'] === '' ? 0.0 : (is_numeric($row['price']) ? (float) $row['price'] : (parse_amount_it((string) $row['price']) ?? 0.0));
          $vat = is_numeric($row['vat']) ? (float) $row['vat'] : (parse_amount_it((string) $row['vat']) ?? 22.0);
          $lineNet = round($qty * $price, 2);
        ?>
        <div class="commercial-line-row" data-row>
          <input type="hidden" name="line_product_id[]" value="<?= (int) $row['product_id'] ?>" data-line-product>
          <input type="hidden" name="line_key[]" value="<?= e((string) ($row['line_key'] ?? '')) ?>">
          <div class="field commercial-line-desc"><label>Descrizione</label><input name="line_description[]" value="<?= e((string) $row['description']) ?>" data-line-desc></div>
          <div class="field commercial-line-unit">
            <label>U.M.</label>
            <select name="line_unit[]" data-line-unit>
              <?php foreach ($units as $value => $label): ?>
                <option value="<?= e($value) ?>" <?= $row['unit'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field commercial-line-qty"><label>Q.tà</label><input name="line_qty[]" inputmode="decimal" data-amount-it data-line-qty value="<?= e(format_amount_it($qty)) ?>"></div>
          <div class="field commercial-line-price"><label>Prezzo</label><input name="line_price[]" inputmode="decimal" data-amount-it data-line-price value="<?= e($row['price'] === '' ? '' : format_amount_it($price)) ?>"></div>
          <div class="field commercial-line-vat"><label>IVA %</label><input name="line_vat[]" inputmode="decimal" data-amount-it data-line-vat value="<?= e(format_amount_it($vat)) ?>"></div>
          <div class="field commercial-line-total"><label>Totale riga</label><input value="<?= e(format_amount_it($lineNet)) ?>" readonly tabindex="-1" data-line-total></div>
          <button class="btn btn-ghost btn-sm commercial-line-remove" type="button" data-remove-row aria-label="Rimuovi riga"><?= icon('trash', 'btn-icon') ?></button>
        </div>
        <?php if ($isFiscal): ?>
        <div class="commercial-pair">
          <div class="field"><label>Natura</label><input name="line_natura[]" maxlength="4" value="<?= e((string) $row['natura']) ?>" placeholder="N2.2"></div>
          <div class="field"><label>Riferimento normativo</label><input name="line_norma[]" maxlength="100" value="<?= e((string) $row['riferimento_normativo']) ?>"></div>
        </div>
        <div class="commercial-pair">
          <div class="field"><label>Sconto %</label><input name="line_discount_percent[]" inputmode="decimal" value="<?= e((string) $row['discount_percent']) ?>"></div>
          <div class="field"><label>Sconto importo</label><input name="line_discount_amount[]" inputmode="decimal" value="<?= e((string) $row['discount_amount']) ?>"></div>
        </div>
        <?php endif; ?>
      <?php endforeach; ?>
    </div>
    <p><button class="btn btn-ghost btn-sm" type="button" data-add-row="commercial-lines"><?= icon('plus', 'btn-icon') ?> Aggiungi riga libera</button></p>

    <div class="commercial-totals" data-commercial-totals>
      <div><span>Totale</span><strong data-total-net><?= e(money($totals['net'], $currency)) ?></strong></div>
      <div><span>IVA</span><strong data-total-vat><?= e(money($totals['vat'], $currency)) ?></strong></div>
      <div><span>Totale ivato</span><strong data-total-gross><?= e(money($totals['gross'], $currency)) ?></strong></div>
    </div>

    <?php if ($isInvoice): ?>
    <details class="commercial-fold commercial-fold-toggle">
      <summary>Fatturazione elettronica</summary>
      <div class="commercial-fold-body">
        <label class="check">
          <input type="checkbox" name="einvoice_attach_pdf" value="1" <?= $attachPdf ? 'checked' : '' ?>>
          Allega PDF al documento elettronico
        </label>
        <label class="check">
          <input type="checkbox" name="einvoice_pa" value="1" <?= $publicAdmin ? 'checked' : '' ?>>
          Pubblica Amministrazione
        </label>
        <div class="commercial-pair">
          <div class="field">
            <label>Codice destinatario</label>
            <input name="recipient_code" maxlength="16" value="<?= e($recipientCode) ?>" placeholder="000000">
          </div>
          <div class="field">
            <label>Indirizzo PEC</label>
            <input name="pec" maxlength="200" value="<?= e($pec) ?>" placeholder="Opzionale">
          </div>
        </div>
        <div class="commercial-pair">
          <div class="field">
            <label>Esigibilità IVA</label>
            <select name="vat_collectability">
              <?php foreach (\App\Models\CommercialDoc::VAT_COLLECTABILITY as $value => $label): ?>
                <option value="<?= e($value) ?>" <?= $vatCollectability === $value ? 'selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label>Emesso in seguito a</label>
            <select name="issued_following">
              <?php foreach (\App\Models\CommercialDoc::ISSUED_FOLLOWING as $value => $label): ?>
                <option value="<?= e($value) ?>" <?= $issuedFollowing === $value ? 'selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="commercial-pair">
          <div class="field">
            <label>Scadenza pagamento</label>
            <input type="date" name="payment_due_on" value="<?= e((string) $current('payment_due_on')) ?>">
          </div>
          <div class="field">
            <label class="check">
              <input type="checkbox" name="stamp_duty" value="1" <?= (string) $current('stamp_duty', '0') === '1' ? 'checked' : '' ?>>
              Bollo virtuale
            </label>
          </div>
        </div>
        <div class="commercial-pair">
          <div class="field">
            <label>Numero fattura collegata</label>
            <input name="related_invoice_number" maxlength="20" value="<?= e((string) $current('related_invoice_number')) ?>">
          </div>
          <div class="field">
            <label>Data fattura collegata</label>
            <input type="date" name="related_invoice_date" value="<?= e((string) $current('related_invoice_date')) ?>">
          </div>
        </div>
        <input type="hidden" name="related_invoice_id" value="<?= (int) $current('related_invoice_id', 0) ?>">
        <?php foreach ($installments as $rata): ?>
          <div class="commercial-pair">
            <div class="field">
              <label>Rata scadenza</label>
              <input type="date" name="installment_due[]" value="<?= e((string) ($rata['due_on'] ?? '')) ?>">
            </div>
            <div class="field">
              <label>Rata importo</label>
              <input name="installment_amount[]" inputmode="decimal" value="<?= e((string) ($rata['amount'] ?? '')) ?>">
            </div>
          </div>
        <?php endforeach; ?>
        <div class="commercial-pair">
          <div class="field">
            <label>Metodo di pagamento</label>
            <select name="payment_method">
              <?php foreach (\App\Models\CommercialDoc::PAYMENT_METHODS as $value => $label): ?>
                <option value="<?= e($value) ?>" <?= $paymentMethod === $value ? 'selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label>Nome istituto di credito</label>
            <input name="bank_name" maxlength="200" value="<?= e($bankName) ?>" placeholder="Opzionale">
          </div>
        </div>
        <div class="commercial-pair">
          <div class="field">
            <label>IBAN</label>
            <input name="iban" maxlength="34" value="<?= e($iban) ?>">
          </div>
          <div class="field">
            <label>Nome beneficiario</label>
            <input name="beneficiary_name" maxlength="200" value="<?= e($beneficiaryName) ?>" placeholder="Opzionale">
          </div>
        </div>
        <div class="commercial-attrs">
          <p class="commercial-attrs-title">Altri attributi</p>
          <div class="commercial-pair">
            <div class="field">
              <label>2.1.1 TipoDocumento</label>
              <select name="document_type">
                <?php foreach (\App\Models\CommercialDoc::DOCUMENT_TYPES as $value => $label): ?>
                  <option value="<?= e($value) ?>" <?= $documentType === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
          <details class="commercial-fold commercial-fold-nested">
            <summary>Modifica attributi avanzati</summary>
            <div class="field">
              <label>Attributi avanzati</label>
              <textarea name="extra_attributes" rows="4" maxlength="4000" placeholder="Altri attributi del documento elettronico"><?= e($extraAttributes) ?></textarea>
            </div>
          </details>
        </div>
        <p class="muted commercial-hint">Dopo l’emissione scarichi l’XML e lo carichi sul portale Fatture e Corrispettivi. BizPlan non invia allo SDI e non sostituisce la conservazione a norma.</p>
      </div>
    </details>
    <details class="commercial-fold commercial-fold-toggle">
      <summary>Contributi e ritenute</summary>
      <div class="commercial-fold-body">
        <div class="commercial-pair">
          <div class="field">
            <label>Cassa %</label>
            <input name="pension_fund_percent" inputmode="decimal" data-amount-it data-invoice-fund value="<?= e(format_amount_it($fundPercent)) ?>" placeholder="Es. 4">
          </div>
          <div class="field">
            <label>Tipo cassa</label>
            <input name="pension_fund_type" maxlength="4" value="<?= e((string) $current('pension_fund_type')) ?>" placeholder="TC22">
          </div>
          <div class="field">
            <label>IVA cassa %</label>
            <input name="pension_fund_vat" inputmode="decimal" value="<?= e((string) $current('pension_fund_vat', '22')) ?>">
          </div>
          <div class="field">
            <label>Importo cassa</label>
            <input value="<?= e(format_amount_it($contributions['pension_fund_amount'])) ?>" readonly tabindex="-1" data-invoice-fund-amount>
          </div>
        </div>
        <div class="commercial-pair">
          <div class="field">
            <label>Ritenuta d'acconto %</label>
            <input name="withholding_percent" inputmode="decimal" data-amount-it data-invoice-withholding value="<?= e(format_amount_it($withholdingPercent)) ?>" placeholder="Es. 20">
          </div>
          <div class="field">
            <label>Tipo ritenuta</label>
            <input name="withholding_type" maxlength="4" value="<?= e((string) $current('withholding_type', 'RT01')) ?>">
          </div>
          <div class="field">
            <label>Causale ritenuta</label>
            <input name="withholding_reason" maxlength="2" value="<?= e((string) $current('withholding_reason')) ?>" placeholder="A">
          </div>
          <div class="field">
            <label>Importo ritenuta</label>
            <input value="<?= e(format_amount_it($contributions['withholding_amount'])) ?>" readonly tabindex="-1" data-invoice-withholding-amount>
          </div>
        </div>
        <p class="muted commercial-hint">Importo cassa = totale imponibile × cassa %. Importo ritenuta = totale imponibile × ritenuta %. Totale, IVA e totale ivato delle righe restano quelli già calcolati.</p>
      </div>
    </details>
    <?php endif; ?>

    <div class="field commercial-notes">
      <div class="commercial-notes-head">
        <label>Note</label>
        <?php if ($isInvoice): ?>
          <label class="check">
            <input type="hidden" name="notes_print_visible" value="0">
            <input type="checkbox" name="notes_print_visible" value="1" <?= $notesPrintVisible ? 'checked' : '' ?>>
            Visibile in stampa
          </label>
        <?php endif; ?>
      </div>
      <textarea name="notes" rows="3"><?= e((string) $current('notes')) ?></textarea>
    </div>
    <label class="check">
      <input type="checkbox" name="shared_with_family" value="1" <?= $shared ? 'checked' : '' ?>>
      Condividi con l’azienda
    </label>
    <div class="row-actions">
      <button class="btn btn-primary" type="submit"><?= icon('check', 'btn-icon') ?> Salva</button>
      <?php if ($editing): ?>
        <a class="btn btn-ghost" href="<?= e($basePath . '/' . (int) $doc['id'] . '?stampa=1') ?>" data-print-sheet><?= icon('print', 'btn-icon') ?> Stampa</a>
      <?php endif; ?>
      <?php if ($editing && $isProforma): ?>
        <button class="btn btn-accent" type="submit" formaction="<?= e($basePath . '/' . (int) $doc['id'] . '/converti') ?>" formmethod="post" data-confirm="Creare una fattura fiscale con gli stessi dati e la nota di saldo della pro forma?"><?= icon('invoice', 'btn-icon') ?> Converti in fattura</button>
      <?php endif; ?>
      <?php if ($editing && $isQuote): ?>
        <button class="btn btn-accent" type="submit" formaction="<?= e($basePath . '/' . (int) $doc['id'] . '/converti') ?>" formmethod="post" data-confirm="Creare una fattura con i dati di questo preventivo?"><?= icon('invoice', 'btn-icon') ?> Converti in fattura</button>
      <?php endif; ?>
      <?php if ($editing && $isFiscal && \App\Models\CommercialDoc::isIssued($doc)): ?>
        <a class="btn btn-ghost" href="<?= e($basePath . '/' . (int) $doc['id'] . '/xml') ?>"><?= icon('download', 'btn-icon') ?> Scarica XML</a>
      <?php endif; ?>
      <a class="btn btn-ghost" href="<?= e($basePath) ?>">Annulla</a>
    </div>
  </form>
</section>
<template id="tpl-commercial-lines">
  <div class="commercial-line-row" data-row>
    <input type="hidden" name="line_product_id[]" value="0" data-line-product>
    <input type="hidden" name="line_key[]" value="">
    <div class="field commercial-line-desc"><label>Descrizione</label><input name="line_description[]" value="" data-line-desc></div>
    <div class="field commercial-line-unit">
      <label>U.M.</label>
      <select name="line_unit[]" data-line-unit>
        <?php foreach ($units as $value => $label): ?>
          <option value="<?= e($value) ?>" <?= $value === 'Pz' ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field commercial-line-qty"><label>Q.tà</label><input name="line_qty[]" inputmode="decimal" data-amount-it data-line-qty value="1,00"></div>
    <div class="field commercial-line-price"><label>Prezzo</label><input name="line_price[]" inputmode="decimal" data-amount-it data-line-price value=""></div>
    <div class="field commercial-line-vat"><label>IVA %</label><input name="line_vat[]" inputmode="decimal" data-amount-it data-line-vat value="22,00"></div>
    <div class="field commercial-line-total"><label>Totale riga</label><input value="0,00" readonly tabindex="-1" data-line-total></div>
    <button class="btn btn-ghost btn-sm commercial-line-remove" type="button" data-remove-row aria-label="Rimuovi riga"><?= icon('trash', 'btn-icon') ?></button>
  </div>
  <?php if (!empty($isFiscal)): ?>
    <input type="hidden" name="line_natura[]" value="">
    <input type="hidden" name="line_norma[]" value="">
    <input type="hidden" name="line_discount_percent[]" value="">
    <input type="hidden" name="line_discount_amount[]" value="">
  <?php endif; ?>
</template>
<?php if ($warehouseEnabled): ?>
<script type="application/json" id="fp-warehouse-products"><?= json_encode($warehouseProducts, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<?php endif; ?>
