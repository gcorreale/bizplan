<?php
$items = is_array($items ?? null) ? $items : [];
$query = (string) ($query ?? '');
$letter = (string) ($letter ?? '');
$letters = is_array($letters ?? null) ? $letters : [];
$currentUserId = (int) ($currentUserId ?? 0);
$chi = (string) ($chi ?? 'famiglia');
$scopeLabel = (string) ($scopeLabel ?? 'Tutta l\'azienda');
$shared = is_array($shared ?? null) ? $shared : [];
$perPage = (int) ($perPage ?? 25);
$page = max(1, (int) ($page ?? 1));
$totalRows = (int) ($totalRows ?? count($items));
$totalPages = max(1, (int) ($totalPages ?? 1));
$alphabet = array_merge(range('A', 'Z'), ['#']);
$queryBase = array_filter([
    'chi' => $chi !== 'famiglia' ? $chi : null,
    'q' => $query !== '' ? $query : null,
    'lettera' => $letter !== '' ? $letter : null,
    'per_page' => $perPage !== 25 ? (string) $perPage : null,
], static fn ($v) => $v !== null && $v !== '');
$pageHref = static function (int $target) use ($queryBase): string {
    $query = $queryBase;
    if ($target > 1) {
        $query['page'] = (string) $target;
    }

    return '/app/rubrica' . ($query !== [] ? '?' . http_build_query($query) : '');
};
$letterHref = static function (string $target) use ($chi, $query, $perPage): string {
    $params = array_filter([
        'chi' => $chi !== 'famiglia' ? $chi : null,
        'q' => $query !== '' ? $query : null,
        'lettera' => $target !== '' ? $target : null,
        'per_page' => $perPage !== 25 ? (string) $perPage : null,
    ], static fn ($v) => $v !== null && $v !== '');

    return '/app/rubrica' . ($params !== [] ? '?' . http_build_query($params) : '');
};
$hasFilters = $query !== '' || $letter !== '' || $chi !== 'famiglia' || $perPage !== 25;
$showBirthdays = !empty($showBirthdays);
$initialsOf = static function (string $name): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [''];
    $first = mb_substr((string) $parts[0], 0, 1);
    $second = mb_substr((string) ($parts[1] ?? ''), 0, 1);
    $initials = strtoupper($first . $second);

    return $initials !== '' ? $initials : '?';
};
?>
<div class="page-action page-action-mobile-sticky">
  <a class="btn btn-accent" href="/app/rubrica/nuovo"><?= icon('plus', 'btn-icon') ?> Nuovo contatto</a>
  <a class="btn btn-ghost" href="/app/rubrica/importa"><?= icon('download', 'btn-icon') ?> Importa vCard</a>
  <a class="btn btn-ghost" href="/app/rubrica/csv"><?= icon('download', 'btn-icon') ?> Importa CSV</a>
</div>

