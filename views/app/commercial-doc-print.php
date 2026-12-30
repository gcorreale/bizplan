<?php
$kind = (string) ($kind ?? 'quote');
$doc = is_array($doc ?? null) ? $doc : [];
$lines = is_array($lines ?? null) ? $lines : [];
$currency = (string) ($doc['currency'] ?? 'EUR');
$number = trim((string) ($doc['number'] ?? '')) !== '' ? (string) $doc['number'] : ('#' . (int) ($doc['id'] ?? 0));
$typeLabel = \App\Models\CommercialDoc::invoiceTypeLabel($doc + ['kind' => $kind]);
$kindLabel = \App\Models\CommercialDoc::KINDS[$kind] ?? 'Documento';
$printHeading = $kindLabel . ' ' . $number;
$printMeta = trim(($typeLabel !== '' ? $typeLabel . ' · ' : '') . date('d/m/Y', strtotime((string) ($doc['doc_date'] ?? '')) ?: time()));
$statuses = ['bozza' => 'Bozza', 'inviato' => 'Inviato', 'confermato' => 'Confermato', 'pagato' => 'Pagato', 'annullato' => 'Annullato', 'emessa' => 'Emessa', 'sdi_scartata' => 'Scartata SDI'];
$statusLabel = $statuses[(string) ($doc['status'] ?? '')] ?? (string) ($doc['status'] ?? '');
$isInvoice = $kind === 'invoice';
$calc = $isInvoice
    ? \App\Services\InvoiceCalculator::compute($doc + ['kind' => 'invoice', 'lines_json' => $doc['lines_json'] ?? \App\Models\CommercialDoc::encodeLines($lines)])
    : null;
$totals = $calc === null ? \App\Models\CommercialDoc::totals($lines) : null;
$printLines = $calc !== null ? $calc['lines'] : $lines;
$hasDiscount = false;
foreach ($printLines as $row) {
    if ((float) ($row['discount_percent'] ?? 0) > 0 || (float) ($row['discount_amount'] ?? 0) > 0) {
        $hasDiscount = true;
        break;
    }
}
$cell = static function (?string $value): string {
    $value = trim((string) $value);

    return $value !== '' ? e($value) : '—';
};
$fmtDate = static function (string $raw): string {
    if ($raw === '') {
        return '';
    }
    $ts = strtotime($raw);

    return $ts ? date('d/m/Y', $ts) : $raw;
};
$address = trim((string) ($doc['customer_address'] ?? ''));
if ($address === '') {
    $street = trim(trim((string) ($doc['customer_street'] ?? '')) . ' ' . trim((string) ($doc['customer_street_number'] ?? '')));
    $city = trim(trim((string) ($doc['customer_cap'] ?? '')) . ' ' . trim((string) ($doc['customer_city'] ?? '')));
    $prov = trim((string) ($doc['customer_province'] ?? ''));
    $country = trim((string) ($doc['customer_country'] ?? ''));
    $address = trim(implode(', ', array_filter([$street, $city, $prov !== '' ? $prov : null, $country !== '' && strtoupper($country) !== 'IT' ? $country : null])));
}
$docType = \App\Models\CommercialDoc::normalizeDocumentType((string) ($doc['document_type'] ?? 'TD01'));
$docTypeLabel = \App\Models\CommercialDoc::DOCUMENT_TYPES[$docType] ?? $docType;
$payMethod = \App\Models\CommercialDoc::normalizePaymentMethod((string) ($doc['payment_method'] ?? ''));
$payLabel = \App\Models\CommercialDoc::PAYMENT_METHODS[$payMethod] ?? $payMethod;
$vatCollect = \App\Models\CommercialDoc::normalizeVatCollectability((string) ($doc['vat_collectability'] ?? ''));
$vatCollectLabel = \App\Models\CommercialDoc::VAT_COLLECTABILITY[$vatCollect] ?? $vatCollect;
$issuedFollowing = \App\Models\CommercialDoc::normalizeIssuedFollowing((string) ($doc['issued_following'] ?? ''));
$issuedFollowingLabel = \App\Models\CommercialDoc::ISSUED_FOLLOWING[$issuedFollowing] ?? $issuedFollowing;
$installments = \App\Models\CommercialDoc::decodeInstallments($doc['payment_installments_json'] ?? '[]');
$notesText = trim((string) ($doc['notes'] ?? ''));
$showNotes = $notesText !== '' && ($kind !== 'invoice' || \App\Models\CommercialDoc::notesVisibleInPrint($doc));
require dirname(__DIR__) . '/partials/print-document-start.php';
?>
<section class="print-section">
  <h2 class="print-section-title">Documento</h2>
  <table class="print-kv">
    <tbody>
      <tr>
        <th>Tipo</th>
        <td><?= $cell($kindLabel . ($typeLabel !== '' ? ' · ' . $typeLabel : '')) ?></td>
        <th>Numero</th>
        <td><?= $cell($number) ?></td>
      </tr>
      <tr>
        <th>Data</th>
        <td><?= $cell($fmtDate((string) ($doc['doc_date'] ?? ''))) ?></td>
        <th>Stato</th>
        <td><?= $cell($statusLabel) ?></td>
      </tr>
      <?php if ($isInvoice): ?>
        <tr>
          <th>Tipo documento</th>
          <td><?= $cell($docTypeLabel) ?></td>
          <th>Valuta</th>
          <td><?= $cell($currency) ?></td>
        </tr>
        <?php if ($vatCollect !== '' || $issuedFollowing !== ''): ?>
          <tr>
            <th>Esigibilità IVA</th>
            <td><?= $cell($vatCollect !== '' ? $vatCollectLabel : '') ?></td>
            <th>Emessa a seguito di</th>
            <td><?= $cell($issuedFollowing !== '' ? $issuedFollowingLabel : '') ?></td>
          </tr>
        <?php endif; ?>
      <?php endif; ?>
    </tbody>
  </table>
