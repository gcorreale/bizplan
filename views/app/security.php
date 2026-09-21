<?php
$enabled = !empty($authUser['twofa_enabled']);
$secret = $pendingSecret ?? null;
$backup = $flashes['backup_codes'] ?? [];
?>
<section class="card">
  <p>L'autenticazione a due fattori protegge l'account anche se la password viene sottratta. Usa Google Authenticator, Authy o 1Password.</p>
  <?php if ($enabled): ?>
    <p><strong>2FA attiva.</strong></p>
    <form class="form" method="post" action="/app/sicurezza/2fa/disattiva" data-confirm="Disattivare la 2FA?">
      <?= csrf_field() ?>
      <div class="field"><label>Password attuale</label><input type="password" name="password" required></div>
      <button class="btn btn-danger" type="submit">Disattiva 2FA</button>
    </form>
  <?php elseif ($secret): ?>
    <p>Inserisci questa chiave nell'app authenticator:</p>
    <p class="secret"><?= e(trim(chunk_split($secret, 4, ' '))) ?></p>
    <p class="muted mono"><?= e(otpauth_uri($secret, $authUser['email'] ?? '')) ?></p>
    <button class="btn btn-ghost btn-sm" type="button" data-copy="<?= e($secret) ?>">Copia chiave</button>
    <form class="form" method="post" action="/app/sicurezza/2fa/conferma" style="margin-top:16px">
      <?= csrf_field() ?>
      <div class="field"><label>Codice a 6 cifre</label><input name="code" required inputmode="numeric" autocomplete="one-time-code"></div>
      <button class="btn btn-primary" type="submit">Attiva</button>
    </form>
  <?php else: ?>
    <form method="post" action="/app/sicurezza/2fa"><?= csrf_field() ?>
      <button class="btn btn-primary" type="submit">Configura 2FA</button>
    </form>
  <?php endif; ?>
</section>
<?php if (!empty($backup)): ?>
  <section class="card" style="margin-top:18px">
    <h2>Codici di recupero</h2>
    <p>Conservali offline. Ogni codice è monouso.</p>
    <ul>
      <?php foreach ($backup as $code): ?><li class="mono"><?= e($code) ?></li><?php endforeach; ?>
    </ul>
  </section>
<?php endif; ?>
