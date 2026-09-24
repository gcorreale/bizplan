<section class="card">
  <?php if (!empty($incoming)): ?>
    <h2>Inviti ricevuti</h2>
    <?php foreach ($incoming as $invite): ?>
      <article class="person" style="margin-bottom:12px">
        <div>
          <strong><?= e($invite['inviter_name'] ?? 'Un familiare') ?></strong>
          <p class="muted">Vuole condividere con te calendario, spese e budget. Scade il <?= e((string) $invite['expires_at']) ?>.</p>
        </div>
        <form method="post" action="/app/famiglia/invito/accetta">
          <?= csrf_field() ?>
          <input type="hidden" name="invite_id" value="<?= (int) $invite['id'] ?>">
          <button class="btn btn-primary btn-sm" type="submit"><?= icon('check', 'btn-icon') ?> Accetta</button>
        </form>
        <form method="post" action="/app/famiglia/invito/rifiuta">
          <?= csrf_field() ?>
          <input type="hidden" name="invite_id" value="<?= (int) $invite['id'] ?>">
          <button class="btn btn-ghost btn-sm" type="submit">Rifiuta</button>
        </form>
      </article>
    <?php endforeach; ?>
  <?php endif; ?>

  <div class="section-head">
    <h2>Famiglia</h2>
    <?php if (!empty($isOwner)): ?>
      <a class="btn btn-primary" href="/app/famiglia/nuovo"><?= icon('mail', 'btn-icon') ?> Invita utente</a>
    <?php endif; ?>
  </div>
  <p class="muted">Calendario, spese e budget si sommano solo dopo che l'altra persona accetta l'invito. I conti restano di chi li ha creati.</p>
  <table class="table">
    <thead><tr><th>Nome</th><th>Email</th><th>Ruolo</th><th></th></tr></thead>
    <tbody>
    <?php if ($members === []): ?>
      <tr><td colspan="4" class="muted">Nessun componente.</td></tr>
    <?php endif; ?>
    <?php foreach ($members as $person): ?>
      <tr>
        <td><?= e($person['name']) ?></td>
        <td><?= e($person['email']) ?></td>
        <td><?= $person['role'] === 'owner' ? 'referente' : 'componente' ?></td>
        <td class="row-actions">
          <?php if (count($members) > 1 && (int) $person['id'] === (int) ($authUser['id'] ?? 0)): ?>
            <form method="post" action="/app/famiglia/<?= (int) $person['id'] ?>/elimina" data-confirm="Uscire dalla famiglia condivisa?">
              <?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Esci</button>
            </form>
          <?php elseif (!empty($isOwner) && count($members) > 1): ?>
            <form method="post" action="/app/famiglia/<?= (int) $person['id'] ?>/elimina" data-confirm="Interrompere la condivisione con questo utente?">
              <?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Rimuovi</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>

  <?php if (!empty($isOwner) && !empty($outgoing)): ?>
    <h2 style="margin-top:18px">Inviti in attesa</h2>
    <table class="table">
      <thead><tr><th>Email</th><th>Scade</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($outgoing as $invite): ?>
        <tr>
          <td><?= e($invite['email']) ?></td>
          <td><?= e((string) $invite['expires_at']) ?></td>
          <td>
            <form method="post" action="/app/famiglia/inviti/<?= (int) $invite['id'] ?>/annulla">
              <?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Annulla</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</section>
