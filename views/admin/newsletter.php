<?php
$old = $old ?? [];
$subject = $old['subject'] ?? '';
$content = $old['content'] ?? '';
$totals = $totals ?? ['campaigns' => 0, 'emails' => 0];
$tab = (string) ($tab ?? 'invio');
$subscribers = $subscribers ?? [];
$history = $history ?? [];
$when = static function (string $value): string {
    $ts = strtotime($value);

    return $ts ? date('d/m/Y H:i', $ts) : $value;
};
?>
<nav class="data-io-tabs" role="tablist" aria-label="Sezioni newsletter">
  <a class="data-io-tab<?= $tab === 'invio' ? ' is-active' : '' ?>" href="/admin/newsletter?tab=invio" role="tab" aria-selected="<?= $tab === 'invio' ? 'true' : 'false' ?>">Invio</a>
  <a class="data-io-tab<?= $tab === 'iscritti' ? ' is-active' : '' ?>" href="/admin/newsletter?tab=iscritti" role="tab" aria-selected="<?= $tab === 'iscritti' ? 'true' : 'false' ?>">Elenco iscritti</a>
  <a class="data-io-tab<?= $tab === 'storico' ? ' is-active' : '' ?>" href="/admin/newsletter?tab=storico" role="tab" aria-selected="<?= $tab === 'storico' ? 'true' : 'false' ?>">Storico invii</a>
</nav>

<div class="grid-3 nl-stats" style="margin-top:16px">
  <article class="card stat">
    <span class="muted">Iscritti ora</span>
    <b><?= (int) $recipients ?></b>
  </article>
  <article class="card stat">
    <span class="muted">Newsletter inviate</span>
    <b><?= (int) $totals['campaigns'] ?></b>
  </article>
  <article class="card stat">
    <span class="muted">Email consegnate</span>
    <b><?= (int) $totals['emails'] ?></b>
  </article>
</div>

<?php if ($tab === 'invio'): ?>
  <?php if (!empty($campaign)): ?>
  <section class="card" style="margin-bottom:16px">
    <h2><?= e($campaign['subject']) ?></h2>
    <p class="muted">Inviate <?= (int) $campaign['sent'] ?> · non riuscite <?= (int) $campaign['failed'] ?> · in coda <?= (int) $campaign['pending'] ?> · su <?= (int) $campaign['total'] ?>.</p>
    <p><a href="/admin/newsletter/<?= (int) $campaign['id'] ?>">Apri il dettaglio</a></p>
    <?php if ((int) $campaign['pending'] > 0): ?>
      <form id="nl-continue" method="post" action="/admin/newsletter/<?= (int) $campaign['id'] ?>/continua">
        <?= csrf_field() ?>
        <button class="btn btn-primary" type="submit"><?= icon('mail', 'btn-icon') ?> Continua invio</button>
      </form>
      <script>document.getElementById('nl-continue').submit();</script>
    <?php elseif ((int) $campaign['failed'] > 0): ?>
      <form method="post" action="/admin/newsletter/<?= (int) $campaign['id'] ?>/riprova">
        <?= csrf_field() ?>
        <button class="btn btn-ghost" type="submit"><?= icon('undo', 'btn-icon') ?> Riprova gli invii non riusciti</button>
      </form>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <section class="card">
    <h2>Nuovo messaggio</h2>
    <p class="muted">Arriva solo agli utenti attivi che hanno scelto la newsletter. L'invio procede a piccoli gruppi, così la pagina non va in timeout.</p>
    <form class="form tpl-editor" method="post" action="/admin/newsletter" data-page-editor data-site-name="<?= e(setting('site_name', 'FamilyPlan')) ?>" data-site-tagline="<?= e(setting('site_tagline', '')) ?>">
      <?= csrf_field() ?>
      <div class="tpl-controls">
        <div class="field">
          <label for="newsletter-subject">Oggetto</label>
          <input id="newsletter-subject" name="subject" required maxlength="160" value="<?= e($subject) ?>" data-page-title>
        </div>
        <div class="editor-mode-switch" data-editor-modes role="tablist" aria-label="Modalità editor">
          <button class="btn btn-ghost btn-sm is-on" type="button" data-editor-mode="blocks" role="tab" aria-selected="true">Blocchi</button>
          <button class="btn btn-ghost btn-sm" type="button" data-editor-mode="code" role="tab" aria-selected="false">Codice</button>
        </div>
        <p class="muted" data-editor-hint-blocks>Il + aggiunge un blocco. La barra formatta grassetto, corsivo, sottolineato, barrato, link e allineamento.</p>
        <p class="muted" data-editor-hint-code hidden>Incolla HTML libero. L’anteprima a destra si aggiorna mentre scrivi.</p>
        <div class="wp-canvas" data-page-blocks></div>
        <label class="field editor-code-field" data-editor-code-wrap hidden>
          <span>HTML</span>
          <textarea class="tpl-code editor-code" data-page-code rows="18" spellcheck="false" placeholder="&lt;p&gt;Incolla qui il codice HTML…&lt;/p&gt;"><?= e($content) ?></textarea>
        </label>
        <textarea name="content" hidden data-page-content><?= e($content) ?></textarea>
        <button class="btn btn-primary" type="submit"><?= icon('mail', 'btn-icon') ?> Invia agli iscritti</button>
      </div>
      <div class="tpl-preview-wrap">
        <p class="muted">Anteprima</p>
        <div class="tpl-preview" data-page-preview></div>
      </div>
    </form>
  </section>
  <script type="application/json" id="fp-page-templates">[]</script>
