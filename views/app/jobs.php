<?php
$items = is_array($items ?? null) ? $items : [];
$q = (string) ($q ?? '');
$statusFilter = (string) ($statusFilter ?? '');
$canEdit = !empty($canEdit);
?>
<div class="page-action">
  <?php if ($canEdit): ?>
    <a class="btn btn-accent" href="/app/commesse/nuova"><?= icon('plus', 'btn-icon') ?> Nuova commessa</a>
  <?php endif; ?>
</div>
<section class="card">
  <div class="section-head">
    <div>
      <p class="eyebrow">Cantiere</p>
      <h2>Commesse</h2>
      <p class="muted">Cliente, indirizzo, stato, date e responsabile. Dalla scheda colleghi documenti, rapportini, eventi, spese e costi.</p>
    </div>
  </div>
  <form class="filters" method="get" action="/app/commesse">
    <div class="field"><label>Cerca</label><input name="q" value="<?= e($q) ?>"></div>
    <div class="field">
      <label>Stato</label>
      <select name="stato">
        <option value="">Tutti</option>
        <?php foreach (\App\Models\Job::STATUSES as $value => $label): ?>
          <option value="<?= e($value) ?>" <?= $statusFilter === $value ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button class="btn btn-primary" type="submit">Filtra</button>
  </form>
  <?php if ($items === []): ?>
    <p class="muted">Nessuna commessa.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr><th>Cliente</th><th>Cantiere</th><th>Stato</th><th>Date</th><th>Responsabile</th><th></th></tr>
        </thead>
        <tbody>
          <?php foreach ($items as $row): ?>
            <tr>
              <td><?= e((string) ($row['customer_name'] ?? '')) ?></td>
              <td><?= e((string) ($row['site_address'] ?? '')) ?></td>
              <td><?= e(\App\Models\Job::STATUSES[(string) ($row['status'] ?? '')] ?? (string) ($row['status'] ?? '')) ?></td>
              <td><?= e(trim((string) ($row['starts_on'] ?? '') . ' – ' . (string) ($row['ends_on'] ?? ''), ' –')) ?></td>
              <td><?= e((string) ($row['responsible_name'] ?? '')) ?></td>
              <td><a href="/app/commesse/<?= (int) $row['id'] ?>">Apri</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
