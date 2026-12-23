<?php
$aiEnabled = setting('ai_enabled', '0') === '1';
?>
<div class="ai-dock" data-ai-dock>
  <div class="ai-panel" id="ai-panel" data-ai-panel hidden>
    <div class="ai-panel-head">
      <div class="ai-panel-title">
        <span class="ai-panel-avatar" aria-hidden="true">
          <img src="/assets/img/ai-mascot.png?v=2" alt="" width="34" height="31">
        </span>
        <div>
          <strong>Assistente BizPlan</strong>
          <span class="ai-panel-status">Online · pronto ad aiutarti</span>
        </div>
      </div>
      <button type="button" class="icon-btn" data-ai-close aria-label="Chiudi"><?= icon('close') ?></button>
    </div>
    <div class="ai-chat" data-ai-chat>
      <div class="ai-bubble">Ciao! Posso creare appuntamenti, scadenze, contatti, rapportini, movimenti e schede contabili; leggere rubrica, documenti, files, scadenze (anche centro di costo), schede contabili, componenti, ruoli, turni, lista spesa, categorie, bacheca e documenti commerciali; e ascoltarti: tocca il microfono (Chrome/Edge/Safari su HTTPS), parla, poi toccalo di nuovo per inviare.<?= $aiEnabled ? '' : ' (configura l’API in Amministrazione per risposte complete)' ?></div>
    </div>
    <form class="ai-compose" data-ai-form>
      <?= csrf_field() ?>
      <div class="ai-compose-field">
        <input type="text" name="message" maxlength="2000" placeholder="Scrivi o parla…" autocomplete="off" required>
        <button type="button" class="ai-mic" data-ai-mic aria-pressed="false" title="Parla" aria-label="Detta con la voce"><?= icon('mic', 'btn-icon') ?></button>
      </div>
      <button class="btn btn-primary btn-sm" type="submit">Invia</button>
    </form>
  </div>

  <button type="button" class="ai-fab" data-ai-open aria-expanded="false" aria-controls="ai-panel" aria-label="Assistente AI" title="Assistente AI">
    <span class="ai-fab-glow" aria-hidden="true"></span>
    <span class="ai-fab-pulse" aria-hidden="true"></span>
    <span class="ai-fab-pulse ai-fab-pulse-delay" aria-hidden="true"></span>
    <span class="ai-mascot-wrap" aria-hidden="true">
      <span class="ai-mascot-shadow"></span>
      <img class="ai-mascot-img" src="/assets/img/ai-mascot.png?v=2" alt="" width="104" height="94" decoding="async">
    </span>
  </button>
</div>