<?php elseif ($tab === 'iscritti'): ?>
  <section class="card">
    <div class="section-head">
      <h2>Elenco iscritti</h2>
      <span class="family-count"><?= count($subscribers) ?></span>
    </div>
    <p class="muted">Utenti attivi che hanno scelto di ricevere la newsletter dal profilo.</p>
    <?php if ($subscribers === []): ?>
      <p class="muted">Nessun iscritto al momento.</p>
    <?php else: ?>
      <table class="table">
        <thead><tr><th>Nome</th><th>Email</th></tr></thead>
        <tbody>
          <?php foreach ($subscribers as $person): ?>
            <tr>
              <td><?= e((string) ($person['name'] ?? '')) ?></td>
              <td><?= e((string) ($person['email'] ?? '')) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </section>
<?php else: ?>
  <section class="card">
    <div class="section-head">
      <h2>Storico invii</h2>
      <span class="family-count"><?= (int) $totals['campaigns'] ?></span>
    </div>
    <p class="muted">Ogni riga è una newsletter partita: oggetto, data e quante email sono uscite.</p>
    <?php if ($history === []): ?>
      <p class="muted">Nessuna newsletter inviata.</p>
    <?php else: ?>
      <div class="nl-list">
        <?php foreach ($history as $row):
          $failed = (int) ($row['failed'] ?? 0);
          $pending = (int) ($row['pending'] ?? 0);
        ?>
          <a class="nl-row" href="/admin/newsletter/<?= (int) $row['id'] ?>">
            <span>
              <strong><?= e((string) $row['subject']) ?></strong>
              <span class="nl-meta"><?= e($when((string) $row['created_at'])) ?> · <?= (int) $row['sent_count'] ?> inviate su <?= (int) $row['recipients'] ?><?php if ($failed > 0): ?> · <?= $failed ?> non riuscite<?php endif; ?><?php if ($pending > 0): ?> · <?= $pending ?> in coda<?php endif; ?></span>
            </span>
            <span class="family-role<?= $pending > 0 ? ' is-owner' : '' ?>"><?= $pending > 0 ? 'In corso' : ($failed > 0 ? 'Parziale' : 'Inviata') ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
<?php endif; ?>
