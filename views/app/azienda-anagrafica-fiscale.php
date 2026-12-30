<?php
$fiscal = is_array($fiscal ?? null) ? $fiscal : [];
$canEditFiscal = !empty($canEditFiscal);
$regime = strtoupper((string) ($fiscal['tax_regime'] ?? ''));
?>
<section class="card">
  <div class="section-head">
    <div>
      <p class="eyebrow">Azienda</p>
      <h2>Anagrafica fiscale</h2>
      <p class="muted">Dati usati per le fatture elettroniche. Completali prima di emettere.</p>
    </div>
  </div>
  <?php if (!$canEditFiscal): ?>
    <p class="muted">Solo il referente può modificare l’anagrafica fiscale.</p>
    <dl class="contact-show-dl">
      <div><dt>Ragione sociale</dt><dd><?= e((string) ($fiscal['fiscal_name'] ?? '—')) ?></dd></div>
      <div><dt>Partita IVA</dt><dd><?= e((string) ($fiscal['vat_number'] ?? '—')) ?></dd></div>
      <div><dt>Regime</dt><dd><?= e((string) ($fiscal['tax_regime'] ?? '—')) ?></dd></div>
    </dl>
  <?php else: ?>
    <form class="form" method="post" action="/app/azienda/anagrafica-fiscale">
      <?= csrf_field() ?>
      <div class="grid-2">
        <div class="field">
          <label for="fiscal-name">Ragione sociale</label>
          <input id="fiscal-name" name="fiscal_name" maxlength="80" value="<?= e((string) ($fiscal['fiscal_name'] ?? '')) ?>">
        </div>
        <div class="field">
          <label for="fiscal-regime">Regime fiscale</label>
          <select id="fiscal-regime" name="tax_regime">
            <option value="">Seleziona</option>
            <?php foreach (\App\Models\Household::TAX_REGIMES as $code => $label): ?>
              <option value="<?= e($code) ?>" <?= $regime === $code ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="fiscal-first">Nome (se ditta individuale)</label>
          <input id="fiscal-first" name="fiscal_first_name" maxlength="60" value="<?= e((string) ($fiscal['fiscal_first_name'] ?? '')) ?>">
        </div>
        <div class="field">
          <label for="fiscal-last">Cognome</label>
          <input id="fiscal-last" name="fiscal_last_name" maxlength="60" value="<?= e((string) ($fiscal['fiscal_last_name'] ?? '')) ?>">
        </div>
        <div class="field">
          <label for="fiscal-vat">Partita IVA</label>
          <input id="fiscal-vat" name="vat_number" maxlength="16" value="<?= e((string) ($fiscal['vat_number'] ?? '')) ?>" inputmode="numeric">
        </div>
        <div class="field">
          <label for="fiscal-cf">Codice fiscale</label>
          <input id="fiscal-cf" name="tax_code" maxlength="16" value="<?= e((string) ($fiscal['tax_code'] ?? '')) ?>">
        </div>
        <div class="field">
          <label for="fiscal-address">Indirizzo</label>
          <input id="fiscal-address" name="fiscal_address" maxlength="60" value="<?= e((string) ($fiscal['fiscal_address'] ?? '')) ?>">
        </div>
        <div class="field">
          <label for="fiscal-cap">CAP</label>
          <input id="fiscal-cap" name="fiscal_cap" maxlength="5" value="<?= e((string) ($fiscal['fiscal_cap'] ?? '')) ?>" inputmode="numeric">
        </div>
        <div class="field">
          <label for="fiscal-city">Comune</label>
          <input id="fiscal-city" name="fiscal_city" maxlength="60" value="<?= e((string) ($fiscal['fiscal_city'] ?? '')) ?>">
        </div>
        <div class="field">
          <label for="fiscal-prov">Provincia</label>
          <input id="fiscal-prov" name="fiscal_province" maxlength="2" value="<?= e((string) ($fiscal['fiscal_province'] ?? '')) ?>">
        </div>
        <div class="field">
          <label for="fiscal-country">Nazione</label>
          <input id="fiscal-country" name="fiscal_country" maxlength="2" value="<?= e((string) (($fiscal['fiscal_country'] ?? '') !== '' ? $fiscal['fiscal_country'] : 'IT')) ?>">
        </div>
        <div class="field">
          <label for="fiscal-pec">PEC</label>
          <input id="fiscal-pec" type="email" name="fiscal_pec" maxlength="200" value="<?= e((string) ($fiscal['fiscal_pec'] ?? '')) ?>">
        </div>
        <div class="field">
          <label for="fiscal-iban">IBAN</label>
          <input id="fiscal-iban" name="fiscal_iban" maxlength="34" value="<?= e((string) ($fiscal['fiscal_iban'] ?? '')) ?>">
        </div>
        <div class="field">
          <label for="fiscal-cassa">Tipo cassa previdenziale</label>
          <input id="fiscal-cassa" name="pension_fund_type" maxlength="4" value="<?= e((string) ($fiscal['pension_fund_type'] ?? '')) ?>" placeholder="TC22">
        </div>
        <div class="field">
          <label for="fiscal-seq">Numero iniziale fatture</label>
          <input id="fiscal-seq" name="invoice_seq_start" inputmode="numeric" value="<?= e((string) ((int) ($fiscal['invoice_seq_start'] ?? 1))) ?>">
        </div>
      </div>
      <div class="form-actions">
        <button class="btn btn-primary" type="submit">Salva anagrafica fiscale</button>
      </div>
    </form>
  <?php endif; ?>
</section>
