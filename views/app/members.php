<?php
use App\Models\CompanyAsset;
use App\Models\HouseholdPerson;

$initialsOf = static function (string $name): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [''];
    $first = mb_substr((string) $parts[0], 0, 1);
    $second = mb_substr((string) ($parts[1] ?? ''), 0, 1);
    $initials = strtoupper($first . $second);

    return $initials !== '' ? $initials : '?';
};
$tabRaw = (string) ($tab ?? 'componenti');
$tab = in_array($tabRaw, ['componenti', 'ruoli', 'documenti', 'turni', 'parametri', 'dati'], true) ? $tabRaw : 'componenti';
$filters = is_array($filters ?? null) ? $filters : [];
$q = (string) ($filters['q'] ?? '');
$stato = (string) ($filters['stato'] ?? '');
$ruolo = (int) ($filters['ruolo'] ?? 0);
$perPage = (int) ($filters['per_page'] ?? 25);
$page = (int) ($filters['page'] ?? 1);
$totalRows = (int) ($totalRows ?? 0);
$totalPages = (int) ($totalPages ?? 1);
$people = is_array($people ?? null) ? $people : [];
$roles = is_array($roles ?? null) ? $roles : [];
$roleOptions = is_array($roleOptions ?? null) ? $roleOptions : [];
$shifts = is_array($shifts ?? null) ? $shifts : [];
$shiftMonth = (string) ($shiftMonth ?? date('Y-m'));
$printUrl = (string) ($printUrl ?? '/app/azienda?stampa=1');
$isOwner = !empty($isOwner);
$canEditShifts = !empty($canEditShifts);
$hasFilters = $q !== '' || $stato !== '' || ($tab === 'componenti' && $ruolo > 0);
$queryBase = static function (array $extra = []) use ($tab, $q, $stato, $ruolo, $perPage, $shiftMonth): string {
    $params = array_filter([
        'tab' => $tab !== 'componenti' ? $tab : null,
        'q' => $q !== '' ? $q : null,
        'stato' => $stato !== '' ? $stato : null,
        'ruolo' => ($tab === 'componenti' && $ruolo > 0) ? $ruolo : null,
        'per_page' => $perPage !== 25 ? $perPage : null,
        'mese' => $tab === 'turni' ? $shiftMonth : null,
        ...$extra,
    ], static fn ($v) => $v !== null && $v !== '');

    return $params === [] ? '/app/azienda' : '/app/azienda?' . http_build_query($params);
};
$prevMonth = (new DateTimeImmutable($shiftMonth . '-01'))->modify('-1 month')->format('Y-m');
$nextMonth = (new DateTimeImmutable($shiftMonth . '-01'))->modify('+1 month')->format('Y-m');
$monthLabel = (new DateTimeImmutable($shiftMonth . '-01'))->format('m/Y');
?>
<div class="stack">
  <nav class="data-io-tabs" role="tablist" aria-label="Sezioni azienda">
    <a class="data-io-tab<?= $tab === 'componenti' ? ' is-active' : '' ?>" href="/app/azienda?tab=componenti" role="tab" aria-selected="<?= $tab === 'componenti' ? 'true' : 'false' ?>">Componenti</a>
    <a class="data-io-tab<?= $tab === 'ruoli' ? ' is-active' : '' ?>" href="/app/azienda?tab=ruoli" role="tab" aria-selected="<?= $tab === 'ruoli' ? 'true' : 'false' ?>">Ruoli</a>
    <?php if (company_can('documents', 'view')): ?>
      <a class="data-io-tab<?= $tab === 'documenti' ? ' is-active' : '' ?>" href="/app/azienda?tab=documenti" role="tab" aria-selected="<?= $tab === 'documenti' ? 'true' : 'false' ?>">Documenti aziendali</a>
    <?php endif; ?>
    <?php if (company_can('shifts', 'view')): ?>
      <a class="data-io-tab<?= $tab === 'turni' ? ' is-active' : '' ?>" href="/app/azienda?tab=turni" role="tab" aria-selected="<?= $tab === 'turni' ? 'true' : 'false' ?>">Turni</a>
    <?php endif; ?>
    <a class="data-io-tab<?= $tab === 'parametri' ? ' is-active' : '' ?>" href="/app/azienda?tab=parametri" role="tab" aria-selected="<?= $tab === 'parametri' ? 'true' : 'false' ?>">Parametri</a>
    <a class="data-io-tab<?= $tab === 'dati' ? ' is-active' : '' ?>" href="/app/azienda?tab=dati" role="tab" aria-selected="<?= $tab === 'dati' ? 'true' : 'false' ?>">I miei dati</a>
  </nav>

  <?php if ($tab === 'parametri'): ?>
    <?php require __DIR__ . '/azienda-parametri.php'; ?>
  <?php elseif ($tab === 'dati'): ?>
    <?php
      $aziendaTab = $tab;
      $tab = (string) ($dataTab ?? 'esporta');
      require __DIR__ . '/data-portability.php';
      $tab = $aziendaTab;
    ?>
  <?php elseif ($tab === 'documenti'): ?>
    <?php
      $kind = CompanyAsset::KIND_DOCUMENT;
      $basePath = '/app/azienda?tab=documenti';
      $items = is_array($items ?? null) ? $items : [];
      $members = is_array($members ?? null) ? $members : [];
      $currentUserId = (int) ($currentUserId ?? 0);
      $canEditShared = !empty($canEditShared);
      require __DIR__ . '/assets.php';
    ?>
  <?php elseif ($tab === 'turni'): ?>
    <section class="card shifts-board">
      <div class="section-head">
        <div>
          <p class="eyebrow">Pianificazione</p>
          <h2>Turni · <?= e($monthLabel) ?></h2>
          <p class="muted">Assegna orari al personale in modo chiaro e veloce.</p>
        </div>
        <div class="row-actions">
          <a class="btn btn-ghost btn-sm" href="<?= e($queryBase(['mese' => $prevMonth, 'page' => null])) ?>">← Prec</a>
          <a class="btn btn-ghost btn-sm" href="<?= e($queryBase(['mese' => date('Y-m'), 'page' => null])) ?>">Oggi</a>
          <a class="btn btn-ghost btn-sm" href="<?= e($queryBase(['mese' => $nextMonth, 'page' => null])) ?>">Succ →</a>
        </div>
      </div>

      <?php if ($canEditShifts): ?>
        <form class="form shifts-form" method="post" action="/app/azienda/turni">
          <?= csrf_field() ?>
          <div class="grid-2">
            <div class="field">
              <label for="shift-person">Componente</label>
              <select id="shift-person" name="person_id">
                <option value="0">—</option>
                <?php foreach ($people as $person): ?>
                  <option value="<?= (int) $person['id'] ?>"><?= e(HouseholdPerson::displayName($person)) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label for="shift-date">Data</label>
              <input id="shift-date" type="date" name="shift_date" required value="<?= e($shiftMonth . '-01') ?>">
            </div>
            <div class="field">
              <label for="shift-start">Inizio</label>
              <input id="shift-start" type="time" name="start_time" value="09:00" required>
            </div>
            <div class="field">
              <label for="shift-end">Fine</label>
              <input id="shift-end" type="time" name="end_time" value="18:00" required>
            </div>
            <div class="field">
              <label for="shift-label">Etichetta</label>
              <input id="shift-label" name="label" maxlength="160" placeholder="Es. Mattina, Copertura cassa…">
            </div>
            <div class="field">
              <label for="shift-color">Colore</label>
              <input id="shift-color" type="color" name="color" value="#1F5C45">
            </div>
            <div class="field field-span">
              <label for="shift-notes">Note</label>
              <input id="shift-notes" name="notes" maxlength="2000" placeholder="Opzionale">
            </div>
          </div>
          <button class="btn btn-primary" type="submit"><?= icon('plus', 'btn-icon') ?> Aggiungi turno</button>
        </form>
      <?php endif; ?>

      <?php if ($shifts === []): ?>
        <p class="muted" style="margin-top:18px">Nessun turno in questo mese.</p>
      <?php else: ?>
        <div class="shifts-list">
          <?php foreach ($shifts as $shift): ?>
            <article class="shift-card" style="--shift-color: <?= e((string) ($shift['color'] ?? '#1F5C45')) ?>">
              <div class="shift-when">
                <strong><?= e((string) $shift['shift_date']) ?></strong>
                <span><?= e((string) $shift['start_time']) ?>–<?= e((string) $shift['end_time']) ?></span>
              </div>
              <div class="shift-main">
                <strong><?= e((string) ($shift['person_name'] ?? 'Turno')) ?></strong>
                <?php if (trim((string) ($shift['label'] ?? '')) !== ''): ?>
                  <span class="shift-label"><?= e((string) $shift['label']) ?></span>
                <?php endif; ?>
                <?php if (trim((string) ($shift['notes'] ?? '')) !== ''): ?>
                  <p class="muted"><?= e((string) $shift['notes']) ?></p>
                <?php endif; ?>
              </div>
              <?php if ($canEditShifts): ?>
                <form method="post" action="/app/azienda/turni/<?= (int) $shift['id'] ?>/elimina" data-confirm="Eliminare questo turno?">
                  <?= csrf_field() ?>
                  <button class="btn btn-ghost btn-sm" type="submit"><?= icon('trash', 'btn-icon') ?> Elimina</button>
                </form>
              <?php endif; ?>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  <?php elseif ($tab === 'componenti' || $tab === 'ruoli'): ?>

  <?php if (!empty($incoming)): ?>
    <section class="card">
      <h2>Inviti ricevuti</h2>
      <div class="family-list">
        <?php foreach ($incoming as $invite): ?>
          <article class="family-card is-invite">
            <span class="avatar" aria-hidden="true"><?= e($initialsOf((string) ($invite['inviter_name'] ?? 'F'))) ?></span>
            <div class="family-main">
              <div class="family-title">
                <strong><?= e($invite['inviter_name'] ?? 'Un collega') ?></strong>
                <span class="family-role is-owner">Invito</span>
              </div>
              <p class="muted">Vuole condividere con te calendario, spese e budget. Scade il <?= e((string) $invite['expires_at']) ?>.</p>
            </div>
            <div class="family-actions">
              <form method="post" action="/app/azienda/invito/accetta">
                <?= csrf_field() ?>
                <input type="hidden" name="invite_id" value="<?= (int) $invite['id'] ?>">
                <button class="btn btn-primary btn-sm" type="submit"><?= icon('check', 'btn-icon') ?> Accetta</button>
              </form>
              <form method="post" action="/app/azienda/invito/rifiuta">
                <?= csrf_field() ?>
                <input type="hidden" name="invite_id" value="<?= (int) $invite['id'] ?>">
                <button class="btn btn-ghost btn-sm" type="submit"><?= icon('close', 'btn-icon') ?> Rifiuta</button>
              </form>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>

  <section class="card">
    <form id="azienda-filters" class="form filters" method="get" action="/app/azienda">
      <input type="hidden" name="tab" value="<?= e($tab) ?>">
      <div class="deadline-search-row">
        <div class="field" style="margin:0;flex:1;min-width:160px">
          <label for="azienda-q">Cerca</label>
          <input id="azienda-q" type="search" name="q" value="<?= e($q) ?>" placeholder="<?= $tab === 'ruoli' ? 'Nome ruolo…' : 'Nome, email, città…' ?>">
        </div>
        <div class="field" style="margin:0">
          <label for="azienda-stato">Stato</label>
          <select id="azienda-stato" name="stato">
            <option value="" <?= $stato === '' ? 'selected' : '' ?>>Tutti</option>
            <option value="attivi" <?= $stato === 'attivi' ? 'selected' : '' ?>>Attivi</option>
            <option value="disattivi" <?= $stato === 'disattivi' ? 'selected' : '' ?>>Disattivi</option>
          </select>
        </div>
        <?php if ($tab === 'componenti'): ?>
          <div class="field" style="margin:0">
            <label for="azienda-ruolo">Ruolo</label>
            <select id="azienda-ruolo" name="ruolo">
              <option value="0">Tutti</option>
              <?php foreach ($roleOptions as $opt): ?>
                <option value="<?= (int) $opt['id'] ?>" <?= $ruolo === (int) $opt['id'] ? 'selected' : '' ?>><?= e((string) $opt['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>
        <div class="field" style="margin:0">
          <label for="azienda-per-page">Per pagina</label>
          <select id="azienda-per-page" name="per_page">
            <?php foreach (per_page_choices() as $n): ?>
              <option value="<?= $n ?>" <?= $perPage === $n ? 'selected' : '' ?>><?= e(per_page_label($n)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="deadline-search-actions">
          <button class="btn btn-primary btn-sm" type="submit"><?= icon('search', 'btn-icon') ?> Filtra</button>
          <a class="btn btn-ghost btn-sm" href="<?= e($printUrl) ?>" data-print-sheet data-print-form="#azienda-filters"><?= icon('print', 'btn-icon') ?> Stampa elenco</a>
          <?php if ($hasFilters): ?>
            <a class="btn btn-ghost btn-sm" href="/app/azienda?tab=<?= e($tab) ?>">Azzera</a>
          <?php endif; ?>
        </div>
      </div>
    </form>
  </section>

  <?php if ($tab === 'componenti'): ?>
    <section class="card" role="tabpanel" aria-label="Componenti">
      <div class="section-head">
        <div class="family-heading">
          <h2>Componenti</h2>
          <span class="family-count"><?= (int) $totalRows ?></span>
        </div>
        <?php if ($isOwner): ?>
          <div class="row-actions">
            <a class="btn btn-primary" href="/app/azienda/nuovo"><?= icon('plus', 'btn-icon') ?> Aggiungi</a>
            <a class="btn btn-ghost" href="/app/azienda/invita"><?= icon('mail', 'btn-icon') ?> Invita utente</a>
          </div>
        <?php endif; ?>
      </div>
      <p class="muted">
        Anagrafica aziendale con ruolo, stato e documenti. Con «Aggiungi in Rubrica» la scheda compare anche nei contatti.
        <?php if ($totalRows > 0 && $totalPages > 1): ?> · pagina <?= $page ?>/<?= $totalPages ?><?php endif; ?>
      </p>

      <?php if ($people === []): ?>
        <p class="muted">Nessun componente con questi filtri.</p>
      <?php else: ?>
        <div class="family-list">
          <?php foreach ($people as $person):
            $name = HouseholdPerson::displayName($person);
            $isMe = (int) ($person['user_id'] ?? 0) === (int) ($authUser['id'] ?? 0);
            $isReferente = ($person['membership_role'] ?? '') === 'owner';
            $hasAccess = (int) ($person['user_id'] ?? 0) > 0 && trim((string) ($person['membership_role'] ?? '')) !== '';
            $active = (int) ($person['is_active'] ?? 1) === 1;
            $roleLabel = $isReferente
              ? 'Referente'
              : (string) (($person['role_name'] ?? '') !== '' ? $person['role_name'] : '—');
          ?>
            <?php $photoUrl = HouseholdPerson::photoUrl($person); ?>
            <article class="family-card<?= $isMe ? ' is-me' : '' ?><?= $isReferente ? ' is-owner' : '' ?><?= !$active ? ' is-pending' : '' ?>">
              <?php if ($photoUrl !== ''): ?>
                <img class="avatar avatar-img" src="<?= e($photoUrl) ?>" alt="" width="48" height="48">
              <?php else: ?>
                <span class="avatar" aria-hidden="true"><?= e($initialsOf($name)) ?></span>
              <?php endif; ?>
              <div class="family-main">
                <div class="family-title">
                  <strong><?= e($name) ?></strong>
                  <?php if ($isMe): ?><span class="family-you">Tu</span><?php endif; ?>
                  <span class="family-role<?= $isReferente ? ' is-owner' : '' ?>"><?= e($roleLabel) ?></span>
                  <?php if (!$active): ?><span class="family-role">Disattivo</span><?php endif; ?>
                  <?php if ($hasAccess): ?><span class="family-role">Accesso</span><?php endif; ?>
                </div>
                <p class="muted">
                  <?php if (trim((string) ($person['email'] ?? '')) !== ''): ?><?= e((string) $person['email']) ?><?php endif; ?>
                  <?php if (trim((string) ($person['phone'] ?? '')) !== ''): ?>
                    <?= trim((string) ($person['email'] ?? '')) !== '' ? ' · ' : '' ?><?= e((string) $person['phone']) ?>
                  <?php endif; ?>
                  <?php if (trim((string) ($person['city'] ?? '')) !== ''): ?>
                    <?= (trim((string) ($person['email'] ?? '')) !== '' || trim((string) ($person['phone'] ?? '')) !== '') ? ' · ' : '' ?><?= e((string) $person['city']) ?>
                  <?php endif; ?>
                </p>
              </div>
              <div class="family-actions">
                <a class="btn btn-ghost btn-sm" href="/app/azienda/componenti/<?= (int) $person['id'] ?>/modifica"><?= icon('pencil', 'btn-icon') ?> Modifica</a>
                <?php if ($isOwner): ?>
                  <?php if ($hasAccess): ?>
                    <a class="btn btn-ghost btn-sm" href="/app/azienda/componenti/<?= (int) $person['id'] ?>/password"><?= icon('shield', 'btn-icon') ?> Reset password</a>
                  <?php endif; ?>
                  <?php if ($active): ?>
                    <form class="family-action" method="post" action="/app/azienda/componenti/<?= (int) $person['id'] ?>/disattiva" data-confirm="Disattivare questo componente?">
                      <?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Disattiva</button>
                    </form>
                  <?php else: ?>
                    <form class="family-action" method="post" action="/app/azienda/componenti/<?= (int) $person['id'] ?>/attiva">
                      <?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Attiva</button>
                    </form>
                  <?php endif; ?>
                <?php endif; ?>
                <?php if ((int) ($person['contact_id'] ?? 0) > 0): ?>
                  <a class="btn btn-ghost btn-sm" href="/app/rubrica/<?= (int) $person['contact_id'] ?>"><?= icon('book', 'btn-icon') ?> Rubrica</a>
                <?php endif; ?>
                <?php if ($hasAccess): ?>
                  <?php if ($isMe): ?>
                    <form class="family-action" method="post" action="/app/azienda/<?= (int) $person['user_id'] ?>/elimina" data-confirm="Uscire dall'azienda condivisa?">
                      <?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit"><?= icon('logout', 'btn-icon') ?> Esci</button>
                    </form>
                  <?php elseif ($isOwner): ?>
                    <form class="family-action" method="post" action="/app/azienda/<?= (int) $person['user_id'] ?>/elimina" data-confirm="Interrompere la condivisione con questo utente?">
                      <?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit"><?= icon('trash', 'btn-icon') ?> Rimuovi accesso</button>
                    </form>
                  <?php endif; ?>
                <?php elseif ($isOwner && (int) ($person['user_id'] ?? 0) > 0): ?>
                    <form class="family-action" method="post" action="/app/azienda/<?= (int) $person['user_id'] ?>/elimina" data-confirm="Scollegare l'account da questa scheda?">
                      <?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit"><?= icon('trash', 'btn-icon') ?> Scollega accesso</button>
                    </form>
                <?php endif; ?>
                <?php if ($isOwner && !$isMe && !$isReferente): ?>
                  <form class="family-action" method="post" action="/app/azienda/componenti/<?= (int) $person['id'] ?>/elimina" data-confirm="Rimuovere questo componente dall'azienda? La scheda verrà eliminata; un eventuale account resta autonomo.">
                    <?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit"><?= icon('trash', 'btn-icon') ?> Elimina</button>
                  </form>
                <?php endif; ?>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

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

      <?php if ($isOwner && !empty($outgoing)): ?>
        <h2 class="family-subhead">Inviti in attesa</h2>
        <div class="family-list">
          <?php foreach ($outgoing as $invite): ?>
            <article class="family-card is-pending">
              <span class="avatar" aria-hidden="true"><?= e($initialsOf((string) $invite['email'])) ?></span>
              <div class="family-main">
                <div class="family-title">
                  <strong><?= e($invite['email']) ?></strong>
                  <span class="family-role">In attesa</span>
                </div>
                <p class="muted">Scade il <?= e((string) $invite['expires_at']) ?></p>
              </div>
              <form class="family-action" method="post" action="/app/azienda/inviti/<?= (int) $invite['id'] ?>/annulla">
                <?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit"><?= icon('close', 'btn-icon') ?> Annulla</button>
              </form>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  <?php else: ?>
    <section class="card" role="tabpanel" aria-label="Ruoli">
      <div class="section-head">
        <div class="family-heading">
          <h2>Ruoli</h2>
          <span class="family-count"><?= (int) $totalRows ?></span>
        </div>
        <?php if ($isOwner): ?>
          <a class="btn btn-primary" href="/app/azienda/ruoli/nuovo"><?= icon('plus', 'btn-icon') ?> Nuovo ruolo</a>
        <?php endif; ?>
      </div>
      <p class="muted">Definisci i ruoli assegnabili ai componenti.<?= $totalPages > 1 ? ' · pagina ' . $page . '/' . $totalPages : '' ?></p>

      <?php if ($roles === []): ?>
        <p class="muted">Nessun ruolo con questi filtri.</p>
      <?php else: ?>
        <div class="table-wrap">
          <table class="table">
            <thead>
              <tr>
                <th>Nome</th>
                <th>Codice</th>
                <th>Stato</th>
                <th>Descrizione</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($roles as $role): ?>
                <tr>
                  <td><strong><?= e((string) $role['name']) ?></strong></td>
                  <td><code><?= e((string) $role['code']) ?></code></td>
                  <td><?= (int) ($role['is_active'] ?? 0) === 1 ? 'Attivo' : 'Disattivo' ?></td>
                  <td class="muted"><?= e((string) ($role['description'] ?? '')) ?></td>
                  <td class="row-actions">
                    <a class="btn btn-ghost btn-sm" href="/app/azienda/ruoli/<?= (int) $role['id'] ?>/modifica"><?= icon('pencil', 'btn-icon') ?> Modifica</a>
                    <?php if ($isOwner): ?>
                      <form method="post" action="/app/azienda/ruoli/<?= (int) $role['id'] ?>/elimina" data-confirm="Eliminare questo ruolo?">
                        <?= csrf_field() ?>
                        <button class="btn btn-ghost btn-sm" type="submit"><?= icon('trash', 'btn-icon') ?> Elimina</button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>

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
  <?php endif; ?>
  <?php endif; ?>
</div>
