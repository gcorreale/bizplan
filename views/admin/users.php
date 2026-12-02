<?php
$filters = $filters ?? ['q' => '', 'stato' => 'tutti', 'twofa' => 'tutti', 'blocco' => 'tutti', 'tipo' => 'tutti', 'per_page' => 25];
$page = (int) ($page ?? 1);
$totalPages = (int) ($totalPages ?? 1);
$totalRows = (int) ($totalRows ?? count($users ?? []));
$perPage = (int) ($filters['per_page'] ?? 25);
$mainOwners = is_array($mainOwners ?? null) ? $mainOwners : [];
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
$initialsOf = static function (string $name): string {
    $parts = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $a = mb_strtoupper(mb_substr((string) ($parts[0] ?? '?'), 0, 1));
    $b = mb_strtoupper(mb_substr((string) ($parts[1] ?? ''), 0, 1));

    return $a . $b;
};
?>
<section class="card admin-users-page">
  <div class="section-head">
    <h2>Utenti</h2>
    <div class="row-actions">
      <a class="btn btn-ghost" href="/admin/profili">Profili commerciali</a>
      <a class="btn btn-primary" href="/admin/utenti/nuovo">Nuovo utente</a>
    </div>
  </div>
  <p class="muted admin-users-lede">Gli <strong>utenti principali</strong> sono i referenti. Le utenze sotto compaiono indentate. Puoi spostarle sotto un altro principale; disattivando un principale si disattivano anche le utenze sotto di lui.</p>

  <form class="form admin-users-filters" method="get" action="/admin/utenti">
    <div class="admin-users-filters-grid">
      <div class="field">
        <label for="user-q">Cerca</label>
        <input id="user-q" name="q" value="<?= e((string) $filters['q']) ?>" placeholder="Nome, email o username" autocomplete="off">
      </div>
      <div class="field">
        <label for="user-tipo">Tipo</label>
        <select id="user-tipo" name="tipo">
          <option value="tutti" <?= ($filters['tipo'] ?? 'tutti') === 'tutti' ? 'selected' : '' ?>>Tutti</option>
          <option value="principali" <?= ($filters['tipo'] ?? '') === 'principali' ? 'selected' : '' ?>>Solo principali</option>
          <option value="sotto" <?= ($filters['tipo'] ?? '') === 'sotto' ? 'selected' : '' ?>>Solo sotto utente</option>
        </select>
      </div>
      <div class="field">
        <label for="user-stato">Stato</label>
        <select id="user-stato" name="stato">
          <option value="tutti" <?= $filters['stato'] === 'tutti' ? 'selected' : '' ?>>Tutti</option>
          <option value="attivi" <?= $filters['stato'] === 'attivi' ? 'selected' : '' ?>>Attivi</option>
          <option value="disattivi" <?= $filters['stato'] === 'disattivi' ? 'selected' : '' ?>>Disattivati</option>
        </select>
      </div>
      <div class="field">
        <label for="user-twofa">2FA</label>
        <select id="user-twofa" name="twofa">
          <option value="tutti" <?= $filters['twofa'] === 'tutti' ? 'selected' : '' ?>>Tutti</option>
          <option value="si" <?= $filters['twofa'] === 'si' ? 'selected' : '' ?>>Attiva</option>
          <option value="no" <?= $filters['twofa'] === 'no' ? 'selected' : '' ?>>Non attiva</option>
        </select>
      </div>
      <div class="field">
        <label for="user-blocco">Blocco login</label>
        <select id="user-blocco" name="blocco">
          <option value="tutti" <?= $filters['blocco'] === 'tutti' ? 'selected' : '' ?>>Tutti</option>
          <option value="bloccati" <?= $filters['blocco'] === 'bloccati' ? 'selected' : '' ?>>Bloccati</option>
          <option value="liberi" <?= $filters['blocco'] === 'liberi' ? 'selected' : '' ?>>Non bloccati</option>
        </select>
      </div>
      <div class="field">
        <label for="user-per-page">Per pagina</label>
        <select id="user-per-page" name="per_page">
          <?php foreach (per_page_choices() as $n): ?>
            <option value="<?= $n ?>" <?= $perPage === $n ? 'selected' : '' ?>><?= e(per_page_label($n)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="admin-users-filters-actions">
      <button class="btn btn-primary btn-sm" type="submit">Filtra</button>
      <a class="btn btn-ghost btn-sm" href="/admin/utenti">Azzera</a>
      <span class="muted"><?= (int) $totalRows ?> risultat<?= $totalRows === 1 ? 'o' : 'i' ?></span>
    </div>
  </form>

  <?php foreach ($users as $user): ?>
    <?php if (!($user['is_main'] ?? false) || (int) ($user['dependents'] ?? 0) === 0): ?>
      <form id="admin-move-<?= (int) $user['id'] ?>" method="post" action="/admin/utenti/<?= (int) $user['id'] ?>/sposta" hidden>
        <?= csrf_field() ?>
      </form>
    <?php endif; ?>
  <?php endforeach; ?>

  <form method="post" action="/admin/utenti/massive" data-admin-user-bulk>
    <?= csrf_field() ?>
    <div class="deadline-bulk-bar admin-users-bulk">
      <label class="check"><input type="checkbox" data-select-all> Seleziona tutti</label>
      <div class="admin-users-bulk-actions">
        <button class="btn btn-ghost btn-sm" type="submit" name="azione" value="attiva" data-confirm="Riattivare gli utenti selezionati? Se principali, verranno riattivate anche le utenze sotto di loro.">Attiva</button>
        <button class="btn btn-ghost btn-sm" type="submit" name="azione" value="disattiva" data-confirm="Disattivare gli utenti selezionati? Se principali, verranno disattivate anche le utenze sotto di loro.">Disattiva</button>
        <button class="btn btn-ghost btn-sm" type="submit" name="azione" value="sblocca" data-confirm="Sbloccare gli accessi selezionati?">Sblocca</button>
        <button class="btn btn-ghost btn-sm" type="submit" name="azione" value="elimina" data-confirm="Eliminare definitivamente gli utenti selezionati? Operazione irreversibile.">Elimina</button>
      </div>
    </div>

    <?php if ($users === []): ?>
      <p class="muted admin-users-empty">Nessun utente con questi filtri.</p>
    <?php else: ?>
      <div class="admin-user-list" role="list">
        <?php foreach ($users as $user): ?>
          <?php
            $locked = !empty($user['login_locked']);
            $isMain = !empty($user['is_main']);
            $depth = (int) ($user['tree_depth'] ?? ($isMain ? 0 : 1));
            $used = (int) ($user['storage_used'] ?? 0);
            $quota = (int) ($user['storage_quota'] ?? 0);
            $currentOwner = $isMain ? 0 : (int) ($user['owner_id'] ?? 0);
            $canMoveAway = !($isMain && (int) ($user['dependents'] ?? 0) > 0);
            $active = (int) ($user['status'] ?? 0) === 1;
            $name = (string) ($user['name'] ?? '');
            $lastRaw = trim((string) ($user['last_login_at'] ?? ''));
            $lastLabel = $lastRaw !== '' ? date('d/m/Y H:i', strtotime($lastRaw) ?: time()) : 'Mai';
            $quotaPct = $quota > 0 ? min(100, (int) round(($used / $quota) * 100)) : 0;
          ?>
          <article
            class="admin-user-card<?= $depth > 0 ? ' is-child' : ' is-root' ?><?= $active ? '' : ' is-inactive' ?><?= $locked ? ' is-locked' : '' ?>"
            role="listitem"
          >
            <label class="admin-user-check">
              <input type="checkbox" name="ids[]" value="<?= (int) $user['id'] ?>" data-bulk-item>
            </label>

            <div class="admin-user-avatar<?= $isMain ? ' is-main' : '' ?>" aria-hidden="true"><?= e($initialsOf($name)) ?></div>

            <div class="admin-user-main">
              <div class="admin-user-title">
                <?php if ($depth > 0): ?>
                  <span class="admin-user-branch" aria-hidden="true"></span>
                <?php endif; ?>
                <strong><?= e($name) ?></strong>
                <?php if ($isMain): ?>
                  <span class="admin-user-badge is-main">Principale</span>
                <?php else: ?>
                  <span class="admin-user-badge is-sub">Sotto<?= (string) ($user['owner_name'] ?? '') !== '' ? ' · ' . e((string) $user['owner_name']) : '' ?></span>
                <?php endif; ?>
                <?php if (!$active): ?>
                  <span class="admin-user-chip is-warn">Disattivato</span>
                <?php endif; ?>
                <?php if ($locked): ?>
                  <span class="admin-user-chip is-danger">Login bloccato</span>
                <?php endif; ?>
              </div>
              <p class="admin-user-email"><?= e((string) $user['email']) ?></p>
              <div class="admin-user-meta">
                <span><?= (int) ($user['twofa_enabled'] ?? 0) ? '2FA sì' : '2FA no' ?></span>
                <span>Accesso <?= e($lastLabel) ?></span>
                <?php if ($isMain && (int) ($user['dependents'] ?? 0) > 0): ?>
                  <span><?= (int) $user['dependents'] ?> sotto</span>
                <?php endif; ?>
                <?php if ($isMain && (string) ($user['profile_name'] ?? '') !== ''): ?>
                  <span>Piano <?= e((string) $user['profile_name']) ?></span>
                <?php endif; ?>
                <?php if ($isMain): ?>
                  <span><?= e((string) ($user['subscription_label'] ?? '')) ?></span>
                  <?php
                    $exp = (string) ($user['subscription_status'] ?? '') === 'trialing'
                      ? (string) ($user['trial_ends_at'] ?? '')
                      : (string) ($user['subscription_ends_at'] ?? '');
                  ?>
                  <?php if ($exp !== ''): ?>
                    <span>scade <?= e(date('d/m/Y', strtotime($exp) ?: time())) ?></span>
                  <?php endif; ?>
                <?php endif; ?>
              </div>
              <div class="admin-user-space" title="Spazio file usato">
                <div class="admin-user-space-bar"><span style="width: <?= $quotaPct ?>%"></span></div>
                <span class="muted"><?= e(\App\Services\StorageQuota::formatBytes($used)) ?> / <?= e(\App\Services\StorageQuota::formatBytes($quota)) ?></span>
              </div>
            </div>

            <div class="admin-user-side">
              <div class="admin-user-actions">
                <a class="icon-action" href="/admin/utenti/<?= (int) $user['id'] ?>" aria-label="Modifica <?= e($name) ?>" title="Modifica"><?= icon('pencil', 'nav-icon') ?></a>
                <button
                  class="icon-action"
                  type="submit"
                  formaction="/admin/utenti/<?= (int) $user['id'] ?>/stato"
                  formmethod="post"
                  aria-label="<?= $active ? 'Disattiva' : 'Riattiva' ?> <?= e($name) ?>"
                  title="<?= $active ? 'Disattiva' : 'Riattiva' ?>"
                ><?= icon($active ? 'eye-off' : 'check', 'nav-icon') ?></button>
                <button
                  class="icon-action"
                  type="submit"
                  formaction="/admin/utenti/<?= (int) $user['id'] ?>/sblocca"
                  formmethod="post"
                  data-confirm="Sbloccare l'accesso di <?= e($name) ?>?"
                  aria-label="Sblocca <?= e($name) ?>"
                  title="Sblocca"
                ><?= icon('shield', 'nav-icon') ?></button>
                <button
                  class="icon-action icon-action-danger"
                  type="submit"
                  formaction="/admin/utenti/<?= (int) $user['id'] ?>/elimina"
                  formmethod="post"
                  data-confirm="Eliminare definitivamente <?= e($name) ?>?"
                  aria-label="Elimina <?= e($name) ?>"
                  title="Elimina"
                ><?= icon('trash', 'nav-icon') ?></button>
              </div>

              <?php if ($canMoveAway): ?>
                <div class="admin-user-move">
                  <label class="sr-only" for="move-<?= (int) $user['id'] ?>">Sposta sotto</label>
                  <select
                    id="move-<?= (int) $user['id'] ?>"
                    form="admin-move-<?= (int) $user['id'] ?>"
                    name="owner_id"
                    aria-label="Sposta <?= e($name) ?> sotto"
                  >
                    <option value="0" <?= $currentOwner === 0 ? 'selected' : '' ?>>— Principale —</option>
                    <?php foreach ($mainOwners as $owner): ?>
                      <?php if ((int) $owner['id'] === (int) $user['id']) {
                          continue;
                      } ?>
                      <option value="<?= (int) $owner['id'] ?>" <?= $currentOwner === (int) $owner['id'] ? 'selected' : '' ?>>
                        <?= e((string) $owner['name']) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                  <button class="btn btn-ghost btn-sm" type="submit" form="admin-move-<?= (int) $user['id'] ?>">Sposta</button>
                </div>
              <?php elseif ($isMain): ?>
                <p class="muted admin-user-move-hint">Sposta prima le utenze sotto</p>
              <?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </form>

  <?php if ($totalPages > 1): ?>
    <nav class="deadline-pager" aria-label="Paginazione">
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
