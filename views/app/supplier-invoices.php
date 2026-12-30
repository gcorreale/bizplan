<?php
$items = is_array($items ?? null) ? $items : [];
$filters = is_array($filters ?? null) ? $filters : [];
$contacts = is_array($contacts ?? null) ? $contacts : [];
$canEdit = !empty($canEdit);
$origins = \App\Services\SupplierInvoiceArchive::ORIGINS;
$statuses = \App\Services\SupplierInvoiceArchive::STATUSES;
?>
<div class="page-action page-action-mobile-sticky">
  <?php if ($canEdit): ?>
    <a class="btn btn-accent" href="/app/fatture-fornitori/importa">Importa XML</a>
    <a class="btn btn-primary" href="/app/fatture-fornitori/nuova">Nuova fattura</a>
  <?php endif; ?>
  <a class="btn btn-ghost" href="/app/fatture-fornitori/csv<?= $filters !== [] ? '?' . e(http_build_query(array_filter($filters))) : '' ?>">Esporta CSV</a>
  <a class="btn btn-ghost" href="/app/fatture/scadenzario">Scadenzario</a>
</div>
<section class="card">
  <form class="filters" method="get" action="/app/fatture-fornitori">
    <div class="deadline-search-row">
      <div class="field">
        <label for="ff-fornitore">Fornitore</label>
        <select id="ff-fornitore" name="fornitore">
          <option value="0">Tutti</option>
          <?php foreach ($contacts as $contact): ?>
            <?php $label = (string) ($contact['display_as'] ?: $contact['company'] ?: trim(($contact['first_name'] ?? '') . ' ' . ($contact['last_name'] ?? ''))); ?>
            <option value="<?= (int) $contact['id'] ?>" <?= (int) ($filters['fornitore'] ?? 0) === (int) $contact['id'] ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="ff-dal">Dal</label>
        <input id="ff-dal" type="date" name="dal" value="<?= e((string) ($filters['dal'] ?? '')) ?>">
      </div>
      <div class="field">
        <label for="ff-al">Al</label>
        <input id="ff-al" type="date" name="al" value="<?= e((string) ($filters['al'] ?? '')) ?>">
      </div>
      <div class="field">
        <label for="ff-stato">Stato</label>
        <select id="ff-stato" name="stato">
          <option value="">Tutti</option>
          <?php foreach ($statuses as $value => $label): ?>
            <option value="<?= e($value) ?>" <?= (string) ($filters['stato'] ?? '') === $value ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="ff-origine">Origine</label>
        <select id="ff-origine" name="origine">
          <option value="">Tutte</option>
          <?php foreach ($origins as $value => $label): ?>
            <option value="<?= e($value) ?>" <?= (string) ($filters['origine'] ?? '') === $value ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <button class="btn btn-primary" type="submit">Filtra</button>
  </form>
</section>
<section class="card">
  <h2>Fatture fornitori</h2>
  <?php if ($items === []): ?>
    <p class="muted">Nessuna fattura fornitore. Importa un XML oppure inseriscila a mano. Funziona anche con OpenAPI spento.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Data</th><th>Fornitore</th><th>Numero</th><th>Tipo</th><th>Origine</th><th>Totale</th><th>Stato</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($items as $item): ?>
          <tr>
            <td><?= e((string) ($item['invoice_date'] ?? '')) ?></td>
            <td><?= e((string) ($item['supplier_name'] ?? '')) ?></td>
            <td><?= e((string) ($item['invoice_number'] ?? '')) ?></td>
            <td><?= e((string) ($item['document_type'] ?? 'TD01')) ?></td>
            <td><?= e($origins[(string) ($item['origin'] ?? '')] ?? (string) ($item['origin'] ?? '')) ?></td>
            <td><?= e((string) ($item['total_amount'] ?? '')) ?></td>
            <td><?= e($statuses[(string) ($item['payment_status'] ?? '')] ?? (string) ($item['payment_status'] ?? '')) ?></td>
            <td>
              <a href="/app/fatture-fornitori/<?= (int) $item['id'] ?>">Apri</a>
              <?php if ((int) ($item['duplicate_of_id'] ?? 0) > 0): ?>
                · <a href="/app/fatture-fornitori/<?= (int) $item['id'] ?>">Unisci</a>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
