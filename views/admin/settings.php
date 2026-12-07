<?php
$tab = match ($tab ?? 'generale') {
    'about' => 'about',
    'opzioni' => 'opzioni',
    'ai' => 'ai',
    'smtp' => 'smtp',
    default => 'generale',
};
$tabHref = static fn (string $key): string => '/admin/impostazioni?tab=' . rawurlencode($key);
$tabs = [
    'generale' => 'Generale',
    'about' => 'About',
    'opzioni' => 'Opzioni',
    'ai' => 'Assistente AI',
    'smtp' => 'SMTP',
];
$about = setting('about_text');
if ($about !== '' && !preg_match('/<[a-z]/i', $about)) {
    $chunks = preg_split("/\n\s*\n/", trim($about)) ?: [];
    $about = implode('', array_map(
        static fn (string $part): string => '<p>' . trim($part) . '</p>',
        array_values(array_filter($chunks, static fn (string $part): bool => trim($part) !== ''))
    ));
}
$aiUsage = is_array($aiUsage ?? null) ? $aiUsage : [];
$todayU = is_array($aiUsage['today'] ?? null) ? $aiUsage['today'] : ['requests' => 0, 'prompt_tokens' => 0, 'completion_tokens' => 0, 'total_tokens' => 0];
$monthU = is_array($aiUsage['month'] ?? null) ? $aiUsage['month'] : ['requests' => 0, 'prompt_tokens' => 0, 'completion_tokens' => 0, 'total_tokens' => 0];
$allU = is_array($aiUsage['all'] ?? null) ? $aiUsage['all'] : ['requests' => 0, 'prompt_tokens' => 0, 'completion_tokens' => 0, 'total_tokens' => 0];
$byUser = is_array($aiUsage['by_user_today'] ?? null) ? $aiUsage['by_user_today'] : [];
$byKind = is_array($aiUsage['by_kind_month'] ?? null) ? $aiUsage['by_kind_month'] : [];
$fmt = static fn (int $n): string => number_format($n, 0, ',', '.');
$kindLabel = static fn (string $k): string => match ($k) {
    'chat' => 'Chat',
    'transcribe' => 'Trascrizione vocale',
    default => $k,
};
?>
<div class="stack">
  <nav class="data-io-tabs" role="tablist" aria-label="Sezioni impostazioni">
    <?php foreach ($tabs as $key => $label): ?>
      <a
        class="data-io-tab<?= $tab === $key ? ' is-active' : '' ?>"
        href="<?= e($tabHref($key)) ?>"
        role="tab"
        aria-selected="<?= $tab === $key ? 'true' : 'false' ?>"
      ><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>

  <?php if ($tab === 'generale'): ?>
    <section class="card" role="tabpanel" aria-label="Generale">
      <p class="lede">Logo, icona e colori si impostano in <a href="/admin/aspetto">Aspetto</a> e valgono per tutti.</p>
      <form class="form" method="post" action="/admin/impostazioni">
        <?= csrf_field() ?>
        <input type="hidden" name="settings_tab" value="generale">
        <div class="grid-2">
          <div class="field"><label>Nome sito</label><input name="site_name" value="<?= e(setting('site_name')) ?>"></div>
          <div class="field"><label>Tagline</label><input name="site_tagline" value="<?= e(setting('site_tagline')) ?>"></div>
          <div class="field"><label>Email contatto</label><input type="email" name="contact_email" value="<?= e(setting('contact_email')) ?>"></div>
          <div class="field"><label>Timezone</label><input name="timezone" value="<?= e(setting('timezone')) ?>"></div>
          <div class="field">
            <label for="app-version">Versione</label>
            <input id="app-version" name="app_version" maxlength="24" value="<?= e(setting('app_version')) ?>" placeholder="V. 1.1">
          </div>
        </div>
        <p class="muted">La versione compare in fondo al menu dell'area personale, per esempio V. 1.1.</p>
        <button class="btn btn-primary" type="submit">Salva generale</button>
      </form>
    </section>

  <?php elseif ($tab === 'about'): ?>
    <section class="card" role="tabpanel" aria-label="About">
      <h2>Pagina About</h2>
      <p class="muted">Stesso editor delle pagine: il + aggiunge titolo, testo, elenco, immagine, slide o video. La barra formatta grassetto, corsivo, sottolineato, barrato, link e allineamento.</p>
      <form class="form" method="post" action="/admin/impostazioni" data-page-editor data-site-name="<?= e(setting('site_name', 'FamilyPlan')) ?>" data-site-tagline="<?= e(setting('site_tagline', '')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="settings_tab" value="about">
        <div class="tpl-editor">
          <div class="tpl-controls">
            <input type="hidden" data-page-title value="About">
            <div class="wp-canvas" data-page-blocks></div>
            <textarea name="about_text" hidden data-page-content><?= e($about) ?></textarea>
          </div>
          <div class="tpl-preview-wrap">
            <p class="muted">Anteprima</p>
            <div class="tpl-preview" data-page-preview></div>
          </div>
        </div>
        <button class="btn btn-primary" type="submit">Salva About</button>
      </form>
      <script type="application/json" id="fp-page-templates">[]</script>
    </section>

  <?php elseif ($tab === 'opzioni'): ?>
    <section class="card" role="tabpanel" aria-label="Opzioni">
      <h2>Opzioni</h2>
      <p class="muted">Flag operativi del sito pubblico e degli account.</p>
      <form class="form" method="post" action="/admin/impostazioni">
        <?= csrf_field() ?>
        <input type="hidden" name="settings_tab" value="opzioni">
        <div class="settings-options-row">
          <label class="check"><input type="checkbox" name="registration_open" <?= setting('registration_open') === '1' ? 'checked' : '' ?>> Registrazioni aperte</label>
          <label class="check"><input type="checkbox" name="force_2fa" <?= setting('force_2fa') === '1' ? 'checked' : '' ?>> Forza 2FA per gli utenti</label>
          <label class="check"><input type="checkbox" name="analytics_enabled" <?= setting('analytics_enabled') === '1' ? 'checked' : '' ?>> Traccia le visite pubbliche</label>
          <label class="check"><input type="checkbox" name="maintenance" <?= setting('maintenance') === '1' ? 'checked' : '' ?>> Manutenzione (flag)</label>
        </div>
        <button class="btn btn-primary" type="submit">Salva opzioni</button>
      </form>
    </section>

  <?php elseif ($tab === 'ai'): ?>
    <section class="card" role="tabpanel" aria-label="Assistente AI">
      <h2>Assistente AI</h2>
      <p class="muted">Collega un’API compatibile OpenAI (Chat Completions). L’icona robottino compare nell’area personale.</p>
      <form class="form" method="post" action="/admin/impostazioni">
        <?= csrf_field() ?>
        <input type="hidden" name="settings_tab" value="ai">
        <label class="check"><input type="checkbox" name="ai_enabled" <?= setting('ai_enabled') === '1' ? 'checked' : '' ?>> Abilita assistente AI</label>
        <div class="grid-2">
          <div class="field"><label>URL API</label><input name="ai_api_url" value="<?= e(setting('ai_api_url', 'https://api.openai.com/v1/chat/completions')) ?>" placeholder="https://api.openai.com/v1/chat/completions"></div>
          <div class="field"><label>Modello</label><input name="ai_model" value="<?= e(setting('ai_model', 'gpt-4o-mini')) ?>" placeholder="gpt-4o-mini"></div>
          <div class="field"><label>API key (lascia vuoto per non cambiare)</label><input type="password" name="ai_api_key" autocomplete="new-password" placeholder="<?= setting('ai_api_key') !== '' ? '••••••••' : '' ?>"></div>
          <div class="field">
            <label>Limite messaggi al giorno (per utente)</label>
            <input type="number" name="ai_daily_limit" min="1" max="500" step="1" value="<?= e(setting('ai_daily_limit', '40')) ?>">
          </div>
          <div class="field" style="display:flex;align-items:flex-end">
            <label class="check"><input type="checkbox" name="clear_ai_api_key" value="1"> Cancella API key salvata</label>
          </div>
        </div>
        <p class="muted">Oltre il limite giornaliero l’assistente risponde «riprova più tardi». L’assistente può creare (con conferma) e leggere in sola lettura i moduli BizPlan tramite tool collegati ai dati reali, rispettando moduli e permessi.</p>
        <button class="btn btn-primary" type="submit">Salva assistente AI</button>
      </form>

      <div class="ai-usage-panel">
        <h3 style="margin:18px 0 8px">Utilizzo token API key BizPlan</h3>
        <p class="muted" style="margin-top:0">
          Stato chiave: <?= !empty($aiKeyConfigured) ? 'configurata' : 'non configurata' ?>
          · modello <?= e(setting('ai_model', 'gpt-4o-mini')) ?>
          · i totali si aggiornano a ogni risposta dell’assistente.
        </p>
        <div class="ai-usage-grid">
          <article class="ai-usage-card">
            <p class="ai-usage-label">Oggi</p>
            <p class="ai-usage-value"><?= e($fmt((int) $todayU['total_tokens'])) ?> <span>token</span></p>
            <p class="muted"><?= e($fmt((int) $todayU['requests'])) ?> richieste · prompt <?= e($fmt((int) $todayU['prompt_tokens'])) ?> · completion <?= e($fmt((int) $todayU['completion_tokens'])) ?></p>
          </article>
          <article class="ai-usage-card">
            <p class="ai-usage-label">Questo mese</p>
            <p class="ai-usage-value"><?= e($fmt((int) $monthU['total_tokens'])) ?> <span>token</span></p>
            <p class="muted"><?= e($fmt((int) $monthU['requests'])) ?> richieste · prompt <?= e($fmt((int) $monthU['prompt_tokens'])) ?> · completion <?= e($fmt((int) $monthU['completion_tokens'])) ?></p>
          </article>
          <article class="ai-usage-card">
            <p class="ai-usage-label">Totale storico</p>
            <p class="ai-usage-value"><?= e($fmt((int) $allU['total_tokens'])) ?> <span>token</span></p>
            <p class="muted"><?= e($fmt((int) $allU['requests'])) ?> richieste · prompt <?= e($fmt((int) $allU['prompt_tokens'])) ?> · completion <?= e($fmt((int) $allU['completion_tokens'])) ?></p>
          </article>
          <article class="ai-usage-card">
            <p class="ai-usage-label">Limite massimo</p>
            <p class="ai-usage-value"><?= e($fmt(max(1, (int) setting('ai_daily_limit', '40')))) ?> <span>/ utente / giorno</span></p>
            <p class="muted">Messaggi massimi consentiti all’assistente per ciascun utente ogni giorno.</p>
          </article>
        </div>
        <?php if ($byUser !== [] || $byKind !== []): ?>
          <div class="ai-usage-split">
            <?php if ($byUser !== []): ?>
              <div>
                <h4 style="margin:14px 0 6px">Utenti oggi</h4>
                <ul class="ai-usage-list">
                  <?php foreach ($byUser as $row): ?>
                    <li>
                      <strong><?= e((string) $row['name']) ?></strong>
                      <span><?= e($fmt((int) $row['total_tokens'])) ?> token · <?= e($fmt((int) $row['requests'])) ?> rich.</span>
                    </li>
                  <?php endforeach; ?>
                </ul>
              </div>
            <?php endif; ?>
            <?php if ($byKind !== []): ?>
              <div>
                <h4 style="margin:14px 0 6px">Tipi (mese)</h4>
                <ul class="ai-usage-list">
                  <?php foreach ($byKind as $row): ?>
                    <li>
                      <strong><?= e($kindLabel((string) $row['kind'])) ?></strong>
                      <span><?= e($fmt((int) $row['total_tokens'])) ?> token · <?= e($fmt((int) $row['requests'])) ?> rich.</span>
                    </li>
                  <?php endforeach; ?>
                </ul>
              </div>
            <?php endif; ?>
          </div>
        <?php else: ?>
          <p class="muted">Nessun consumo registrato finora: i token compariranno dopo le prime chat o trascrizioni.</p>
        <?php endif; ?>
      </div>
    </section>

  <?php else: ?>
    <section class="card" role="tabpanel" aria-label="SMTP">
      <h2>SMTP</h2>
      <form class="form" method="post" action="/admin/impostazioni">
        <?= csrf_field() ?>
        <input type="hidden" name="settings_tab" value="smtp">
        <div class="grid-2">
          <div class="field"><label>Host</label><input name="smtp_host" value="<?= e(setting('smtp_host')) ?>"></div>
          <div class="field"><label>Porta</label><input name="smtp_port" value="<?= e(setting('smtp_port')) ?>"></div>
          <div class="field"><label>Utente</label><input name="smtp_user" value="<?= e(setting('smtp_user')) ?>" autocomplete="off"></div>
          <div class="field"><label>Password (lascia vuoto per non cambiare)</label><input type="password" name="smtp_pass" autocomplete="new-password"></div>
          <div class="field">
            <label>Cifratura</label>
            <select name="smtp_encryption">
              <?php foreach (['tls', 'ssl', 'none'] as $enc): ?>
                <option value="<?= e($enc) ?>" <?= setting('smtp_encryption') === $enc ? 'selected' : '' ?>><?= e($enc) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field"><label>From email</label><input type="email" name="smtp_from_email" value="<?= e(setting('smtp_from_email')) ?>"></div>
          <div class="field"><label>From name</label><input name="smtp_from_name" value="<?= e(setting('smtp_from_name')) ?>"></div>
        </div>
        <button class="btn btn-primary" type="submit">Salva SMTP</button>
      </form>
    </section>
    <section class="card">
      <h2>Invio di prova</h2>
      <form class="form inline" method="post" action="/admin/smtp/test">
        <?= csrf_field() ?>
        <div class="field"><label>Destinatario</label><input type="email" name="to" value="<?= e(setting('contact_email')) ?>"></div>
        <button class="btn btn-accent" type="submit">Invia test</button>
      </form>
    </section>
  <?php endif; ?>
</div>
