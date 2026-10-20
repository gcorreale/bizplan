<?php
$items = $items ?? [];
$today = $today ?? date('Y-m-d');
?>
<div class="page-action">
  <a class="btn btn-accent" href="/app/movimenti/nuovo?tipo=savings"><?= icon('plus', 'btn-icon') ?> Nuovo versamento</a>
</div>
<section class="card">
  <div class="section-head">
    <h2>Accantonato</h2>
    <p class="muted">Fino a oggi <?= e(money((float) ($total ?? 0))) ?></p>
  </div>
  <p class="muted">Qui ci sono i movimenti di tipo Salvadanaio. Non entrano nelle uscite. Quelli con data già arrivata sono stati tolti dal saldo disponibile; una data futura resta fuori finché quel giorno non arriva.</p>
</section>

<section class="card" style="margin-top:18px">
  <h2>Versamenti</h2>
  <?php if ($items === []): ?>
    <p class="muted">Nessun versamento. <a href="/app/movimenti/nuovo?tipo=savings">Registra il primo</a>.</p>
  <?php else: ?>
  <table class="table">
    <thead>
      <tr>
        <th>Data</th>
        <th>Descrizione</th>
        <th>Chi</th>
        <th>Conto</th>
        <th>Importo</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($items as $tx): ?>
      <tr>
        <td><?= e($tx['occurred_on']) ?><?php if (($tx['occurred_on'] ?? '') > $today): ?> <span class="tx-badge">Prevista</span><?php endif; ?></td>
        <td><?= e($tx['description'] ?: $tx['category_name'] ?: 'Salvadanaio') ?><?php if ((int) ($tx['hide_from_family'] ?? 0) === 1): ?> <span class="tx-badge">Nascosto</span><?php endif; ?></td>
        <td><?= e($tx['owner_name'] ?? '') ?></td>
        <td><?= e($tx['account_name'] ?? '') ?></td>
        <td><?= e(movement_amount_prefix('savings')) ?><?= e(money((float) $tx['amount'])) ?></td>
        <td>
          <?php if ((int) $tx['user_id'] === (int) ($authUser['id'] ?? 0)): ?>
          <div class="row-actions">
            <a class="btn btn-ghost btn-sm" href="/app/movimenti/<?= (int) $tx['id'] ?>"><?= icon('pencil', 'btn-icon') ?> Modifica</a>
            <form method="post" action="/app/movimenti/<?= (int) $tx['id'] ?>/elimina" data-confirm="Eliminare questo versamento?">
              <?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit"><?= icon('trash', 'btn-icon') ?> Elimina</button>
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
