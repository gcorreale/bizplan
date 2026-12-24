<?php
$items = $items ?? [];
$today = $today ?? date('Y-m-d');
?>
<div class="page-action">
  <a class="btn btn-ghost" href="/app/movimenti/nuovo?tipo=withdrawal"><?= icon('undo', 'btn-icon') ?> Nuovo prelievo</a>
  <a class="btn btn-accent" href="/app/movimenti/nuovo?tipo=savings"><?= icon('plus', 'btn-icon') ?> Nuovo versamento</a>
</div>
<section class="card">
  <div class="section-head">
    <h2>Accantonato</h2>
    <p class="muted">Fino a oggi <?= e(money((float) ($total ?? 0))) ?></p>
  </div>
  <p class="muted">Un versamento toglie l’importo dal conto e lo mette qui, senza contarlo come uscita. Un prelievo lo rimette su un conto, oppure lo sposta in contanti: in quel caso non torna nel saldo di nessun conto. Una data futura resta fuori finché quel giorno non arriva.</p>
</section>

<section class="card" style="margin-top:18px">
  <h2>Movimenti</h2>
  <?php if ($items === []): ?>
    <p class="muted">Nessun movimento. <a href="/app/movimenti/nuovo?tipo=savings">Registra un versamento</a> oppure <a href="/app/movimenti/nuovo?tipo=withdrawal">un prelievo</a>.</p>
  <?php else: ?>
  <table class="table">
    <thead>
      <tr>
        <th>Data</th>
        <th>Descrizione</th>
        <th>Tipo</th>
        <th>Chi</th>
        <th>Conto</th>
        <th>Importo</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($items as $tx):
      $withdrawal = (string) ($tx['type'] ?? '') === 'withdrawal';
    ?>
      <tr>
        <td><?= e($tx['occurred_on']) ?><?php if (($tx['occurred_on'] ?? '') > $today): ?> <span class="tx-badge">Prevista</span><?php endif; ?></td>
        <td><?= e($tx['description'] ?: ($withdrawal ? 'Prelievo' : 'Salvadanaio')) ?><?php if ((int) ($tx['hide_from_family'] ?? 0) === 1): ?> <span class="tx-badge">Nascosto</span><?php endif; ?></td>
        <td><?= e(movement_label((string) $tx['type'])) ?></td>
        <td><?= e($tx['owner_name'] ?? '') ?></td>
        <td><?= e(movement_place($tx)) ?></td>
        <td class="<?= $withdrawal ? 'amt-out' : 'amt-in' ?>"><?= $withdrawal ? '−' : '+' ?><?= e(money((float) $tx['amount'])) ?></td>
        <td>
          <?php if ((int) $tx['user_id'] === (int) ($authUser['id'] ?? 0)): ?>
          <div class="row-actions list-row-actions">
            <a class="btn btn-ghost btn-sm btn-icon-only" href="/app/movimenti/<?= (int) $tx['id'] ?>" title="Modifica" aria-label="Modifica"><?= icon('pencil', 'btn-icon') ?></a>
            <form method="post" action="/app/movimenti/<?= (int) $tx['id'] ?>/elimina" data-confirm="<?= $withdrawal ? 'Eliminare questo prelievo?' : 'Eliminare questo versamento?' ?>">
              <?= csrf_field() ?><button class="btn btn-ghost btn-sm btn-icon-only" type="submit" title="Elimina" aria-label="Elimina"><?= icon('trash', 'btn-icon') ?></button>
            </form>
          </div>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>
