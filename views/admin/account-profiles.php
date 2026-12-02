<?php
$profiles = is_array($profiles ?? null) ? $profiles : [];
?>
<section class="card">
  <div class="section-head">
    <h2>Piani commerciali</h2>
    <a class="btn btn-primary" href="/admin/profili/nuovo">Nuovo piano</a>
  </div>
  <p class="lede">Piani a pagamento con limiti utenti, moduli e AI. Si assegnano agli <strong>utenti principali</strong>. La pagina pubblica è <a href="/prezzi" target="_blank" rel="noopener">/prezzi</a>.</p>

  <table class="table">
    <thead>
      <tr>
        <th>Nome</th>
        <th>Prezzo</th>
        <th>Limiti</th>
        <th>Assegnati</th>
        <th>Stato</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      <?php if ($profiles === []): ?>
        <tr><td colspan="6" class="muted">Nessun piano ancora. Creane uno per iniziare.</td></tr>
      <?php endif; ?>
      <?php foreach ($profiles as $profile): ?>
        <?php
          $active = (int) ($profile['is_active'] ?? 0) === 1;
          $maxUsers = (int) ($profile['max_users'] ?? 0);
          $ai = (int) ($profile['ai_daily_limit'] ?? 0);
        ?>
        <tr>
          <td>
            <strong><?= e((string) $profile['name']) ?></strong>
            <?php if (trim((string) ($profile['badge'] ?? '')) !== ''): ?>
              <span class="admin-user-badge is-sub"><?= e((string) $profile['badge']) ?></span>
            <?php endif; ?>
            <?php if ((int) ($profile['is_trial_default'] ?? 0) === 1): ?>
              <span class="admin-user-chip">Prova default</span>
            <?php endif; ?>
            <?php if (trim((string) ($profile['description'] ?? '')) !== ''): ?>
              <div class="muted"><?= e(mb_substr((string) $profile['description'], 0, 120)) ?></div>
            <?php endif; ?>
          </td>
          <td>
            € <?= e(number_format((float) ($profile['monthly_price'] ?? 0), 2, ',', '.')) ?>/mese
            <?php if ((float) ($profile['annual_price'] ?? 0) > 0): ?>
              <div class="muted">€ <?= e(number_format((float) $profile['annual_price'], 2, ',', '.')) ?>/anno</div>
            <?php endif; ?>
          </td>
          <td>
            <?= e(\App\Services\StorageQuota::formatBytes((int) ($profile['storage_quota_bytes'] ?? 0))) ?>
            · <?= $maxUsers > 0 ? ($maxUsers . ' utent' . ($maxUsers === 1 ? 'e' : 'i')) : 'utenti illimitati' ?>
            <?php if ($ai > 0): ?>
              <div class="muted">AI <?= $ai ?>/giorno</div>
            <?php endif; ?>
          </td>
          <td><?= (int) ($profile['assigned_count'] ?? 0) ?></td>
          <td>
            <?= $active ? 'attivo' : 'disattivo' ?>
            <?php if ((int) ($profile['is_public'] ?? 0) === 1): ?>
              <div class="muted">pubblico</div>
            <?php endif; ?>
          </td>
          <td class="row-actions">
            <a class="btn btn-ghost btn-sm" href="/admin/profili/<?= (int) $profile['id'] ?>">Modifica</a>
            <form method="post" action="/admin/profili/<?= (int) $profile['id'] ?>/stato">
              <?= csrf_field() ?>
              <button class="btn btn-ghost btn-sm" type="submit"><?= $active ? 'Disattiva' : 'Attiva' ?></button>
            </form>
            <form method="post" action="/admin/profili/<?= (int) $profile['id'] ?>/elimina" data-confirm="Eliminare questo piano commerciale?">
              <?= csrf_field() ?>
              <button class="btn btn-ghost btn-sm" type="submit">Elimina</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>
