<section class="card">
  <form class="form" method="post" action="/admin/account">
    <?= csrf_field() ?>
    <div class="field"><label>Nome</label><input name="name" required value="<?= e($authAdmin['name'] ?? '') ?>"></div>
    <div class="field"><label>Email</label><input value="<?= e($authAdmin['email'] ?? '') ?>" disabled></div>
    <div class="field"><label>Nuova password (min. 12)</label><input type="password" name="password" minlength="12" autocomplete="new-password"></div>
    <div class="field"><label>Conferma</label><input type="password" name="password_confirmation" autocomplete="new-password"></div>
    <button class="btn btn-primary" type="submit">Salva account</button>
  </form>
</section>
<?php $secret = $pendingSecret ?? null; $backup = $flashes['backup_codes'] ?? []; ?>
<section class="card" style="margin-top:18px">
  <h2>2FA amministratore</h2>
  <?php if (!empty($authAdmin['twofa_enabled'])): ?>
    <p>2FA già attiva su questo account.</p>
  <?php elseif ($secret): ?>
    <p class="secret"><?= e(trim(chunk_split($secret, 4, ' '))) ?></p>
    <p class="muted mono"><?= e(otpauth_uri($secret, $authAdmin['email'] ?? 'admin')) ?></p>
    <form class="form" method="post" action="/admin/account/2fa/conferma">
      <?= csrf_field() ?>
      <div class="field"><label>Codice</label><input name="code" required></div>
      <button class="btn btn-primary" type="submit">Attiva 2FA</button>
    </form>
  <?php else: ?>
    <form method="post" action="/admin/account/2fa"><?= csrf_field() ?>
      <button class="btn btn-accent" type="submit">Configura 2FA</button>
    </form>
  <?php endif; ?>
</section>
<?php if (!empty($backup)): ?>
  <section class="card" style="margin-top:18px">
    <h2>Codici di recupero</h2>
    <ul><?php foreach ($backup as $code): ?><li class="mono"><?= e($code) ?></li><?php endforeach; ?></ul>
  </section>
<?php endif; ?>
