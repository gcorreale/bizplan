<?php
$company = is_array($company ?? null) ? $company : [];
$fiscal = is_array($fiscal ?? null) ? $fiscal : [];
$quota = is_array($quota ?? null) ? $quota : [];
$recipient = (string) ($recipient ?? 'JKKZDGR');
?>
<section class="card">
  <p><a href="/app/fatture">← Fatture</a></p>
  <h2>Fatturazione elettronica SDI</h2>
  <p>Codice destinatario da registrare sul portale Fatture e Corrispettivi dell’Agenzia delle Entrate: <strong><?= e($recipient) ?></strong></p>
  <ol>
    <li>Accedi al portale Fatture e Corrispettivi con SPID, CIE o CNS.</li>
    <li>Apri la sezione per il codice destinatario / intermediario delle fatture elettroniche.</li>
    <li>Inserisci il codice <strong><?= e($recipient) ?></strong> indicato da OpenAPI, così le fatture passive arrivano in BizPlan.</li>
  </ol>
  <?php if (!empty($isOwner)): ?>
    <h3>Partita IVA</h3>
    <p>Stato: <?= e((string) ($company['vat_status'] ?? 'nessuna richiesta')) ?> · <?= e((string) ($company['vat_number'] ?? ($fiscal['vat_number'] ?? ''))) ?></p>
    <form class="form" method="post" action="/app/fatture/sdi/piva">
      <?= csrf_field() ?>
      <div class="field"><label>Partita IVA</label><input name="vat_number" value="<?= e((string) ($company['vat_number'] ?? ($fiscal['vat_number'] ?? ''))) ?>" required></div>
      <div class="field"><label>Email per OpenAPI</label><input type="email" name="notify_email" value="<?= e((string) ($company['notify_email'] ?? '')) ?>" required></div>
      <button class="btn btn-primary" type="submit">Chiedi approvazione</button>
    </form>
    <?php if ((string) ($company['vat_status'] ?? '') === 'approved'): ?>
      <form method="post" action="/app/fatture/sdi/registra">
        <?= csrf_field() ?>
        <button class="btn btn-accent" type="submit">Registra l’azienda su OpenAPI</button>
      </form>
    <?php endif; ?>
  <?php endif; ?>
  <p>Quota mese: <?= (int) ($quota['used'] ?? 0) ?> / <?= (int) ($quota['quota'] ?? 0) ?></p>
  <p><a href="/app/fatture/passive">Fatture passive ricevute</a></p>
</section>
