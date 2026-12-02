<?php
$filters = $filters ?? ['q' => '', 'stato' => 'tutti', 'twofa' => 'tutti', 'blocco' => 'tutti', 'tipo' => 'tutti', 'per_page' => 25];
$page = (int) ($page ?? 1);
$totalPages = (int) ($totalPages ?? 1);
$totalRows = (int) ($totalRows ?? count($users ?? []));
$perPage = (int) ($filters['per_page'] ?? 25);
$queryBase = static function (array $overrides = []) use ($filters, $page, $perPage): string {
    $params = array_filter([
        'q' => $overrides['q'] ?? ($filters['q'] !== '' ? $filters['q'] : null),
        'stato' => (($overrides['stato'] ?? $filters['stato']) !== 'tutti') ? ($overrides['stato'] ?? $filters['stato']) : null,
        'twofa' => (($overrides['twofa'] ?? $filters['twofa']) !== 'tutti') ? ($overrides['twofa'] ?? $filters['twofa']) : null,
        'blocco' => (($overrides['blocco'] ?? $filters['blocco']) !== 'tutti') ? ($overrides['blocco'] ?? $filters['blocco']) : null,
        'tipo' => (($overrides['tipo'] ?? ($filters['tipo'] ?? 'tutti')) !== 'tutti') ? ($overrides['tipo'] ?? $filters['tipo']) : null,
        'per_page' => ((int) ($overrides['per_page'] ?? $perPage) !== 25) ? (string) ($overrides['per_page'] ?? $perPage) : null,
        'page' => ((int) ($overrides['page'] ?? $page) > 1) ? (string) ($overrides['page'] ?? $page) : null,
    ], static fn ($v) => $v !== null && $v !== '');

    return '/admin/utenti' . ($params !== [] ? ('?' . http_build_query($params)) : '');
};
?>
<section class="card">
  <div class="section-head">
    <h2>Utenti</h2>
    <div class="row-actions">
      <a class="btn btn-ghost" href="/admin/profili">Profili account</a>
      <a class="btn btn-primary" href="/admin/utenti/nuovo">Nuovo utente</a>
    </div>
  </div>
  <p class="muted" style="margin-top:0">Gli <strong>utenti principali</strong> sono i referenti azienda. Gli altri risultano <strong>sotto</strong> il loro utente principale. Disattivando un principale si disattivano anche le utenze sotto di lui (e viceversa in riattivazione).</p>

  <form class="form filters-bar" method="get" action="/admin/utenti" style="margin-bottom:16px">
    <div class="grid-2" style="gap:12px">
      <div class="field" style="margin:0">
        <label for="user-q">Cerca</label>
        <input id="user-q" name="q" value="<?= e((string) $filters['q']) ?>" placeholder="Nome, email o username" autocomplete="off">
      </div>
      <div class="field" style="margin:0">
        <label for="user-tipo">Tipo</label>
        <select id="user-tipo" name="tipo">
          <option value="tutti" <?= ($filters['tipo'] ?? 'tutti') === 'tutti' ? 'selected' : '' ?>>Tutti</option>
          <option value="principali" <?= ($filters['tipo'] ?? '') === 'principali' ? 'selected' : '' ?>>Solo principali</option>
          <option value="sotto" <?= ($filters['tipo'] ?? '') === 'sotto' ? 'selected' : '' ?>>Solo sotto utente</option>
        </select>
      </div>
      <div class="field" style="margin:0">
        <label for="user-stato">Stato</label>
        <select id="user-stato" name="stato">
          <option value="tutti" <?= $filters['stato'] === 'tutti' ? 'selected' : '' ?>>Tutti</option>
          <option value="attivi" <?= $filters['stato'] === 'attivi' ? 'selected' : '' ?>>Attivi</option>
          <option value="disattivi" <?= $filters['stato'] === 'disattivi' ? 'selected' : '' ?>>Disattivati</option>
        </select>
      </div>
      <div class="field" style="margin:0">
        <label for="user-twofa">2FA</label>
        <select id="user-twofa" name="twofa">
          <option value="tutti" <?= $filters['twofa'] === 'tutti' ? 'selected' : '' ?>>Tutti</option>
          <option value="si" <?= $filters['twofa'] === 'si' ? 'selected' : '' ?>>Attiva</option>
          <option value="no" <?= $filters['twofa'] === 'no' ? 'selected' : '' ?>>Non attiva</option>
        </select>
      </div>
      <div class="field" style="margin:0">
        <label for="user-blocco">Blocco login</label>
        <select id="user-blocco" name="blocco">
          <option value="tutti" <?= $filters['blocco'] === 'tutti' ? 'selected' : '' ?>>Tutti</option>
          <option value="bloccati" <?= $filters['blocco'] === 'bloccati' ? 'selected' : '' ?>>Bloccati</option>
          <option value="liberi" <?= $filters['blocco'] === 'liberi' ? 'selected' : '' ?>>Non bloccati</option>
        </select>
      </div>
      <div class="field" style="margin:0">
        <label for="user-per-page">Per pagina</label>
        <select id="user-per-page" name="per_page">
          <?php foreach (per_page_choices() as $n): ?>
            <option value="<?= $n ?>" <?= $perPage === $n ? 'selected' : '' ?>><?= e(per_page_label($n)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="row-actions" style="margin-top:12px">
      <button class="btn btn-primary btn-sm" type="submit">Filtra</button>
      <a class="btn btn-ghost btn-sm" href="/admin/utenti">Azzera</a>
      <span class="muted"><?= (int) $totalRows ?> risultat<?= $totalRows === 1 ? 'o' : 'i' ?></span>
    </div>
  </form>

  <form method="post" action="/admin/utenti/massive" data-admin-user-bulk>
    <?= csrf_field() ?>
    <div class="deadline-bulk-bar" style="margin-bottom:12px">
      <label class="check"><input type="checkbox" data-select-all> Seleziona tutti</label>
      <button class="btn btn-ghost btn-sm" type="submit" name="azione" value="attiva" data-confirm="Riattivare gli utenti selezionati? Se principali, verranno riattivate anche le utenze sotto di loro.">Attiva</button>
      <button class="btn btn-ghost btn-sm" type="submit" name="azione" value="disattiva" data-confirm="Disattivare gli utenti selezionati? Se principali, verranno disattivate anche le utenze sotto di loro.">Disattiva</button>
      <button class="btn btn-ghost btn-sm" type="submit" name="azione" value="sblocca" data-confirm="Sbloccare gli accessi selezionati?">Sblocca</button>
      <button class="btn btn-ghost btn-sm" type="submit" name="azione" value="elimina" data-confirm="Eliminare definitivamente gli utenti selezionati? Operazione irreversibile.">Elimina</button>
    </div>

    <table class="table">
      <thead>
        <tr>
          <th style="width:2.5rem"></th>
          <th>Nome</th>
          <th>Tipo</th>
          <th>Email</th>
          <th>Spazio</th>
          <th>2FA</th>
          <th>Stato</th>
          <th>Ultimo accesso</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
      <?php if ($users === []): ?>
        <tr><td colspan="9" class="muted">Nessun utente con questi filtri.</td></tr>
      <?php endif; ?>
      <?php foreach ($users as $user): ?>
        <?php
          $locked = !empty($user['login_locked']);
          $isMain = !empty($user['is_main']);
          $used = (int) ($user['storage_used'] ?? 0);
          $quota = (int) ($user['storage_quota'] ?? 0);
        ?>
        <tr>
          <td><input type="checkbox" name="ids[]" value="<?= (int) $user['id'] ?>" data-bulk-item></td>
          <td>
            <?= e($user['name']) ?>
            <?php if ($isMain && (int) ($user['dependents'] ?? 0) > 0): ?>
              <div class="muted"><?= (int) $user['dependents'] ?> utenz<?= (int) $user['dependents'] === 1 ? 'a' : 'e' ?> sotto</div>
            <?php endif; ?>
            <?php if ($isMain && (string) ($user['profile_name'] ?? '') !== ''): ?>
              <div class="muted">Profilo: <?= e((string) $user['profile_name']) ?></div>
            <?php endif; ?>
          </td>
          <td>
            <?php if ($isMain): ?>
              <span class="admin-user-badge is-main">Principale</span>
            <?php else: ?>
              <span class="admin-user-badge is-sub">Sotto</span>
              <?php if ((string) ($user['owner_name'] ?? '') !== ''): ?>
                <div class="muted"><?= e((string) $user['owner_name']) ?></div>
              <?php endif; ?>
            <?php endif; ?>
          </td>
          <td><?= e($user['email']) ?></td>
          <td class="muted"><?= e(\App\Services\StorageQuota::formatBytes($used)) ?> / <?= e(\App\Services\StorageQuota::formatBytes($quota)) ?></td>
          <td><?= (int) $user['twofa_enabled'] ? 'sì' : 'no' ?></td>
          <td>
            <?= (int) $user['status'] ? 'attivo' : 'disattivato' ?>
            <?php if ($locked): ?>
              <span class="muted"> · bloccato login</span>
            <?php endif; ?>
          </td>
          <td><?= e($user['last_login_at'] ?? '—') ?></td>
          <td class="row-actions">
            <a class="btn btn-ghost btn-sm" href="/admin/utenti/<?= (int) $user['id'] ?>">Modifica</a>
            <button class="btn btn-ghost btn-sm" type="submit" formaction="/admin/utenti/<?= (int) $user['id'] ?>/stato" formmethod="post"><?= (int) $user['status'] ? 'Disattiva' : 'Riattiva' ?></button>
            <button class="btn btn-ghost btn-sm" type="submit" formaction="/admin/utenti/<?= (int) $user['id'] ?>/sblocca" formmethod="post" data-confirm="Sbloccare l'accesso di <?= e((string) $user['name']) ?>?">Sblocca</button>
            <button class="btn btn-ghost btn-sm" type="submit" formaction="/admin/utenti/<?= (int) $user['id'] ?>/elimina" formmethod="post" data-confirm="Eliminare definitivamente <?= e((string) $user['name']) ?>?">Elimina</button>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </form>

  <?php if ($totalPages > 1): ?>
    <nav class="deadline-pager" aria-label="Paginazione" style="margin-top:16px">
      <?php if ($page > 1): ?>
        <a class="btn btn-ghost btn-sm" href="<?= e($queryBase(['page' => $page - 1])) ?>">← Prec</a>
      <?php endif; ?>
      <span class="muted">Pagina <?= $page ?> di <?= $totalPages ?></span>
      <?php if ($page < $totalPages): ?>
        <a class="btn btn-ghost btn-sm" href="<?= e($queryBase(['page' => $page + 1])) ?>">Succ →</a>
      <?php endif; ?>
    </nav>
  <?php endif; ?>
</section>
<script>
document.querySelectorAll('[data-admin-user-bulk]').forEach((form) => {
  const master = form.querySelector('[data-select-all]');
  if (!(master instanceof HTMLInputElement)) return;
  master.addEventListener('change', () => {
    form.querySelectorAll('[data-bulk-item]').forEach((box) => {
      if (box instanceof HTMLInputElement) box.checked = master.checked;
    });
  });
});
</script>
