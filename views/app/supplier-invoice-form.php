<?php
$item = is_array($item ?? null) ? $item : null;
$contacts = is_array($contacts ?? null) ? $contacts : [];
$categories = is_array($categories ?? null) ? $categories : [];
$jobs = is_array($jobs ?? null) ? $jobs : [];
$editing = $item !== null;
$lines = $editing && is_array($item['lines'] ?? null) ? $item['lines'] : [];
while (count($lines) < 6) {
    $lines[] = ['description' => '', 'qty' => '1', 'price' => '', 'vat' => '22', 'natura' => '', 'category_id' => 0, 'job_id' => 0];
}
$action = $editing ? '/app/fatture-fornitori/' . (int) $item['id'] : '/app/fatture-fornitori';
?>
<section class="card">
  <p><a href="/app/fatture-fornitori">← Fatture fornitori</a></p>
  <h2><?= $editing ? 'Modifica fattura' : 'Nuova fattura' ?></h2>
  <form class="form" method="post" action="<?= e($action) ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <div class="field">
      <label for="ff-contact">Fornitore in rubrica</label>
      <select id="ff-contact" name="contact_id">
        <option value="0">Crea al volo</option>
        <?php foreach ($contacts as $contact): ?>
          <?php $label = (string) ($contact['display_as'] ?: $contact['company'] ?: trim(($contact['first_name'] ?? '') . ' ' . ($contact['last_name'] ?? ''))); ?>
          <option value="<?= (int) $contact['id'] ?>" <?= (int) ($item['contact_id'] ?? 0) === (int) $contact['id'] ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="commercial-pair">
      <div class="field"><label>Nuovo fornitore</label><input name="new_supplier_name" value="<?= e((string) ($item['supplier_name'] ?? '')) ?>"></div>
      <div class="field"><label>Partita IVA</label><input name="new_supplier_vat" value="<?= e((string) ($item['supplier_vat'] ?? '')) ?>"></div>
    </div>
    <div class="commercial-pair">
      <div class="field">
        <label>Tipo documento</label>
        <select name="document_type">
          <option value="TD01" <?= (($item['document_type'] ?? 'TD01') !== 'TD04') ? 'selected' : '' ?>>Fattura</option>
          <option value="TD04" <?= (($item['document_type'] ?? '') === 'TD04') ? 'selected' : '' ?>>Nota di credito</option>
        </select>
      </div>
      <div class="field"><label>Numero</label><input name="invoice_number" required value="<?= e((string) ($item['invoice_number'] ?? '')) ?>"></div>
      <div class="field"><label>Data</label><input type="date" name="invoice_date" required value="<?= e((string) ($item['invoice_date'] ?? date('Y-m-d'))) ?>"></div>
    </div>
    <div class="field">
      <label>Inserimento</label>
      <select name="entry_mode">
        <option value="lines">Righe</option>
        <option value="rates">Solo totali per aliquota</option>
      </select>
    </div>
    <h3>Righe</h3>
    <?php foreach ($lines as $i => $line): ?>
      <div class="supplier-line-row">
        <div class="field"><label>Descrizione</label><input name="line[<?= (int) $i ?>][description]" value="<?= e((string) ($line['description'] ?? '')) ?>"></div>
        <div class="field"><label>Quantità</label><input name="line[<?= (int) $i ?>][qty]" value="<?= e((string) ($line['qty'] ?? '1')) ?>"></div>
        <div class="field"><label>Prezzo</label><input name="line[<?= (int) $i ?>][price]" value="<?= e((string) ($line['price'] ?? '')) ?>"></div>
        <div class="field"><label>IVA %</label><input name="line[<?= (int) $i ?>][vat]" value="<?= e((string) ($line['vat'] ?? '22')) ?>"></div>
        <div class="field"><label>Natura</label><input name="line[<?= (int) $i ?>][natura]" value="<?= e((string) ($line['natura'] ?? '')) ?>"></div>
      </div>
    <?php endforeach; ?>
    <h3>Totali per aliquota</h3>
    <?php for ($i = 0; $i < 4; $i++): ?>
      <div class="supplier-line-row">
        <div class="field"><label>Imponibile</label><input name="rate[<?= $i ?>][taxable]"></div>
        <div class="field"><label>IVA %</label><input name="rate[<?= $i ?>][vat]" value="22"></div>
        <div class="field"><label>Natura</label><input name="rate[<?= $i ?>][natura]"></div>
      </div>
    <?php endfor; ?>
    <h3>Scadenze</h3>
    <?php
      $dues = $editing && is_array($item['installments'] ?? null) && $item['installments'] !== [] ? $item['installments'] : [['due_on' => '', 'amount' => '']];
      while (count($dues) < 3) {
          $dues[] = ['due_on' => '', 'amount' => ''];
      }
    ?>
    <?php foreach ($dues as $i => $due): ?>
      <div class="commercial-pair">
        <div class="field"><label>Scadenza</label><input type="date" name="due[<?= (int) $i ?>][due_on]" value="<?= e((string) ($due['due_on'] ?? '')) ?>"></div>
        <div class="field"><label>Importo</label><input name="due[<?= (int) $i ?>][amount]" value="<?= e((string) ($due['amount'] ?? '')) ?>"></div>
      </div>
    <?php endforeach; ?>
    <div class="field"><label>Metodo di pagamento</label><input name="payment_method" value="<?= e((string) ($item['payment_method'] ?? '')) ?>"></div>
    <div class="field"><label>Note</label><textarea name="notes" rows="3"><?= e((string) ($item['notes'] ?? '')) ?></textarea></div>
    <div class="field">
      <label>Categoria di spesa</label>
      <select name="category_id">
        <option value="0">Nessuna</option>
        <?php foreach ($categories as $category): ?>
          <?php if ((string) ($category['type'] ?? '') !== 'expense' && (string) ($category['type'] ?? '') !== '') { continue; } ?>
          <option value="<?= (int) $category['id'] ?>" <?= (int) ($item['category_id'] ?? 0) === (int) $category['id'] ? 'selected' : '' ?>><?= e((string) $category['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php
      $jobOptions = $jobs;
      $jobSelected = (int) ($item['job_id'] ?? 0);
      require __DIR__ . '/../partials/job-select.php';
    ?>
    <div class="field"><label>Allegato PDF o foto</label><input type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/*"></div>
    <button class="btn btn-primary" type="submit"><?= $editing ? 'Salva' : 'Crea fattura' ?></button>
  </form>
</section>
