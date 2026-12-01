<?php
$aiEnabled = setting('ai_enabled', '0') === '1';
?>
<div class="ai-dock" data-ai-dock>
  <div class="ai-panel" id="ai-panel" data-ai-panel hidden>
    <div class="ai-panel-head">
      <div class="ai-panel-title">
        <span class="ai-panel-avatar" aria-hidden="true">
          <span class="ai-mini-bot">
            <span class="ai-mini-antenna"></span>
            <span class="ai-mini-face">
              <span class="ai-mini-eye"></span>
              <span class="ai-mini-eye"></span>
            </span>
          </span>
        </span>
        <div>
          <strong>Assistente BizPlan</strong>
          <span class="ai-panel-status">Online · pronto ad aiutarti</span>
        </div>
      </div>
      <button type="button" class="icon-btn" data-ai-close aria-label="Chiudi"><?= icon('close') ?></button>
    </div>
    <div class="ai-chat" data-ai-chat>
      <div class="ai-bubble">Ciao! Dimmi pure se ti serve una mano su scadenze, fatture, turni o organizzazione.<?= $aiEnabled ? '' : ' (configura l’API in Amministrazione per risposte complete)' ?></div>
    </div>
    <form class="ai-compose" data-ai-form>
      <?= csrf_field() ?>
      <input type="text" name="message" maxlength="2000" placeholder="Scrivi una domanda…" autocomplete="off" required>
      <button class="btn btn-primary btn-sm" type="submit">Invia</button>
    </form>
  </div>

  <button type="button" class="ai-fab" data-ai-open aria-expanded="false" aria-controls="ai-panel" aria-label="Assistente AI" title="Assistente AI">
    <span class="ai-fab-pulse" aria-hidden="true"></span>
    <span class="ai-fab-pulse ai-fab-pulse-delay" aria-hidden="true"></span>
    <span class="ai-bot" aria-hidden="true">
      <span class="ai-bot-shadow"></span>
      <span class="ai-bot-antenna"><span class="ai-bot-antenna-ball"></span></span>
      <span class="ai-bot-head">
        <span class="ai-bot-ear ai-bot-ear-l"></span>
        <span class="ai-bot-ear ai-bot-ear-r"></span>
        <span class="ai-bot-face">
          <span class="ai-bot-brow ai-bot-brow-l"></span>
          <span class="ai-bot-brow ai-bot-brow-r"></span>
          <span class="ai-bot-eye ai-bot-eye-l"><span class="ai-bot-pupil"></span></span>
          <span class="ai-bot-eye ai-bot-eye-r"><span class="ai-bot-pupil"></span></span>
          <span class="ai-bot-smile"></span>
          <span class="ai-bot-cheek ai-bot-cheek-l"></span>
          <span class="ai-bot-cheek ai-bot-cheek-r"></span>
        </span>
        <span class="ai-bot-shine"></span>
      </span>
      <span class="ai-bot-body">
        <span class="ai-bot-light"></span>
        <span class="ai-bot-arm ai-bot-arm-l"></span>
        <span class="ai-bot-arm ai-bot-arm-r"></span>
      </span>
    </span>
  </button>
</div>
