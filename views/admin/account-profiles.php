<?php
$profiles = is_array($profiles ?? null) ? $profiles : [];
?>
<section class="card">
  <div class="section-head">
    <h2>Profili account</h2>
    <a class="btn btn-primary" href="/admin/profili/nuovo">Nuovo profilo</a>
  </div>
  <p class="lede">Profili assegnabili agli utenti principali (referenti). Includono prezzo mensile e soglia spazio file, utili per monetizzare i piani.</p>

  <table class="table">
    <thead>
      <tr>
        <th>Nome</th>
        <th>Prezzo / mese</th>
        <th>Spazio file</th>
        <th>Stato</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      <?php if ($profiles === []): ?>
        <tr><td colspan="5" class="muted">Nessun profilo ancora. Creane uno per iniziare.</td></tr>
      <?php endif; ?>
      <?php foreach ($profiles as $profile): ?>
        <tr>
          <td>
            <strong><?= e((string) $profile['name']) ?></strong>
            <?php if (trim((string) ($profile['description'] ?? '')) !== ''): ?>
              <div class="muted"><?= e(mb_substr((string) $profile['description'], 0, 120)) ?></div>
            <?php endif; ?>
          </td>
          <td>€ <?= e(number_format((float) ($profile['monthly_price'] ?? 0), 2, ',', '.')) ?></td>
          <td><?= e(\App\Services\StorageQuota::formatBytes((int) ($profile['storage_quota_bytes'] ?? 0))) ?></td>
          <td><?= (int) ($profile['is_active'] ?? 0) === 1 ? 'attivo' : 'disattivo' ?></td>
          <td class="row-actions">
            <a class="btn btn-ghost btn-sm" href="/admin/profili/<?= (int) $profile['id'] ?>">Modifica</a>
            <form method="post" action="/admin/profili/<?= (int) $profile['id'] ?>/elimina" data-confirm="Eliminare questo profilo?">
              <?= csrf_field() ?>
              <button class="btn btn-ghost btn-sm" type="submit">Elimina</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>
