<?php
/** @var array<string, mixed> $config */
$config = is_array($config ?? null) ? $config : [];
$canEdit = !empty($canEditConfig);
$enc = (string) ($config['smtp_encryption'] ?? 'tls');
?>
<section class="card">
  <div class="section-head">
    <div>
      <p class="eyebrow">Azienda</p>
      <h2>Configurazione</h2>
      <p class="muted">Casella email aziendale (opzionale) e preferenze di visualizzazione. Se SMTP è vuoto si usa quello di sistema.</p>
    </div>
  </div>

  <?php if (!$canEdit): ?>
    <p class="muted">Solo il referente può modificare la configurazione.</p>
  <?php else: ?>
    <form class="form" method="post" action="/app/azienda/configurazione">
      <?= csrf_field() ?>

      <h3 style="margin-top:0">Email aziendale</h3>
      <p class="muted">Compila solo se vuoi inviare con una casella diversa da quella globale del sistema.</p>
      <div class="grid-2">
        <div class="field">
          <label for="cfg-from-email">From email</label>
          <input id="cfg-from-email" type="email" name="company_email" value="<?= e((string) ($config['company_email'] ?? '')) ?>" placeholder="es. info@azienda.it" autocomplete="off">
        </div>
        <div class="field">
          <label for="cfg-from-name">From name</label>
          <input id="cfg-from-name" name="smtp_from_name" value="<?= e((string) ($config['smtp_from_name'] ?? '')) ?>" placeholder="Nome visualizzato" maxlength="120">
        </div>
        <div class="field">
          <label for="cfg-smtp-host">SMTP host</label>
          <input id="cfg-smtp-host" name="smtp_host" value="<?= e((string) ($config['smtp_host'] ?? '')) ?>" placeholder="smtp.esempio.it" autocomplete="off">
        </div>
        <div class="field">
          <label for="cfg-smtp-port">Porta</label>
          <input id="cfg-smtp-port" name="smtp_port" value="<?= e((string) ($config['smtp_port'] ?? '587')) ?>" inputmode="numeric">
        </div>
        <div class="field">
          <label for="cfg-smtp-user">Utente</label>
          <input id="cfg-smtp-user" name="smtp_user" value="<?= e((string) ($config['smtp_user'] ?? '')) ?>" autocomplete="off">
        </div>
        <div class="field">
          <label for="cfg-smtp-pass">Password (lascia vuoto per non cambiare)</label>
          <input id="cfg-smtp-pass" type="password" name="smtp_pass" value="" autocomplete="new-password" placeholder="<?= trim((string) ($config['smtp_pass'] ?? '')) !== '' ? '••••••••' : '' ?>">
        </div>
        <div class="field">
          <label for="cfg-smtp-enc">Cifratura</label>
          <select id="cfg-smtp-enc" name="smtp_encryption">
            <?php foreach (['tls', 'ssl', 'none'] as $opt): ?>
              <option value="<?= e($opt) ?>" <?= $enc === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field" style="display:flex;align-items:flex-end">
          <label class="check">
            <input type="checkbox" name="clear_smtp_pass" value="1">
            Cancella password SMTP salvata
          </label>
        </div>
      </div>

      <h3>Rubrica</h3>
      <label class="check">
        <input type="checkbox" name="show_birthdays" value="1" <?= !empty($config['show_birthdays']) ? 'checked' : '' ?>>
        Visualizza compleanni
      </label>
      <p class="muted">Se attivo, in Rubrica compare l’icona torta accanto ai contatti con data di nascita.</p>

      <h3>Magazzino</h3>
      <label class="check">
        <input type="checkbox" name="warehouse_auto_unload" value="1" <?= !isset($config['warehouse_auto_unload']) || !empty($config['warehouse_auto_unload']) ? 'checked' : '' ?>>
        Scarica automaticamente il magazzino da DDT confermato o da fattura emessa senza DDT
      </label>
      <p class="muted">Ogni quantità esce una sola volta. L’annullamento del DDT storna lo scarico. Se la giacenza non basta, il documento si salva comunque e compare un avviso.</p>

      <div class="form-actions" style="margin-top:18px">
        <button class="btn btn-primary" type="submit">Salva configurazione</button>
      </div>
    </form>
  <?php endif; ?>
</section>