</section>
<section class="print-section">
  <h2 class="print-section-title">Cliente</h2>
  <table class="print-kv">
    <tbody>
      <tr>
        <th>Nome</th>
        <td><?= $cell((string) ($doc['customer_name'] ?? '')) ?></td>
        <th>P. IVA</th>
        <td><?= $cell((string) ($doc['customer_vat'] ?? '')) ?></td>
      </tr>
      <?php if ($isInvoice): ?>
        <tr>
          <th>Codice fiscale</th>
          <td><?= $cell((string) ($doc['customer_tax_code'] ?? '')) ?></td>
          <th>Codice destinatario</th>
          <td><?= $cell((string) ($doc['recipient_code'] ?? '')) ?></td>
        </tr>
        <?php if (trim((string) ($doc['pec'] ?? '')) !== ''): ?>
          <tr class="full">
            <th>PEC</th>
            <td colspan="3"><?= $cell((string) $doc['pec']) ?></td>
          </tr>
        <?php endif; ?>
      <?php endif; ?>
      <tr class="full">
        <th>Indirizzo</th>
        <td colspan="3"><?= $cell($address) ?></td>
      </tr>
    </tbody>
  </table>
</section>
<section class="print-section">
  <h2 class="print-section-title">Righe</h2>
  <table class="print-table">
    <thead>
      <tr>
        <th>Descrizione</th>
        <th>U.M.</th>
        <th class="num">Q.tà</th>
        <th class="num">Prezzo</th>
        <?php if ($hasDiscount): ?><th class="num">Sconto</th><?php endif; ?>
        <th class="num">IVA %</th>
        <th class="num">Totale</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($printLines as $row): ?>
        <?php
          $qty = (float) ($row['qty'] ?? 0);
          $price = (float) ($row['price'] ?? 0);
          $vatRate = (float) ($row['vat_rate'] ?? $row['vat'] ?? 0);
          $lineTotal = isset($row['net']) ? (float) $row['net'] : \App\Models\CommercialDoc::lineNet($row);
          $discountBits = [];
          if ((float) ($row['discount_percent'] ?? 0) > 0) {
              $discountBits[] = format_amount_it((float) $row['discount_percent']) . '%';
          }
          if ((float) ($row['discount_amount'] ?? 0) > 0) {
              $discountBits[] = money((float) $row['discount_amount'], $currency);
          }
        ?>
        <tr>
          <td>
            <?= e((string) ($row['description'] ?? '')) ?>
            <?php if (trim((string) ($row['natura'] ?? '')) !== ''): ?>
              <br><em><?= e((string) $row['natura']) ?><?php if (trim((string) ($row['riferimento_normativo'] ?? '')) !== ''): ?> · <?= e((string) $row['riferimento_normativo']) ?><?php endif; ?></em>
            <?php endif; ?>
          </td>
          <td><?= e(\App\Models\CommercialDoc::normalizeUnit((string) ($row['unit'] ?? 'Pz'))) ?></td>
          <td class="num"><?= e(format_amount_it($qty)) ?></td>
          <td class="num"><?= e(money($price, $currency)) ?></td>
          <?php if ($hasDiscount): ?><td class="num"><?= e($discountBits !== [] ? implode(' + ', $discountBits) : '—') ?></td><?php endif; ?>
          <td class="num"><?= e(format_amount_it($vatRate)) ?></td>
          <td class="num"><?= e(money($lineTotal, $currency)) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>