<section class="card">
  <div class="section-head">
    <div>
      <h2>Rubrica</h2>
      <p class="muted"><?= e($scopeLabel) ?>. I colleghi dell'azienda compaiono in Rubrica e si possono modificare. I numeri sono cliccabili per chiamare.</p>
    </div>
  </div>

  <form class="contact-toolbar" method="get" action="/app/rubrica">
    <?php if ($letter !== ''): ?>
      <input type="hidden" name="lettera" value="<?= e($letter) ?>">
    <?php endif; ?>
    <div class="field">
      <label for="contact-chi">Chi</label>
      <select id="contact-chi" name="chi">
        <option value="io" <?= $chi === 'io' ? 'selected' : '' ?>>Solo miei</option>
        <option value="famiglia" <?= $chi === 'famiglia' ? 'selected' : '' ?>>Tutta l'azienda</option>
        <option value="altri" <?= $chi === 'altri' ? 'selected' : '' ?>>Solo degli altri</option>
        <?php foreach ($shared as $person):
          if ((int) $person['id'] === $currentUserId) {
              continue;
          }
          $value = (string) (int) $person['id'];
        ?>
          <option value="<?= e($value) ?>" <?= $chi === $value ? 'selected' : '' ?>><?= e((string) $person['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field contact-search">
      <label for="contact-q">Cerca</label>
      <input id="contact-q" type="search" name="q" value="<?= e($query) ?>" placeholder="Nome, telefono, email…" autocomplete="off">
    </div>
    <div class="field">
      <label for="contact-per-page">Per pagina</label>
      <select id="contact-per-page" name="per_page">
        <?php foreach (per_page_choices() as $n): ?>
          <option value="<?= $n ?>" <?= $perPage === $n ? 'selected' : '' ?>><?= e(per_page_label($n)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="contact-toolbar-actions">
      <button class="btn btn-ghost" type="submit"><?= icon('search', 'btn-icon') ?> Cerca</button>
      <?php if ($hasFilters): ?>
        <a class="btn btn-ghost" href="/app/rubrica">Azzera</a>
      <?php endif; ?>
    </div>
  </form>

  <nav class="contact-abc" aria-label="Indice alfabetico">
    <a class="contact-abc-item<?= $letter === '' ? ' is-active' : '' ?>" href="<?= e($letterHref('')) ?>">Tutte</a>
    <?php foreach ($alphabet as $ch):
      $has = !empty($letters[$ch]);
      $active = $letter === $ch;
    ?>
      <?php if ($has): ?>
        <a class="contact-abc-item<?= $active ? ' is-active' : '' ?>" href="<?= e($letterHref($ch)) ?>"><?= e($ch) ?></a>
      <?php else: ?>
        <span class="contact-abc-item is-empty" aria-disabled="true"><?= e($ch) ?></span>
      <?php endif; ?>
    <?php endforeach; ?>
  </nav>

  <p class="muted contact-result-meta">
    <?php if ($totalRows > 0): ?>
      <?= $totalRows ?> risultat<?= $totalRows === 1 ? 'o' : 'i' ?>
      <?php if ($letter !== ''): ?> · lettera <?= e($letter) ?><?php endif; ?>
      <?php if ($totalPages > 1): ?> · pagina <?= $page ?>/<?= $totalPages ?><?php endif; ?>
    <?php else: ?>
      Nessun contatto<?= $hasFilters ? ' con questi filtri' : '' ?>.
    <?php endif; ?>
  </p>

  <?php if ($items === []): ?>
    <p class="muted"><?= $hasFilters ? 'Prova a cambiare lettera, ricerca o filtri.' : 'Aggiungi il primo contatto.' ?></p>
  <?php else: ?>
    <div class="contact-list">
      <?php foreach ($items as $row):
        $mine = (int) ($row['user_id'] ?? 0) === $currentUserId;
        $isColleague = \App\Models\Contact::isColleagueCard($row);
        $canEdit = \App\Models\Contact::mayEdit($row, $currentUserId);
        $label = \App\Models\Contact::sortLabel($row);
        $phone = (string) ($row['phone'] ?? '');
        $phoneHref = $phone !== '' ? phone_href($phone) : '';
        $job = trim((string) ($row['job_title'] ?? ''));
        $company = trim((string) ($row['company'] ?? ''));
        $birthLabel = $showBirthdays ? \App\Models\Contact::birthDayLabel($row) : '';
        $isBirthday = $showBirthdays && \App\Models\Contact::isBirthdayToday($row);
      ?>
        <article class="contact-card<?= $isColleague ? ' is-colleague' : '' ?><?= $isBirthday ? ' is-birthday' : '' ?>">
          <a class="contact-main" href="/app/rubrica/<?= (int) $row['id'] ?>">
            <span class="avatar" aria-hidden="true"><?= e($initialsOf($label !== '' ? $label : '?')) ?></span>
            <div>
              <strong>
                <?= e($label !== '' ? $label : 'Senza nome') ?>
                <?php if ($isColleague): ?> <span class="family-role">Collega</span><?php endif; ?>
                <?php if ($birthLabel !== ''): ?>
                  <span class="birthday-chip<?= $isBirthday ? ' is-today' : '' ?>" title="<?= $isBirthday ? 'Compleanno oggi' : ('Compleanno ' . $birthLabel) ?>">
                    <?= icon('cake', 'btn-icon') ?><?= e($birthLabel) ?>
                  </span>
                <?php endif; ?>
              </strong>
              <?php if ($company !== '' && $company !== $label): ?>
                <p class="muted"><?= e($company) ?><?= $job !== '' ? ' · ' . e($job) : '' ?></p>
              <?php elseif ($job !== ''): ?>
                <p class="muted"><?= e($job) ?></p>
              <?php endif; ?>
              <p class="muted contact-meta">
                <?php if ($isColleague): ?>Scheda azienda
                <?php elseif (!$mine): ?>Rubrica di <?= e((string) ($row['owner_name'] ?? 'Collega')) ?>
                <?php else: ?>Tuo<?php endif; ?>
                <?php if ((int) ($row['shared_with_family'] ?? 0) === 1 && $mine && !$isColleague): ?> · Condiviso<?php endif; ?>
              </p>
            </div>
          </a>
          <div class="contact-actions">
            <?php if ($phoneHref !== ''): ?>
              <a class="icon-action" href="<?= e($phoneHref) ?>" aria-label="Chiama <?= e($label) ?>" title="Chiama"><?= icon('phone') ?></a>
            <?php endif; ?>
            <?php if ($canEdit): ?>
              <a class="icon-action" href="/app/rubrica/<?= (int) $row['id'] ?>/modifica" aria-label="Modifica <?= e($label) ?>" title="Modifica"><?= icon('pencil') ?></a>
            <?php endif; ?>
            <?php if ($canEdit && !$isColleague): ?>
              <form method="post" action="/app/rubrica/<?= (int) $row['id'] ?>/elimina" data-confirm="Eliminare questo contatto?">
                <?= csrf_field() ?>
                <button class="icon-action icon-action-danger" type="submit" aria-label="Elimina <?= e($label) ?>" title="Elimina"><?= icon('trash') ?></button>
              </form>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
    <?php if ($totalPages > 1): ?>
      <nav class="deadline-pager" aria-label="Paginazione rubrica">
        <?php if ($page > 1): ?>
          <a class="btn btn-ghost btn-sm" href="<?= e($pageHref($page - 1)) ?>">Precedente</a>
        <?php endif; ?>
        <form class="deadline-pager-goto" method="get" action="/app/rubrica">
          <?php foreach ($queryBase as $key => $value): ?>
            <input type="hidden" name="<?= e((string) $key) ?>" value="<?= e((string) $value) ?>">
          <?php endforeach; ?>
          <label class="deadline-pager-label" for="contact-page-goto">Pagina</label>
          <input id="contact-page-goto" class="deadline-pager-input" type="number" name="page" min="1" max="<?= $totalPages ?>" step="1" value="<?= $page ?>" inputmode="numeric" aria-label="Vai alla pagina">
          <span class="muted">di <?= $totalPages ?></span>
          <button class="btn btn-ghost btn-sm" type="submit">Vai</button>
        </form>
        <?php if ($page < $totalPages): ?>
          <a class="btn btn-ghost btn-sm" href="<?= e($pageHref($page + 1)) ?>">Successiva</a>
        <?php endif; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</section>
