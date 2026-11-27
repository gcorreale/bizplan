<?php
$invite = $invite ?? null;
$token = (string) ($token ?? '');
$mine = $invite !== null && strtolower((string) ($invite['email'] ?? '')) === strtolower((string) ($authUser['email'] ?? ''));
?>
<section class="card">
  <p><a href="/app/azienda">← Azienda</a></p>
  <h2>Invito all'azienda</h2>
  <?php if ($invite === null): ?>
    <p class="muted">Non c'è un invito da mostrare. Gli inviti in attesa sono elencati in Azienda.</p>
  <?php elseif (!$mine): ?>
    <p>Questo invito è per <strong><?= e((string) $invite['email']) ?></strong>. Esci e accedi con quell'account per accettare o rifiutare.</p>
  <?php else: ?>
    <p class="lede">Se accetti, calendario, spese e budget si sommano con l'azienda di chi ti ha invitato. I conti restano tuoi. Puoi uscire in qualsiasi momento.</p>
    <div class="row-actions">
      <form method="post" action="/app/azienda/invito/accetta">
        <?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <button class="btn btn-primary" type="submit"><?= icon('check', 'btn-icon') ?> Accetta</button>
      </form>
      <form method="post" action="/app/azienda/invito/rifiuta">
        <?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <button class="btn btn-ghost" type="submit">Rifiuta</button>
      </form>
    </div>
  <?php endif; ?>
</section>
