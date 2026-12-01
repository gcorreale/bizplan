<?php
$newsletter = $newsletter ?? [];
$status = $status ?? ['sent' => 0, 'failed' => 0, 'pending' => 0, 'total' => 0];
$people = $people ?? [];
$labels = ['sent' => 'Inviata', 'failed' => 'Non riuscita', 'pending' => 'In coda'];
$when = static function (?string $value): string {
    if ($value === null || $value === '') {
        return '—';
    }
    $ts = strtotime($value);

    return $ts ? date('d/m/Y H:i', $ts) : $value;
};
?>
<p><a href="/admin/newsletter?tab=storico">← Storico invii</a></p>
<section class="card">
  <h2><?= e((string) ($newsletter['subject'] ?? '')) ?></h2>
  <p class="muted">Inviata il <?= e($when((string) ($newsletter['created_at'] ?? ''))) ?>.</p>
  <div class="grid-3 nl-stats">
    <article class="stat">
      <span class="muted">Email inviate</span>
      <b><?= (int) $status['sent'] ?></b>
    </article>
    <article class="stat">
      <span class="muted">Non riuscite</span>
      <b><?= (int) $status['failed'] ?></b>
    </article>
    <article class="stat">
      <span class="muted">In coda</span>
      <b><?= (int) $status['pending'] ?></b>
    </article>
  </div>
  <p class="muted">Destinatari di questo invio: <?= (int) $status['total'] ?>.</p>
  <?php if ((int) $status['pending'] > 0): ?>
    <form method="post" action="/admin/newsletter/<?= (int) $newsletter['id'] ?>/continua">
      <?= csrf_field() ?>
      <button class="btn btn-primary" type="submit"><?= icon('mail', 'btn-icon') ?> Continua invio</button>
    </form>
  <?php elseif ((int) $status['failed'] > 0): ?>
    <form method="post" action="/admin/newsletter/<?= (int) $newsletter['id'] ?>/riprova">
      <?= csrf_field() ?>
      <button class="btn btn-ghost" type="submit"><?= icon('undo', 'btn-icon') ?> Riprova gli invii non riusciti</button>
    </form>
  <?php endif; ?>
</section>

<section class="card" style="margin-top:16px">
  <h2>Messaggio inviato</h2>
  <iframe class="nl-mail" title="Contenuto della newsletter" sandbox srcdoc="<?= e((string) ($newsletter['body_html'] ?? '')) ?>"></iframe>
</section>

<section class="card" style="margin-top:16px">
  <h2>Destinatari</h2>
  <?php if ($people === []): ?>
    <p class="muted">Nessun destinatario registrato.</p>
  <?php else: ?>
    <table class="table">
      <thead><tr><th>Email</th><th>Stato</th><th>Inviata il</th></tr></thead>
      <tbody>
      <?php foreach ($people as $person): ?>
        <tr>
          <td><?= e((string) $person['email']) ?></td>
          <td><?= e($labels[(string) $person['status']] ?? (string) $person['status']) ?></td>
          <td><?= e($when(isset($person['sent_at']) ? (string) $person['sent_at'] : null)) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</section>
