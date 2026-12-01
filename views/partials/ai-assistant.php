<?php
$aiEnabled = setting('ai_enabled', '0') === '1';
?>
<button type="button" class="ai-fab" data-ai-open aria-label="Assistente AI" title="Assistente AI">
  <span class="ai-fab-pulse" aria-hidden="true"></span>
  <?= icon('robot', 'ai-fab-icon') ?>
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
