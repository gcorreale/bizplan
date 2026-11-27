<?php
$items = is_array($items ?? null) ? $items : [];
$query = (string) ($query ?? '');
$currentUserId = (int) ($currentUserId ?? 0);
$chi = (string) ($chi ?? 'famiglia');
$scopeLabel = (string) ($scopeLabel ?? 'Tutta la famiglia');
$shared = is_array($shared ?? null) ? $shared : [];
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
</div>

<section class="card">
  <div class="section-head">
    <div>
      <h2>Rubrica</h2>
      <p class="muted"><?= e($scopeLabel) ?>. I numeri sono cliccabili per chiamare. Solo tu puoi modificare i tuoi contatti; quelli condivisi sono visibili alla famiglia.</p>
    </div>
  </div>

  <form class="contact-toolbar" method="get" action="/app/rubrica">
    <div class="field">
      <label for="contact-chi">Chi</label>
      <select id="contact-chi" name="chi" onchange="this.form.submit()">
        <option value="io" <?= $chi === 'io' ? 'selected' : '' ?>>Solo miei</option>
        <option value="famiglia" <?= $chi === 'famiglia' ? 'selected' : '' ?>>Tutta la famiglia</option>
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
    <button class="btn btn-ghost" type="submit"><?= icon('search', 'btn-icon') ?> Cerca</button>
  </form>

  <?php if ($items === []): ?>
    <p class="muted">Nessun contatto<?= $query !== '' ? ' per questa ricerca' : '' ?>.</p>
  <?php else: ?>
    <div class="contact-list">
      <?php foreach ($items as $row):
        $mine = (int) ($row['user_id'] ?? 0) === $currentUserId;
        $label = (string) ($row['display_as'] !== '' ? $row['display_as'] : ($row['company'] ?: trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''))));
        $phone = (string) ($row['phone'] ?? '');
        $phoneHref = $phone !== '' ? phone_href($phone) : '';
        $job = trim((string) ($row['job_title'] ?? ''));
        $company = trim((string) ($row['company'] ?? ''));
      ?>
        <article class="contact-card">
          <a class="contact-main" href="/app/rubrica/<?= (int) $row['id'] ?>">
            <span class="avatar" aria-hidden="true"><?= e($initialsOf($label !== '' ? $label : '?')) ?></span>
            <div>
              <strong><?= e($label !== '' ? $label : 'Senza nome') ?></strong>
              <?php if ($company !== '' && $company !== $label): ?>
                <p class="muted"><?= e($company) ?><?= $job !== '' ? ' · ' . e($job) : '' ?></p>
              <?php elseif ($job !== ''): ?>
                <p class="muted"><?= e($job) ?></p>
              <?php endif; ?>
              <p class="muted contact-meta">
                <?php if (!$mine): ?>Rubrica di <?= e((string) ($row['owner_name'] ?? 'Familiare')) ?><?php else: ?>Tuo<?php endif; ?>
                <?php if ((int) ($row['shared_with_family'] ?? 0) === 1 && $mine): ?> · Condiviso<?php endif; ?>
              </p>
            </div>
          </a>
          <div class="contact-actions">
            <?php if ($phoneHref !== ''): ?>
              <a class="icon-action" href="<?= e($phoneHref) ?>" aria-label="Chiama <?= e($label) ?>" title="Chiama"><?= icon('phone') ?></a>
            <?php endif; ?>
            <?php if ($mine): ?>
              <a class="icon-action" href="/app/rubrica/<?= (int) $row['id'] ?>/modifica" aria-label="Modifica <?= e($label) ?>" title="Modifica"><?= icon('pencil') ?></a>
              <form method="post" action="/app/rubrica/<?= (int) $row['id'] ?>/elimina" data-confirm="Eliminare questo contatto?">
                <?= csrf_field() ?>
                <button class="icon-action icon-action-danger" type="submit" aria-label="Elimina <?= e($label) ?>" title="Elimina"><?= icon('trash') ?></button>
              </form>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
