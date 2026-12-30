<?php
$enabled = !empty($enabled);
$environment = (string) ($environment ?? 'sandbox');
$plans = is_array($plans ?? null) ? $plans : [];
$companies = is_array($companies ?? null) ? $companies : [];
$households = is_array($households ?? null) ? $households : [];
$audit = is_array($audit ?? null) ? $audit : [];
$usage = is_array($usage ?? null) ? $usage : ['companies' => [], 'total_count' => 0, 'total_cost' => '0.00'];
$scopesSandbox = is_array($scopesSandbox ?? null) ? $scopesSandbox : [];
$scopesProduction = is_array($scopesProduction ?? null) ? $scopesProduction : [];
?>
<div class="stack">
  <section class="card">
    <h2>Fatturazione elettronica SDI</h2>
    <p class="muted">Intermediario OpenAPI. Il servizio è spento di default: nessuna chiamata parte e gli utenti continuano a scaricare l’XML.</p>
    <?php if (!empty($expiryWarning)): ?>
      <p class="alert-banner"><?= e((string) $expiryWarning) ?></p>
    <?php endif; ?>
    <?php if ($enabled && (int) ($pending ?? 0) > 0): ?>
      <p class="alert-banner">Ci sono <?= (int) $pending ?> invii in attesa di esito.</p>
    <?php endif; ?>
    <form class="form" method="post" action="/admin/sdi">
      <?= csrf_field() ?>
      <label class="check"><input type="checkbox" name="sdi_enabled" value="1" <?= $enabled ? 'checked' : '' ?> <?= empty($verified) && !$enabled ? 'disabled' : '' ?>> Servizio SDI attivo</label>
      <?php if (empty($verified)): ?>
        <p class="muted">L’attivazione è consentita solo dopo una verifica di connessione riuscita. Salva prima il token, poi usa Verifica connessione.</p>
      <?php endif; ?>

      <div class="field">
        <label>Ambiente</label>
        <select name="sdi_environment">
          <option value="sandbox" <?= $environment !== 'production' ? 'selected' : '' ?>>Sandbox (test.sdi.openapi.it)</option>
          <option value="production" <?= $environment === 'production' ? 'selected' : '' ?>>Produzione (sdi.openapi.it)</option>
        </select>
      </div>
      <label class="check"><input type="checkbox" name="confirm_production" value="1"> Confermo il passaggio o l’uso dell’ambiente Produzione</label>

      <div class="field">
        <label>Token Bearer Sandbox <?= $tokenSandboxLast4 !== '' ? '(salvato, ultime 4: ' . e((string) $tokenSandboxLast4) . ')' : '' ?></label>
        <input type="password" name="sdi_token_sandbox" autocomplete="new-password" placeholder="<?= $tokenSandboxLast4 !== '' ? 'Lascia vuoto per non cambiare' : '' ?>">
      </div>
      <div class="field">
        <label>Scadenza token Sandbox (facoltativa)</label>
        <input type="date" name="sdi_expires_sandbox" value="<?= e((string) ($expiresSandbox ?? '')) ?>">
      </div>
      <div class="field">
        <label>Token Bearer Produzione <?= $tokenProductionLast4 !== '' ? '(salvato, ultime 4: ' . e((string) $tokenProductionLast4) . ')' : '' ?></label>
        <input type="password" name="sdi_token_production" autocomplete="new-password" placeholder="<?= $tokenProductionLast4 !== '' ? 'Lascia vuoto per non cambiare' : '' ?>">
      </div>
      <div class="field">
        <label>Scadenza token Produzione (facoltativa)</label>
        <input type="date" name="sdi_expires_production" value="<?= e((string) ($expiresProduction ?? '')) ?>">
      </div>

      <div class="field">
        <label>Codice destinatario</label>
        <input name="sdi_recipient_code" maxlength="7" value="<?= e((string) ($recipient ?? 'JKKZDGR')) ?>">
      </div>
      <label class="check"><input type="checkbox" name="sdi_apply_signature" value="1" <?= !empty($applySignature) ? 'checked' : '' ?>> Firma digitale predefinita</label>
      <label class="check"><input type="checkbox" name="sdi_apply_legal_storage" value="1" <?= !empty($applyLegalStorage) ? 'checked' : '' ?>> Conservazione a norma predefinita</label>
      <label class="check"><input type="checkbox" name="sdi_receive_passive" value="1" <?= !empty($receivePassive) ? 'checked' : '' ?>> Ricezione fatture passive</label>
      <div class="field">
        <label>Quota mensile predefinita per azienda</label>
        <input name="sdi_monthly_quota" inputmode="numeric" value="<?= e((string) ($monthlyQuota ?? '50')) ?>">
      </div>
      <div class="field">
        <label>Tetto mensile globale</label>
        <input name="sdi_monthly_cap" inputmode="numeric" value="<?= e((string) ($monthlyCap ?? '500')) ?>">
      </div>
      <div class="field">
        <label>Costo unitario stimato (€)</label>
        <input name="sdi_unit_cost" inputmode="decimal" value="<?= e((string) ($unitCost ?? '0.10')) ?>">
      </div>
      <button class="btn btn-primary" type="submit">Salva impostazioni</button>
    </form>
  </section>

  <section class="card">
    <h3>Verifica connessione</h3>
    <p class="muted">Chiama in sola lettura <code>GET /business_registry_configurations</code> sull’ambiente selezionato. Stato: <?= !empty($verified) ? 'verificata' : 'non verificata' ?><?= !empty($verifiedAt) ? ' · ' . e((string) $verifiedAt) : '' ?>.</p>
    <form method="post" action="/admin/sdi/verifica">
      <?= csrf_field() ?>
      <button class="btn btn-accent" type="submit">Verifica connessione</button>
    </form>
  </section>

  <section class="card">
    <h3>Callback</h3>
    <p>URL: <code><?= e((string) ($callbackUrl ?? '')) ?></code></p>
    <p>Segreto (ultime 4): <?= e((string) ($callbackLast4 ?? '')) ?></p>
    <p class="muted">OpenAPI invia l’header indicato in <code>auth_header</code>. Il valore completo non viene mostrato.</p>
    <form method="post" action="/admin/sdi/segreto">
      <?= csrf_field() ?>
      <button class="btn btn-ghost" type="submit" data-confirm="Rigenerare il segreto di callback? Le aziende già registrate vanno riconfigurate.">Rigenera segreto</button>
    </form>
  </section>

  <section class="card">
    <h3>Dati obbligatori OpenAPI</h3>
    <ul>
      <li><code>fiscal_id</code> come stringa, senza prefisso IT; partita IVA ed email sono univoche su tutta la piattaforma.</li>
      <li>Registrare la BusinessRegistryConfiguration con nome, email, <code>apply_signature</code> e <code>apply_legal_storage</code>.</li>
      <li>Registrare una sola ApiConfiguration per <code>fiscal_id</code> con callback, <code>auth_header</code> e campo <code>data</code>.</li>
      <li>Per le fatture passive registrare il codice destinatario <?= e((string) ($recipient ?? 'JKKZDGR')) ?> sul portale dell’Agenzia delle Entrate.</li>
      <li>Dall’1 gennaio 2027 la conservazione a norma costa 30 € all’anno per fiscal_id. In Sandbox la conservazione non è attiva.</li>
      <li>Le fatture PA vengono firmate automaticamente da OpenAPI.</li>
    </ul>
    <h4>Scope Sandbox da assegnare al token</h4>
    <ul><?php foreach ($scopesSandbox as $scope): ?><li><code><?= e((string) $scope) ?></code></li><?php endforeach; ?></ul>
    <h4>Scope Produzione da assegnare al token</h4>
    <ul><?php foreach ($scopesProduction as $scope): ?><li><code><?= e((string) $scope) ?></code></li><?php endforeach; ?></ul>
  </section>

  <section class="card">
    <h3>Piani</h3>
    <?php foreach ($plans as $plan): ?>
      <form class="form" method="post" action="/admin/sdi/piano">
        <?= csrf_field() ?>
        <input type="hidden" name="account_profile_id" value="<?= (int) $plan['id'] ?>">
        <p><strong><?= e((string) $plan['name']) ?></strong></p>
        <label class="check"><input type="checkbox" name="enabled" value="1" <?= !empty($plan['enabled']) ? 'checked' : '' ?>> Abilita SDI per questo piano</label>
        <div class="field"><label>Quota mensile (vuoto = predefinita)</label><input name="monthly_quota" value="<?= e((string) ($plan['monthly_quota'] ?? '')) ?>"></div>
        <button class="btn btn-ghost" type="submit">Salva piano</button>
      </form>
    <?php endforeach; ?>
  </section>

  <section class="card">
    <h3>Aziende</h3>
    <form class="form" method="post" action="/admin/sdi/azienda">
      <?= csrf_field() ?>
      <div class="field">
        <label>Azienda</label>
        <select name="household_id">
          <?php foreach ($households as $house): ?>
            <option value="<?= (int) $house['id'] ?>"><?= e((string) $house['name']) ?> (#<?= (int) $house['id'] ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <label class="check"><input type="checkbox" name="enabled" value="1"> Abilita</label>
      <label class="check"><input type="checkbox" name="apply_signature" value="1"> Firma personalizzata</label>
      <label class="check"><input type="checkbox" name="apply_legal_storage" value="1"> Conservazione personalizzata</label>
      <label class="check"><input type="checkbox" name="receive_passive" value="1" checked> Ricezione passive</label>
      <div class="field"><label>Quota mensile</label><input name="monthly_quota"></div>
      <button class="btn btn-ghost" type="submit">Salva azienda</button>
    </form>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Azienda</th><th>P. IVA</th><th>Stato</th><th>Abilitata</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($companies as $company): ?>
          <tr>
            <td><?= e((string) ($company['household_name'] ?? '')) ?> (#<?= (int) $company['household_id'] ?>)</td>
            <td><?= e((string) ($company['vat_number'] ?? '')) ?></td>
            <td><?= e((string) ($company['vat_status'] ?? '')) ?></td>
            <td><?= (int) ($company['enabled'] ?? 0) === 1 ? 'sì' : 'no' ?></td>
            <td>
              <?php if ((string) ($company['vat_status'] ?? '') === 'pending'): ?>
                <form method="post" action="/admin/sdi/approva-piva">
                  <?= csrf_field() ?>
                  <input type="hidden" name="household_id" value="<?= (int) $company['household_id'] ?>">
                  <button class="btn btn-primary btn-sm" type="submit">Approva P. IVA</button>
                </form>
              <?php endif; ?>
              <?php if ((string) ($company['vat_status'] ?? '') === 'approved'): ?>
                <form method="post" action="/admin/sdi/registra">
                  <?= csrf_field() ?>
                  <input type="hidden" name="household_id" value="<?= (int) $company['household_id'] ?>">
                  <button class="btn btn-ghost btn-sm" type="submit">Registra su OpenAPI</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="card">
    <h3>Consumi del mese</h3>
    <p>Totale: <?= (int) ($usage['total_count'] ?? 0) ?> · costo stimato € <?= e((string) ($usage['total_cost'] ?? '0.00')) ?></p>
    <ul>
      <?php foreach (($usage['companies'] ?? []) as $row): ?>
        <li>Azienda #<?= (int) $row['household_id'] ?>: <?= (int) $row['qty'] ?> · € <?= e((string) $row['cost']) ?></li>
      <?php endforeach; ?>
    </ul>
  </section>

  <section class="card">
    <h3>Registro modifiche</h3>
    <ul>
      <?php foreach ($audit as $row): ?>
        <li><?= e((string) ($row['created_at'] ?? '')) ?> · <?= e((string) ($row['admin_email'] ?? '')) ?> · <?= e((string) ($row['action'] ?? '')) ?> · <?= e((string) ($row['detail'] ?? '')) ?></li>
      <?php endforeach; ?>
    </ul>
  </section>
</div>
