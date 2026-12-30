<?php
$item = is_array($item ?? null) ? $item : [];
$duplicate = is_array($duplicate ?? null) ? $duplicate : null;
$payments = is_array($payments ?? null) ? $payments : [];
$accounts = is_array($accounts ?? null) ? $accounts : [];
$categories = is_array($categories ?? null) ? $categories : [];
$jobs = is_array($jobs ?? null) ? $jobs : [];
$products = is_array($products ?? null) ? $products : [];
$canEdit = !empty($canEdit);
$canPay = !empty($canPay);
$origins = \App\Services\SupplierInvoiceArchive::ORIGINS;
$statuses = \App\Services\SupplierInvoiceArchive::STATUSES;
$fiscalLocked = (string) ($item['origin'] ?? '') !== 'manuale';
$paid = (string) ($item['paid_amount'] ?? '0.00');
$canEditManual = $canEdit && !$fiscalLocked && \App\Services\DecimalMoney::cmp($paid, '0', 2) <= 0;
?>
<section class="card">
  <p><a href="/app/fatture-fornitori">← Fatture fornitori</a></p>
  <h2>Fattura <?= e((string) ($item['invoice_number'] ?? '')) ?></h2>
  <p>Fornitore: <strong><?= e((string) ($item['supplier_name'] ?? '')) ?></strong>
    <?php if ((int) ($item['contact_id'] ?? 0) > 0): ?>
      · <a href="/app/rubrica/<?= (int) $item['contact_id'] ?>">Scheda fornitore</a>
    <?php endif; ?>
  </p>
  <p>P. IVA: <?= e((string) ($item['supplier_vat'] ?? '')) ?></p>
  <p>Data: <?= e((string) ($item['invoice_date'] ?? '')) ?> · Tipo: <?= e((string) ($item['document_type'] ?? '')) ?> · Origine: <?= e($origins[(string) ($item['origin'] ?? '')] ?? '') ?></p>
  <p>Imponibile <?= e((string) ($item['taxable_amount'] ?? '')) ?> · IVA <?= e((string) ($item['vat_amount'] ?? '')) ?> · Totale <?= e((string) ($item['total_amount'] ?? '')) ?></p>
  <p>Stato: <?= e($statuses[(string) ($item['payment_status'] ?? '')] ?? '') ?> · Pagato <?= e($paid) ?> · Residuo <?= e((string) ($item['remaining_amount'] ?? '')) ?></p>
  <?php if (!empty($item['recipient_mismatch'])): ?>
    <p class="alert-banner">Il destinatario del file non coincide con l’azienda.</p>
  <?php endif; ?>
  <?php if ($fiscalLocked): ?>
    <p class="muted">I dati fiscali arrivati da XML o SDI non sono modificabili.</p>
  <?php endif; ?>
  <?php if ($canEditManual): ?>
    <p><a class="btn btn-ghost" href="/app/fatture-fornitori/<?= (int) $item['id'] ?>/modifica">Modifica</a></p>
  <?php endif; ?>
  <?php if (trim((string) ($item['xml_body'] ?? '')) !== ''): ?>
    <p><a class="btn btn-ghost" href="/app/fatture-fornitori/<?= (int) $item['id'] ?>/xml">Scarica XML originale</a></p>
  <?php endif; ?>
  <?php if (trim((string) ($item['attachment_path'] ?? '')) !== ''): ?>
    <p><a class="btn btn-ghost" href="/app/fatture-fornitori/<?= (int) $item['id'] ?>/allegato">Scarica allegato</a></p>
  <?php endif; ?>
  <?php if ((int) ($item['deadline_id'] ?? 0) > 0): ?>
    <p><a href="/app/scadenze/<?= (int) $item['deadline_id'] ?>">Scadenza di pagamento</a></p>
  <?php endif; ?>
</section>
<?php if ($duplicate !== null): ?>
<section class="card">
  <h2>Unione duplicati</h2>
  <p>Questa fattura coincide con un’altra registrazione (stesso fornitore, numero, data e tipo). Unendole restano pagamenti, categorie e commesse.</p>
  <?php
    $keepId = (string) ($item['origin'] ?? '') === 'manuale' ? (int) $item['id'] : (int) $duplicate['id'];
    $incomingId = $keepId === (int) $item['id'] ? (int) $duplicate['id'] : (int) $item['id'];
    if ((string) ($duplicate['origin'] ?? '') === 'manuale') {
        $keepId = (int) $duplicate['id'];
        $incomingId = (int) $item['id'];
    }
  ?>
  <?php if ($canEdit): ?>
    <form method="post" action="/app/fatture-fornitori/<?= (int) $item['id'] ?>/unisci">
      <?= csrf_field() ?>
      <input type="hidden" name="keep_id" value="<?= $keepId ?>">
      <input type="hidden" name="incoming_id" value="<?= $incomingId ?>">
      <button class="btn btn-accent" type="submit">Unisci le fatture</button>
    </form>
  <?php endif; ?>
