<?php
$result = is_array($result ?? null) ? $result : null;
?>
<section class="card">
  <p><a href="/app/rubrica">← Rubrica</a></p>
  <h2>Importa CSV</h2>
  <p class="muted">Colonne: ragione_sociale, nome, cognome, tipo (azienda/privato/pa), partita_iva, codice_fiscale, indirizzo, cap, comune, provincia, nazione, email, pec, codice_sdi. Separatore ; oppure ,.</p>
  <form class="form" method="post" action="/app/rubrica/csv" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <div class="field">
      <label for="csv-file">File CSV</label>
      <input id="csv-file" type="file" name="csv" accept=".csv,text/csv" required>
    </div>
    <label class="check">
      <input type="checkbox" name="shared_with_family" value="1" checked>
      Condividi con l’azienda
    </label>
    <div class="form-actions">
      <button class="btn btn-primary" type="submit">Importa</button>
    </div>
  </form>
  <?php if ($result !== null): ?>
    <p>Importati <?= (int) ($result['imported'] ?? 0) ?>, saltati <?= (int) ($result['skipped'] ?? 0) ?>.</p>
    <?php if (!empty($result['errors']) && is_array($result['errors'])): ?>
      <ul>
        <?php foreach ($result['errors'] as $err): ?>
          <li><?= e((string) $err) ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  <?php endif; ?>
  <form class="form" method="post" action="/app/rubrica/vies">
    <?= csrf_field() ?>
    <h3>Verifica VIES (facoltativa)</h3>
    <p class="muted">Servizio gratuito della Commissione europea. Non sostituisce il controllo del carattere di controllo italiano.</p>
    <input type="hidden" name="back" value="/app/rubrica/csv">
    <div class="grid-2">
      <div class="field">
        <label for="vies-country">Paese</label>
        <input id="vies-country" name="country" maxlength="2" value="IT">
      </div>
      <div class="field">
        <label for="vies-vat">Partita IVA</label>
        <input id="vies-vat" name="vat_number" maxlength="28">
      </div>
    </div>
    <button class="btn btn-ghost" type="submit">Verifica su VIES</button>
  </form>
</section>
