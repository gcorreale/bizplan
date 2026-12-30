<?php
$kind = (string) ($kind ?? '');
$record = is_array($record ?? null) ? $record : [];
$attachments = is_array($attachments ?? null) ? $attachments : [];
$people = is_array($people ?? null) ? $people : [];
$lines = is_array($lines ?? null) ? $lines : [];
$currentUserId = (int) ($currentUserId ?? 0);
$heading = trim((string) ($heading ?? 'Dettaglio'));
$fmtDate = static function (string $raw): string {
    if ($raw === '') {
        return '—';
    }
    $ts = strtotime($raw);

    return $ts ? date('d/m/Y', $ts) : $raw;
};
$fmtDateTime = static function (string $raw): string {
    if ($raw === '') {
        return '—';
    }
    $ts = strtotime($raw);

    return $ts ? date('d/m/Y H:i', $ts) : $raw;
};
$detailRow = static function (string $label, string $value, bool $html = false): void {
    if (trim(strip_tags($value)) === '' || $value === '—') {
        return;
    }
    echo '<div><dt>' . e($label) . '</dt><dd>' . ($html ? $value : e($value)) . '</dd></div>';
};
$urlHref = record_url_href((string) ($record['url'] ?? ''));
?>
<article class="record-detail" data-record-detail>
  <h3 class="record-detail-heading" data-record-detail-heading><?= e($heading) ?></h3>
  <?php if ($kind === 'event'): ?>
    <dl class="report-details">
      <?php
        $allDay = (int) ($record['all_day'] ?? 0) === 1;
        $detailRow('Inizio', $allDay ? $fmtDate((string) ($record['start_at'] ?? '')) : $fmtDateTime((string) ($record['start_at'] ?? '')));
        if (!empty($record['end_at'])) {
            $detailRow('Fine', $allDay ? $fmtDate((string) $record['end_at']) : $fmtDateTime((string) $record['end_at']));
        }
        $detailRow('Tutto il giorno', $allDay ? 'Sì' : 'No');
        $detailRow('Luogo', trim((string) ($record['location'] ?? '')));
        $detailRow('Centro di costo', trim((string) ($record['cost_center'] ?? '')));
        $interested = trim((string) ($record['interested_name'] ?? ''));
        if ($interested !== '') {
            $detailRow('Per', $interested);
        }
        $detailRow('Ricorda', remind_before_label($record['remind_before_minutes'] ?? 0, $record));
        if ((int) ($record['remind_all_day'] ?? 1) === 1) {
            $detailRow('Promemoria', 'Tutto il giorno');
        }
        $detailRow('Note', trim((string) ($record['description'] ?? '')));
        if ($urlHref !== '') {
            $detailRow('URL', '<a href="' . e($urlHref) . '" target="_blank" rel="noopener noreferrer">' . e($urlHref) . '</a>', true);
        }
        $detailRow('Stato', \App\Models\Event::isActive($record) ? 'Attivo' : 'Disattivato');
        $detailRow('Condiviso', (int) ($record['shared_with_family'] ?? 0) === 1 ? 'Con l\'azienda' : 'Privato');
        $detailRow('Autore', trim((string) ($record['owner_name'] ?? '')));
      ?>
    </dl>
  <?php elseif ($kind === 'deadline'): ?>
    <dl class="report-details">
      <?php
        $detailRow('Data', $fmtDate((string) ($record['due_on'] ?? '')));
        if (($record['amount'] ?? null) !== null && $record['amount'] !== '') {
            $detailRow('Importo', money((float) $record['amount']));
        }
        $detailRow('Destinatario', trim((string) ($record['recipient'] ?? '')));
        $typeLabel = deadline_recipient_type_label((string) ($record['recipient_type'] ?? ''));
        $detailRow('Tipo destinatario', $typeLabel);
        $detailRow('Centro di costo', trim((string) ($record['cost_center'] ?? '')));
        $detailRow('Chi paga', deadline_payer_label($record, $currentUserId, $people));
        $detailRow('Pagamento', deadline_payment_label($record));
        $series = deadline_installment_progress($record);
        $detailRow('Rate', $series);
        $statusBits = [];
        $statusBits[] = (int) ($record['is_active'] ?? 0) === 1 ? 'Attiva' : 'Disattivata';
        if ((int) ($record['is_completed'] ?? 0) === 1) {
            $statusBits[] = 'Completata';
        }
        if ((int) ($record['is_archived'] ?? 0) === 1 || !empty($record['archived_at'])) {
            $statusBits[] = 'Archiviata';
        }
        $detailRow('Stato', implode(' · ', $statusBits));
        $detailRow('Ricorda', remind_before_label($record['remind_before_minutes'] ?? 0, $record));
        if ((int) ($record['remind_all_day'] ?? 1) === 1) {
            $detailRow('Promemoria', 'Tutto il giorno');
        }
        $detailRow('Note', trim((string) ($record['description'] ?? '')));
        if ($urlHref !== '') {
            $detailRow('URL', '<a href="' . e($urlHref) . '" target="_blank" rel="noopener noreferrer">' . e($urlHref) . '</a>', true);
        }
        $detailRow('Condivisa', (int) ($record['shared_with_family'] ?? 0) === 1 ? 'Con l\'azienda' : 'Privata');
        $detailRow('Autore', trim((string) ($record['owner_name'] ?? '')));
      ?>
    </dl>
  <?php elseif ($kind === 'ledger'): ?>
    <dl class="report-details">
      <?php
        $detailRow('Soggetto', trim((string) ($record['subject'] ?? '')));
        $detailRow('Data fattura', $fmtDate((string) ($record['invoice_on'] ?? '')));
        $detailRow('Descrizione', trim((string) ($record['description'] ?? '')));
        $detailRow('Centro di costo', trim((string) ($record['cost_center'] ?? '')));
        $detailRow('Imponibile', money((float) ($record['taxable_amount'] ?? 0)));
        $detailRow('Cassa %', format_amount_it((float) ($record['pension_fund_percent'] ?? 0)));
        $detailRow('Importo cassa', money((float) ($record['pension_fund_amount'] ?? 0)));
        $detailRow('IVA %', format_amount_it((float) ($record['vat_percent'] ?? 0)));
        $detailRow('Importo IVA', money((float) ($record['vat_amount'] ?? 0)));
        $detailRow('Totale fattura', money((float) ($record['total_amount'] ?? 0)));
        $detailRow('Ritenuta %', format_amount_it((float) ($record['withholding_percent'] ?? 0)));
        $detailRow('Importo ritenuta', money((float) ($record['withholding_amount'] ?? 0)));
        $detailRow('Netto', money((float) ($record['net_amount'] ?? 0)));
        $detailRow('Dare', money((float) ($record['debit_amount'] ?? 0)));
        $detailRow('Avere', money((float) ($record['credit_amount'] ?? 0)));
        $detailRow('Saldo', money((float) ($record['balance'] ?? ((float) ($record['debit_amount'] ?? 0) - (float) ($record['credit_amount'] ?? 0)))));
        if (trim((string) ($record['paid_on'] ?? '')) !== '') {
            $detailRow('Data pagamento', $fmtDate((string) $record['paid_on']));
        }
        if (($record['collection_days'] ?? null) !== null && $record['collection_days'] !== '') {
            $detailRow('Giorni incasso', (string) (int) $record['collection_days']);
        }
        $detailRow('Descrizione pagamento', trim((string) ($record['payment_description'] ?? '')));
        $detailRow('Stato', (int) ($record['is_completed'] ?? 0) === 1 ? 'Completata' : 'Aperta');
        $detailRow('Visibilità', (int) ($record['hide_from_family'] ?? 0) === 1 ? 'Nascosta' : 'Condivisa con l\'azienda');
        $detailRow('Note', trim((string) ($record['notes'] ?? '')));
        $detailRow('Autore', trim((string) ($record['owner_name'] ?? '')));
      ?>
    </dl>
  <?php elseif ($kind === 'transaction'): ?>
    <dl class="report-details">
      <?php
        $type = (string) ($record['type'] ?? '');
        $cashOut = (int) ($record['to_cash'] ?? 0) === 1;
        $detailRow('Data', $fmtDate((string) ($record['occurred_on'] ?? '')));
        $detailRow('Tipo', movement_label($type));
        $detailRow('Importo', movement_amount_prefix($type, $cashOut) . money((float) ($record['amount'] ?? 0)));
        $detailRow('Conto', trim(movement_place($record)));
        if ($type === 'transfer') {
            $destBits = [];
            $destOwner = trim((string) ($record['transfer_owner_name'] ?? ''));
            $destAccount = trim((string) ($record['transfer_account_name'] ?? ''));
            if ($destOwner !== '') {
                $destBits[] = $destOwner;
            }
            if ($destAccount !== '') {
                $destBits[] = $destAccount;
            }
            $detailRow('Destinazione', implode(' · ', $destBits));
        }
        $detailRow('Categoria', trim((string) ($record['category_name'] ?? '')));
        $detailRow('Pagamento', payment_method_label((string) ($record['payment_method'] ?? '')));
        $detailRow('Descrizione', trim((string) ($record['description'] ?? '')));
        $detailRow('Autore', trim((string) ($record['owner_name'] ?? '')));
      ?>
    </dl>
  <?php elseif ($kind === 'report'): ?>
    <p class="muted">
      <?= e($fmtDate((string) ($record['report_date'] ?? ''))) ?>
      <?php
        $duration = \App\Models\WorkReport::formatDuration((int) ($record['duration_minutes'] ?? 0));
        if ($duration !== ''):
      ?> · <?= e($duration) ?><?php endif; ?>
      <?php if ((int) ($record['user_id'] ?? 0) !== $currentUserId && trim((string) ($record['owner_name'] ?? '')) !== ''): ?>
        · <?= e((string) $record['owner_name']) ?>
      <?php elseif ((int) ($record['shared_with_family'] ?? 0) === 1): ?>
        · Condiviso con l'azienda
      <?php endif; ?>
    </p>
    <dl class="report-details">
      <?php
        $detailRow('Commessa', trim((string) ($record['job_number'] ?? '')));
        $detailRow('Cliente', trim((string) ($record['client_name'] ?? '')));
        $detailRow('Responsabile', trim((string) ($record['supervisor_name'] ?? '')));
        $detailRow('Meteo', trim((string) ($record['weather'] ?? '')));
        if (trim((string) ($record['site_description'] ?? '')) !== '') {
            $detailRow('Cantiere', nl2br(e((string) $record['site_description'])), true);
        }
        if (trim((string) ($record['work_description'] ?? '')) !== '') {
            $detailRow('Lavori eseguiti', nl2br(e((string) $record['work_description'])), true);
        }
        if (trim((string) ($record['notes'] ?? '')) !== '') {
            $detailRow('Note', nl2br(e((string) $record['notes'])), true);
        }
      ?>
    </dl>
    <?php
      $personnel = is_array($lines['personnel'] ?? null) ? $lines['personnel'] : [];
      $equipment = is_array($lines['equipment'] ?? null) ? $lines['equipment'] : [];
      $materials = is_array($lines['materials'] ?? null) ? $lines['materials'] : [];
      $subcontractors = is_array($lines['subcontractors'] ?? null) ? $lines['subcontractors'] : [];
    ?>
    <?php if ($personnel !== []): ?>
      <div class="report-section">
        <h3>Personale presente</h3>
        <table class="table">
          <thead><tr><th>Qualifica</th><th class="num">N°</th><th class="num">Ore</th></tr></thead>
          <tbody>
            <?php foreach ($personnel as $row): ?>
              <tr>
                <td><?= e((string) ($row['role'] ?? '')) ?></td>
                <td class="num"><?= e((string) ($row['count'] ?? '')) ?></td>
                <td class="num"><?= e((string) ($row['hours'] ?? '')) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
    <?php if ($equipment !== []): ?>
      <div class="report-section">
        <h3>Mezzi d'opera</h3>
        <table class="table">
          <thead><tr><th>Mezzo</th><th class="num">N°</th><th class="num">Ore</th></tr></thead>
          <tbody>
            <?php foreach ($equipment as $row): ?>
              <tr>
                <td><?= e((string) ($row['label'] ?? '')) ?></td>
                <td class="num"><?= e((string) ($row['count'] ?? '')) ?></td>
                <td class="num"><?= e((string) ($row['hours'] ?? '')) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
    <?php if ($materials !== []): ?>
      <div class="report-section">
        <h3>Materiali</h3>
        <table class="table">
          <thead>
            <tr>
              <th>N° bolla</th><th>Descrizione</th><th>U.M.</th><th>Quantità</th><th>Provenienza</th><th>A mezzo</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($materials as $row): ?>
              <tr>
                <td><?= e((string) ($row['delivery_note'] ?? '')) ?></td>
                <td><?= e((string) ($row['description'] ?? '')) ?></td>
                <td><?= e((string) ($row['unit'] ?? '')) ?></td>
                <td><?= e((string) ($row['quantity'] ?? '')) ?></td>
                <td><?= e((string) ($row['origin'] ?? '')) ?></td>
                <td><?= e((string) ($row['via'] ?? '')) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
    <?php if ($subcontractors !== []): ?>
      <div class="report-section">
        <h3>Subappalti</h3>
        <table class="table">
          <thead><tr><th>Descrizione</th><th class="num">N°</th><th class="num">Ore</th></tr></thead>
          <tbody>
            <?php foreach ($subcontractors as $row): ?>
              <tr>
                <td><?= e((string) ($row['label'] ?? '')) ?></td>
                <td class="num"><?= e((string) ($row['count'] ?? '')) ?></td>
                <td class="num"><?= e((string) ($row['hours'] ?? '')) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  <?php elseif ($kind === 'invoice'): ?>
    <?php
      $docKind = (string) ($record['kind'] ?? 'invoice');
      $currency = (string) ($record['currency'] ?? 'EUR');
      $invoiceLines = $lines;
      $isInvoiceDoc = $docKind === 'invoice' || $docKind === '';
      $calc = $isInvoiceDoc
          ? \App\Services\InvoiceCalculator::compute($record + ['kind' => 'invoice', 'lines_json' => $record['lines_json'] ?? \App\Models\CommercialDoc::encodeLines($invoiceLines)])
          : null;
      $totals = $calc === null ? \App\Models\CommercialDoc::totals($invoiceLines) : null;
      $printLines = $calc !== null ? $calc['lines'] : $invoiceLines;
      $statuses = ['bozza' => 'Bozza', 'inviato' => 'Inviato', 'confermato' => 'Confermato', 'pagato' => 'Pagato', 'annullato' => 'Annullato', 'emessa' => 'Emessa', 'sdi_scartata' => 'Scartata SDI'];
      $statusLabel = $statuses[(string) ($record['status'] ?? '')] ?? (string) ($record['status'] ?? '');
      $typeLabel = \App\Models\CommercialDoc::invoiceTypeLabel($record + ['kind' => $docKind !== '' ? $docKind : 'invoice']);
      $address = trim((string) ($record['customer_address'] ?? ''));
      $payMethod = \App\Models\CommercialDoc::normalizePaymentMethod((string) ($record['payment_method'] ?? ''));
      $payLabel = \App\Models\CommercialDoc::PAYMENT_METHODS[$payMethod] ?? $payMethod;
      $installments = \App\Models\CommercialDoc::decodeInstallments($record['payment_installments_json'] ?? '[]');
      $detailUrl = trim((string) ($detailUrl ?? ''));
    ?>
    <p class="muted">
      <?= e($fmtDate((string) ($record['doc_date'] ?? ''))) ?>
      <?php if ($typeLabel !== ''): ?> · <?= e($typeLabel) ?><?php endif; ?>
      <?php if ($statusLabel !== ''): ?> · <?= e($statusLabel) ?><?php endif; ?>
    </p>
    <dl class="report-details">
      <?php
        $detailRow('Cliente', trim((string) ($record['customer_name'] ?? '')));
        $detailRow('P. IVA', trim((string) ($record['customer_vat'] ?? '')));
        $detailRow('Codice fiscale', trim((string) ($record['customer_tax_code'] ?? '')));
        $detailRow('Indirizzo', $address);
        $detailRow('Codice destinatario', trim((string) ($record['recipient_code'] ?? '')));
        $detailRow('PEC', trim((string) ($record['pec'] ?? '')));
        if ($calc !== null) {
            $detailRow('Imponibile', money((float) $calc['net'], $currency));
            $detailRow('IVA', money((float) $calc['vat'], $currency));
            if ((float) $calc['pension_fund_amount'] > 0) {
                $detailRow('Cassa previdenziale', money((float) $calc['pension_fund_amount'], $currency));
            }
            if ((float) $calc['withholding_amount'] > 0) {
                $detailRow('Ritenuta', money((float) $calc['withholding_amount'], $currency));
            }
            if ((float) $calc['stamp_amount'] > 0) {
                $detailRow('Bollo', money((float) $calc['stamp_amount'], $currency));
            }
            $detailRow('Totale documento', money((float) $calc['document_total'], $currency));
            $detailRow('Netto a pagare', money((float) $calc['amount_due'], $currency));
        } elseif (is_array($totals)) {
            $detailRow('Totale', money((float) $totals['net'], $currency));
            $detailRow('IVA', money((float) $totals['vat'], $currency));
            $detailRow('Totale ivato', money((float) $totals['gross'], $currency));
        }
        $detailRow('Pagamento', $payMethod !== '' ? $payLabel : '');
        $detailRow('Scadenza', trim((string) ($record['payment_due_on'] ?? '')) !== '' ? $fmtDate((string) $record['payment_due_on']) : '');
        $detailRow('Banca', trim((string) ($record['bank_name'] ?? '')));
        $detailRow('IBAN', trim((string) ($record['iban'] ?? '')));
        $detailRow('Beneficiario', trim((string) ($record['beneficiary_name'] ?? '')));
        foreach ($installments as $i => $rata) {
            $rataBits = array_filter([
                trim((string) ($rata['due_on'] ?? '')) !== '' ? $fmtDate((string) $rata['due_on']) : '',
                trim((string) ($rata['amount'] ?? '')),
            ]);
            $detailRow('Rata ' . ((int) $i + 1), implode(' · ', $rataBits));
        }
        if (trim((string) ($record['notes'] ?? '')) !== '' && \App\Models\CommercialDoc::notesVisibleInPrint($record)) {
            $detailRow('Note', nl2br(e((string) $record['notes'])), true);
        }
        $detailRow('Autore', trim((string) ($record['owner_name'] ?? '')));
      ?>
    </dl>
    <?php if ($printLines !== []): ?>
      <div class="report-section">
        <h3>Righe</h3>
        <table class="table">
          <thead>
            <tr>
              <th>Descrizione</th>
              <th>U.M.</th>
              <th class="num">Q.tà</th>
              <th class="num">Prezzo</th>
              <th class="num">IVA %</th>
              <th class="num">Totale</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($printLines as $row): ?>
              <tr>
                <td><?= e((string) ($row['description'] ?? '')) ?></td>
                <td><?= e(\App\Models\CommercialDoc::normalizeUnit((string) ($row['unit'] ?? 'Pz'))) ?></td>
                <td class="num"><?= e(format_amount_it((float) ($row['qty'] ?? 0))) ?></td>
                <td class="num"><?= e(money((float) ($row['price'] ?? 0), $currency)) ?></td>
                <td class="num"><?= e(format_amount_it((float) ($row['vat_rate'] ?? $row['vat'] ?? 0))) ?></td>
                <td class="num"><?= e(money(isset($row['net']) ? (float) $row['net'] : \App\Models\CommercialDoc::lineNet($row), $currency)) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
    <?php if ($detailUrl !== ''): ?>
      <p><a href="<?= e($detailUrl) ?>">Apri scheda</a></p>
    <?php endif; ?>
  <?php endif; ?>

  <?php if ($attachments !== []): ?>
    <div class="report-section">
      <h3>Allegati</h3>
      <ul class="report-attachments">
        <?php foreach ($attachments as $file):
          $href = (string) ($file['href'] ?? $file['path'] ?? '');
        ?>
          <li>
            <?php if ($href !== ''): ?>
              <a href="<?= e($href) ?>" target="_blank" rel="noopener"><?= e((string) ($file['original_name'] ?? 'file')) ?></a>
            <?php else: ?>
              <?= e((string) ($file['original_name'] ?? 'file')) ?>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>
</article>
