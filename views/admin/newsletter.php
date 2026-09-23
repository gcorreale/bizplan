<?php
$old = $old ?? [];
$subject = $old['subject'] ?? '';
$content = $old['content'] ?? '';
?>
<p class="muted">Il messaggio arriva solo agli utenti attivi che hanno scelto la newsletter, in registrazione o dal profilo. Destinatari attuali: <strong><?= (int) $recipients ?></strong>. L'invio procede a piccoli gruppi, così la pagina non va in timeout.</p>
<?php if (!empty($campaign)): ?>
<section class="card" style="margin-top:18px">
  <h2><?= e($campaign['subject']) ?></h2>
  <p class="muted">Inviate <?= (int) $campaign['sent'] ?> · non riuscite <?= (int) $campaign['failed'] ?> · in coda <?= (int) $campaign['pending'] ?> · su <?= (int) $campaign['total'] ?>.</p>
  <?php if ((int) $campaign['pending'] > 0): ?>
    <form id="nl-continue" method="post" action="/admin/newsletter/<?= (int) $campaign['id'] ?>/continua">
      <?= csrf_field() ?>
      <button class="btn btn-primary" type="submit">Continua invio</button>
    </form>
    <script>document.getElementById('nl-continue').submit();</script>
  <?php elseif ((int) $campaign['failed'] > 0): ?>
    <form method="post" action="/admin/newsletter/<?= (int) $campaign['id'] ?>/riprova">
      <?= csrf_field() ?>
      <button class="btn btn-ghost" type="submit">Riprova gli invii non riusciti</button>
    </form>
  <?php endif; ?>
</section>
<?php endif; ?>
<form class="form tpl-editor" method="post" action="/admin/newsletter" data-page-editor data-site-name="<?= e(setting('site_name', 'FamilyPlan')) ?>" data-site-tagline="<?= e(setting('site_tagline', '')) ?>" style="margin-top:18px">
  <?= csrf_field() ?>
  <div class="tpl-controls">
    <div class="field">
      <label for="newsletter-subject">Oggetto</label>
      <input id="newsletter-subject" name="subject" required maxlength="160" value="<?= e($subject) ?>" data-page-title>
    </div>
    <p class="muted">Scrivi nei blocchi. Il + aggiunge titolo, testo, elenco, immagine, slide o video. La barra formatta grassetto, corsivo, sottolineato, barrato, link e allineamento.</p>
    <div class="wp-canvas" data-page-blocks></div>
    <textarea name="content" hidden data-page-content><?= e($content) ?></textarea>
    <button class="btn btn-primary" type="submit">Invia agli iscritti</button>
  </div>
  <div class="tpl-preview-wrap">
    <p class="muted">Anteprima</p>
    <div class="tpl-preview" data-page-preview></div>
  </div>
</form>
<script type="application/json" id="fp-page-templates">[]</script>

<?php if (!empty($history)): ?>
<section class="card" style="margin-top:18px">
  <h2>Invii recenti</h2>
  <table class="table">
    <thead><tr><th>Data</th><th>Oggetto</th><th>Iscritti</th><th>Inviate</th></tr></thead>
    <tbody>
    <?php foreach ($history as $row): ?>
      <tr>
        <td><?= e((string) $row['created_at']) ?></td>
        <td><?= e((string) $row['subject']) ?></td>
        <td><?= (int) $row['recipients'] ?></td>
        <td><?= (int) $row['sent_count'] ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php endif; ?>
