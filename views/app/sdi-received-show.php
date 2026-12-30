<?php
$item = is_array($item ?? null) ? $item : [];
$parsed = \App\Services\Sdi\SdiService::parseInvoiceXml((string) ($item['xml_body'] ?? ''));
?>
<section class="card">
  <p><a href="/app/fatture/passive">← Fatture passive</a></p>
  <h2>Fattura <?= e((string) ($item['invoice_number'] ?? '')) ?></h2>
  <p>Fornitore: <strong><?= e((string) ($item['supplier_name'] ?? $parsed['supplier_name'])) ?></strong></p>
  <p>P. IVA: <?= e((string) ($item['supplier_vat'] ?? '')) ?></p>
  <p>Data: <?= e((string) ($item['invoice_date'] ?? '')) ?></p>
  <p>Totale: <?= e((string) ($item['total_amount'] ?? '')) ?></p>
  <p>Scadenza pagamento: <?= e((string) ($parsed['due'] ?? '')) ?></p>
  <?php if (!empty($item['deadline_id'])): ?>
    <p><a href="/app/scadenze/<?= (int) $item['deadline_id'] ?>">Scadenza di pagamento</a></p>
  <?php endif; ?>
  <p><a class="btn btn-ghost" href="/app/fatture/passive/<?= (int) ($item['id'] ?? 0) ?>/xml">Scarica XML</a></p>
</section>
