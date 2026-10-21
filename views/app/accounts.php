<?php
$types = [
    'checking' => 'Conto corrente',
    'savings' => 'Risparmio',
    'cash' => 'Contanti',
    'credit' => 'Carta',
    'other' => 'Altro',
];
?>
<section class="card">
  <div class="section-head">
    <h2>I tuoi conti</h2>
    <a class="btn btn-primary" href="/app/conti/nuovo"><?= icon('plus', 'btn-icon') ?> Aggiungi conto</a>
  </div>
  <p class="muted">Il saldo corrente è quello di oggi. Un movimento con data futura resta fuori finché quel giorno non arriva. I versamenti nel salvadanaio sono già stati tolti e non contano come uscite. Un prelievo verso un conto rientra nel saldo; un prelievo in contanti no. Dalla modifica del conto puoi aggiornare il saldo iniziale e il saldo corrente.</p>
  <?php $showBalance = (int) ($authUser['show_balance'] ?? 1) === 1; ?>
  <?php if (!$showBalance): ?><p class="muted">Visualizza saldo è disattivato nel profilo: gli importi dei conti restano nascosti.</p><?php endif; ?>
  <?php if (empty($rows)): ?>
    <p class="muted">Nessun conto ancora. Aggiungine uno per registrare i movimenti.</p>
  <?php else: ?>
  <table class="table">
    <thead>
      <tr><th>Colore</th><th>Nome</th><th>Tipo</th><th>Saldo iniziale</th><th>Saldo corrente</th><th></th></tr>
    </thead>
    <tbody>
    <?php foreach ($rows as $row): $a = $row['account']; ?>
      <tr>
        <td><span class="cat-swatch" style="background: <?= e($a['color']) ?>" title="<?= e($a['color']) ?>"></span></td>
        <td>
          <?= e($a['name']) ?>
          <?php if ((int) $a['is_archived'] === 1): ?><br><span class="muted">Archiviato</span><?php endif; ?>
        </td>
        <td><?= e($types[$a['type']] ?? $a['type']) ?></td>
        <td><?= !empty($showBalance) ? e(money((float) $a['opening_balance'], (string) $a['currency'])) : '—' ?></td>
        <td><?= !empty($showBalance) ? e(money((float) $row['balance'], (string) $a['currency'])) : '—' ?></td>
        <td class="row-actions">
          <a class="icon-action" href="/app/conti/<?= (int) $a['id'] ?>" aria-label="Modifica <?= e($a['name']) ?>" title="Modifica"><?= icon('pencil') ?></a>
          <form method="post" action="/app/conti/<?= (int) $a['id'] ?>/elimina" data-confirm="Eliminare questo conto?">
            <?= csrf_field() ?>
            <button class="icon-action icon-action-danger" type="submit" aria-label="Elimina <?= e($a['name']) ?>" title="Elimina"><?= icon('trash') ?></button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>
