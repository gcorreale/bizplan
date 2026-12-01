<?php
$aiEnabled = setting('ai_enabled', '0') === '1';
?>
<button type="button" class="ai-fab" data-ai-open aria-label="Assistente AI" title="Assistente AI">
  <span class="ai-fab-pulse" aria-hidden="true"></span>
  <span class="ai-bot" aria-hidden="true">
    <span class="ai-bot-aura"></span>
    <span class="ai-bot-antenna"><span class="ai-bot-antenna-ball"></span></span>
    <span class="ai-bot-head">
      <span class="ai-bot-ear ai-bot-ear-l"></span>
      <span class="ai-bot-ear ai-bot-ear-r"></span>
      <span class="ai-bot-face">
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
    </span>
  </span>
</button>
<dialog class="ai-dialog" data-ai-dialog>
  <form method="dialog" class="ai-dialog-head">
    <strong>Assistente BizPlan</strong>
    <button class="icon-btn" type="submit" aria-label="Chiudi"><?= icon('close') ?></button>
  </form>
  <div class="ai-chat" data-ai-chat>
    <p class="muted">Chiedi aiuto su scadenze, fatture, turni o organizzazione.<?= $aiEnabled ? '' : ' (configura l’API in Amministrazione per risposte complete)' ?></p>
  </div>
  <form class="ai-compose" data-ai-form>
    <?= csrf_field() ?>
    <input type="text" name="message" maxlength="2000" placeholder="Scrivi una domanda…" autocomplete="off" required>
    <button class="btn btn-primary btn-sm" type="submit">Invia</button>
  </form>
</dialog>
