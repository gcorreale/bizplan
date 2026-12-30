<?php $items = is_array($items ?? null) ? $items : []; ?>
<section class="card">
  <p><a href="/app/fatture">← Fatture</a> · <a href="/app/fatture/sdi">Impostazioni SDI</a></p>
  <h2>Fatture passive</h2>
  <?php if ($items === []): ?>
    <p class="muted">Nessuna fattura ricevuta.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Data</th><th>Fornitore</th><th>Numero</th><th>Totale</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($items as $item): ?>
          <tr>
            <td><?= e((string) ($item['invoice_date'] ?? '')) ?></td>
            <td><?= e((string) ($item['supplier_name'] ?? '')) ?></td>
            <td><?= e((string) ($item['invoice_number'] ?? '')) ?></td>
            <td><?= e((string) ($item['total_amount'] ?? '')) ?></td>
            <td><a href="/app/fatture/passive/<?= (int) $item['id'] ?>">Apri</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
