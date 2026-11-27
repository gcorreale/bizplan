<?php
$initialsOf = static function (string $name): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [''];
    $first = mb_substr((string) $parts[0], 0, 1);
    $second = mb_substr((string) ($parts[1] ?? ''), 0, 1);
    $initials = strtoupper($first . $second);

    return $initials !== '' ? $initials : '?';
};
$count = count($members);
$jobRoles = is_array($jobRoles ?? null) ? $jobRoles : \App\Models\Household::jobRoleOptions();
?>
<section class="card">
  <?php if (!empty($incoming)): ?>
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
  <?php endif; ?>

  <div class="section-head">
    <div class="family-heading">
      <h2>Componenti</h2>
      <span class="family-count"><?= (int) $count ?></span>
    </div>
    <?php if (!empty($isOwner)): ?>
      <a class="btn btn-primary" href="/app/azienda/nuovo"><?= icon('mail', 'btn-icon') ?> Invita utente</a>
    <?php endif; ?>
  </div>
  <p class="muted">Assegna un ruolo ai colleghi. Ogni collega appare anche in Rubrica, con tutti i campi contatto modificabili.</p>

  <?php if ($members === []): ?>
    <p class="muted">Nessun componente.</p>
  <?php else: ?>
    <div class="family-list">
      <?php foreach ($members as $person):
        $isMe = (int) $person['id'] === (int) ($authUser['id'] ?? 0);
        $isReferente = $person['role'] === 'owner';
        $roleLabel = \App\Models\Household::jobRoleLabel(
            isset($person['job_role']) ? (string) $person['job_role'] : null,
            (string) $person['role']
        );
        $jobRole = (string) ($person['job_role'] ?? 'collaboratore');
      ?>
        <article class="family-card<?= $isMe ? ' is-me' : '' ?><?= $isReferente ? ' is-owner' : '' ?>">
          <span class="avatar" aria-hidden="true"><?= e($initialsOf((string) $person['name'])) ?></span>
          <div class="family-main">
            <div class="family-title">
              <strong><?= e($person['name']) ?></strong>
              <?php if ($isMe): ?><span class="family-you">Tu</span><?php endif; ?>
              <span class="family-role<?= $isReferente ? ' is-owner' : '' ?>"><?= e($roleLabel) ?></span>
            </div>
            <p class="muted"><?= e($person['email']) ?></p>
            <?php if (!empty($isOwner) && !$isReferente): ?>
              <form class="role-form" method="post" action="/app/azienda/<?= (int) $person['id'] ?>/ruolo">
                <?= csrf_field() ?>
                <label class="sr-only" for="role-<?= (int) $person['id'] ?>">Ruolo</label>
                <select id="role-<?= (int) $person['id'] ?>" name="job_role" onchange="this.form.requestSubmit()">
                  <?php foreach ($jobRoles as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= $jobRole === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                  <?php endforeach; ?>
                </select>
                <noscript><button class="btn btn-ghost btn-sm" type="submit">Salva ruolo</button></noscript>
              </form>
            <?php endif; ?>
          </div>
          <div class="family-actions">
            <a class="btn btn-ghost btn-sm" href="/app/rubrica?q=<?= e(rawurlencode((string) $person['email'])) ?>"><?= icon('book', 'btn-icon') ?> Rubrica</a>
            <?php if (count($members) > 1 && $isMe): ?>
              <form class="family-action" method="post" action="/app/azienda/<?= (int) $person['id'] ?>/elimina" data-confirm="Uscire dall'azienda condivisa?">
                <?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit"><?= icon('logout', 'btn-icon') ?> Esci</button>
              </form>
            <?php elseif (!empty($isOwner) && count($members) > 1 && !$isMe): ?>
              <form class="family-action" method="post" action="/app/azienda/<?= (int) $person['id'] ?>/elimina" data-confirm="Interrompere la condivisione con questo utente?">
                <?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit"><?= icon('trash', 'btn-icon') ?> Rimuovi</button>
              </form>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if (!empty($isOwner) && !empty($outgoing)): ?>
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