</section>
<?php endif; ?>
<section class="card">
  <h3>Righe</h3>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Descrizione</th><th>Q.tà</th><th>Prezzo</th><th>IVA</th><th>Natura</th><th>Imponibile</th></tr></thead>
      <tbody>
      <?php foreach (($item['lines'] ?? []) as $line): ?>
        <tr>
          <td><?= e((string) ($line['description'] ?? '')) ?></td>
          <td><?= e((string) ($line['qty'] ?? '')) ?></td>
          <td><?= e((string) ($line['price'] ?? '')) ?></td>
          <td><?= e((string) ($line['vat'] ?? '')) ?></td>
          <td><?= e((string) ($line['natura'] ?? '')) ?></td>
          <td><?= e((string) ($line['net'] ?? '')) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <h3>Riepilogo IVA</h3>
  <ul>
    <?php foreach (($item['summaries'] ?? []) as $sum): ?>
      <li>Aliquota <?= e((string) ($sum['vat'] ?? '')) ?>%<?= !empty($sum['natura']) ? ' ' . e((string) $sum['natura']) : '' ?> · imponibile <?= e((string) ($sum['taxable'] ?? '')) ?> · IVA <?= e((string) ($sum['vat_amount'] ?? '')) ?></li>
    <?php endforeach; ?>
  </ul>
  <h3>Pagamenti previsti</h3>
  <ul>
    <?php foreach (($item['installments'] ?? []) as $rata): ?>
      <li><?= e((string) ($rata['due_on'] ?? '')) ?> · <?= e((string) ($rata['amount'] ?? '')) ?></li>
    <?php endforeach; ?>
  </ul>
  <?php if (trim((string) ($item['notes'] ?? '')) !== ''): ?>
    <p>Note: <?= e((string) $item['notes']) ?></p>
  <?php endif; ?>
</section>
<?php if ($canEdit): ?>
<section class="card">
  <h3>Categoria e commessa</h3>
  <form class="form" method="post" action="/app/fatture-fornitori/<?= (int) $item['id'] ?>/collega">
    <?= csrf_field() ?>
    <div class="field">
      <label>Categoria</label>
      <select name="category_id">
        <option value="0">Nessuna</option>
        <?php foreach ($categories as $category): ?>
          <option value="<?= (int) $category['id'] ?>" <?= (int) ($item['category_id'] ?? 0) === (int) $category['id'] ? 'selected' : '' ?>><?= e((string) $category['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php $jobOptions = $jobs; $jobSelected = (int) ($item['job_id'] ?? 0); require __DIR__ . '/../partials/job-select.php'; ?>
    <?php foreach (($item['lines'] ?? []) as $i => $line): ?>
      <div class="supplier-line-row">
        <p><?= e((string) ($line['description'] ?? 'Riga')) ?></p>
        <div class="field">
          <label>Categoria riga</label>
          <select name="line[<?= (int) $i ?>][category_id]">
            <option value="0">Nessuna</option>
            <?php foreach ($categories as $category): ?>
              <option value="<?= (int) $category['id'] ?>" <?= (int) ($line['category_id'] ?? 0) === (int) $category['id'] ? 'selected' : '' ?>><?= e((string) $category['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label>Commessa riga</label>
          <select name="line[<?= (int) $i ?>][job_id]">
            <option value="0">Nessuna</option>
            <?php foreach ($jobs as $opt): ?>
              <option value="<?= (int) $opt['id'] ?>" <?= (int) ($line['job_id'] ?? 0) === (int) $opt['id'] ? 'selected' : '' ?>><?= e((string) $opt['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <?php if ($products !== []): ?>
          <div class="field">
            <label>Prodotto</label>
            <select name="line[<?= (int) $i ?>][product_id]">
              <option value="0">Nessuno</option>
              <?php foreach ($products as $product): ?>
                <option value="<?= (int) $product['id'] ?>" <?= (int) ($line['product_id'] ?? 0) === (int) $product['id'] ? 'selected' : '' ?>><?= e((string) $product['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
    <button class="btn btn-primary" type="submit">Salva collegamenti</button>
  </form>
  <?php if ($products !== [] && (int) ($item['warehouse_loaded'] ?? 0) !== 1): ?>
    <form method="post" action="/app/fatture-fornitori/<?= (int) $item['id'] ?>/magazzino">
      <?= csrf_field() ?>
      <?php foreach (($item['lines'] ?? []) as $i => $line): ?>
        <input type="hidden" name="line[<?= (int) $i ?>][product_id]" value="<?= (int) ($line['product_id'] ?? 0) ?>">
      <?php endforeach; ?>
      <button class="btn btn-ghost" type="submit">Carica a magazzino</button>
    </form>
  <?php elseif ((int) ($item['warehouse_loaded'] ?? 0) === 1): ?>
    <p class="muted">Carico a magazzino già registrato.</p>
  <?php endif; ?>
</section>
<?php endif; ?>
<section class="card">
  <h3>Pagamenti</h3>
  <?php if ($payments === []): ?>
    <p class="muted">Nessun pagamento registrato.</p>
  <?php else: ?>
    <ul>
      <?php foreach ($payments as $pay): ?>
        <li><?= e((string) ($pay['paid_on'] ?? '')) ?> · <?= e((string) ($pay['amount'] ?? '')) ?></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
  <?php if ($canPay && (string) ($item['document_type'] ?? '') !== 'TD04' && \App\Services\DecimalMoney::cmp((string) ($item['remaining_amount'] ?? '0'), '0', 2) > 0 && $accounts !== []): ?>
    <form class="form" method="post" action="/app/fatture-fornitori/<?= (int) $item['id'] ?>/pagamento">
      <?= csrf_field() ?>
      <div class="field">
        <label>Conto</label>
        <select name="account_id" required>
          <?php foreach ($accounts as $account): ?>
            <option value="<?= (int) $account['id'] ?>"><?= e((string) $account['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label>Importo</label><input name="amount" inputmode="decimal" required value="<?= e((string) ($item['remaining_amount'] ?? '')) ?>"></div>
      <div class="field"><label>Data</label><input type="date" name="paid_on" value="<?= e(date('Y-m-d')) ?>"></div>
      <div class="field"><label>Note</label><input name="notes"></div>
      <div class="field"><label>Collega un’uscita già registrata (id movimento, facoltativo)</label><input name="existing_transaction_id" inputmode="numeric"></div>
      <button class="btn btn-accent" type="submit">Registra pagamento</button>
    </form>
  <?php endif; ?>
</section>