<section class="print-section">
  <h2 class="print-section-title">Totali</h2>
  <table class="print-kv">
    <tbody>
      <?php if ($calc !== null): ?>
        <tr>
          <th>Imponibile</th>
          <td><?= e(money((float) $calc['net'], $currency)) ?></td>
          <th>IVA</th>
          <td><?= e(money((float) $calc['vat'], $currency)) ?></td>
        </tr>
        <?php if ((float) $calc['pension_fund_amount'] > 0): ?>
          <tr>
            <th>Cassa previdenziale</th>
            <td><?= e(money((float) $calc['pension_fund_amount'], $currency)) ?> (<?= e(format_amount_it((float) ($doc['pension_fund_percent'] ?? 0))) ?>%)</td>
            <th>Tipo / IVA cassa</th>
            <td><?= $cell(trim((string) ($doc['pension_fund_type'] ?? '') . ' ' . format_amount_it((float) ($doc['pension_fund_vat'] ?? 0)) . '%')) ?></td>
          </tr>
        <?php endif; ?>
        <?php if ((float) $calc['withholding_amount'] > 0): ?>
          <tr>
            <th>Ritenuta</th>
            <td><?= e(money((float) $calc['withholding_amount'], $currency)) ?> (<?= e(format_amount_it((float) ($doc['withholding_percent'] ?? 0))) ?>%)</td>
            <th>Tipo / causale</th>
            <td><?= $cell(trim((string) ($doc['withholding_type'] ?? '') . ' ' . (string) ($doc['withholding_reason'] ?? ''))) ?></td>
          </tr>
        <?php endif; ?>
        <?php if ((float) $calc['stamp_amount'] > 0): ?>
          <tr>
            <th>Bollo</th>
            <td><?= e(money((float) $calc['stamp_amount'], $currency)) ?></td>
            <th>Totale documento</th>
            <td><?= e(money((float) $calc['document_total'], $currency)) ?></td>
          </tr>
        <?php else: ?>
          <tr>
            <th>Totale documento</th>
            <td><?= e(money((float) $calc['document_total'], $currency)) ?></td>
            <th>Totale ivato</th>
            <td><?= e(money((float) $calc['gross'], $currency)) ?></td>
          </tr>
        <?php endif; ?>
        <tr>
          <th>Netto a pagare</th>
          <td><?= e(money((float) $calc['amount_due'], $currency)) ?></td>
          <th>Totale ivato</th>
          <td><?= e(money((float) $calc['gross'], $currency)) ?></td>
        </tr>
      <?php else: ?>
        <tr>
          <th>Totale</th>
          <td><?= e(money((float) $totals['net'], $currency)) ?></td>
          <th>IVA</th>
          <td><?= e(money((float) $totals['vat'], $currency)) ?></td>
        </tr>
        <tr>
          <th>Totale ivato</th>
          <td colspan="3"><?= e(money((float) $totals['gross'], $currency)) ?></td>
        </tr>
      <?php endif; ?>
    </tbody>
  </table>
</section>
<?php if ($isInvoice): ?>
<section class="print-section">
  <h2 class="print-section-title">Pagamento</h2>
  <table class="print-kv">
    <tbody>
      <tr>
        <th>Metodo</th>
        <td><?= $cell($payMethod !== '' ? $payLabel : '') ?></td>
        <th>Scadenza</th>
        <td><?= $cell($fmtDate((string) ($doc['payment_due_on'] ?? ''))) ?></td>
      </tr>
      <tr>
        <th>Banca</th>
        <td><?= $cell((string) ($doc['bank_name'] ?? '')) ?></td>
        <th>IBAN</th>
        <td><?= $cell((string) ($doc['iban'] ?? '')) ?></td>
      </tr>
      <?php if (trim((string) ($doc['beneficiary_name'] ?? '')) !== ''): ?>
        <tr class="full">
          <th>Beneficiario</th>
          <td colspan="3"><?= $cell((string) $doc['beneficiary_name']) ?></td>
        </tr>
      <?php endif; ?>
      <?php foreach ($installments as $i => $rata): ?>
        <tr>
          <th>Rata <?= (int) $i + 1 ?></th>
          <td><?= $cell($fmtDate((string) ($rata['due_on'] ?? ''))) ?></td>
          <th>Importo</th>
          <td><?= $cell(trim((string) ($rata['amount'] ?? '')) !== '' ? money((float) str_replace(',', '.', (string) $rata['amount']), $currency) : '') ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>
<?php if (trim((string) ($doc['extra_attributes'] ?? '')) !== ''): ?>
<section class="print-section">
  <h2 class="print-section-title">Altri dati</h2>
  <p class="print-notes"><?= e((string) $doc['extra_attributes']) ?></p>
</section>
<?php endif; ?>
<?php if ($showNotes): ?>
<section class="print-section">
  <h2 class="print-section-title">Note</h2>
  <p class="print-notes"><?= e((string) $doc['notes']) ?></p>
</section>
<?php endif; ?>
<?php require dirname(__DIR__) . '/partials/print-document-end.php'; ?>
