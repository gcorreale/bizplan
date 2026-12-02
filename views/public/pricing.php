<?php
$plans = is_array($plans ?? null) ? $plans : [];
$currentProfileId = (int) ($currentProfileId ?? 0);
$readOnly = !empty($readOnly);
$trialDaysLeft = $trialDaysLeft ?? null;
$siteName = (string) ($siteName ?? 'BizPlan');
?>
<section class="wrap pricing-page">
  <header class="pricing-hero">
    <p class="eyebrow">Piani</p>
    <h1>Scegli il piano per <?= e($siteName) ?></h1>
    <p class="lede">Parti con la prova gratuita, poi attiva il piano più adatto alla tua azienda.</p>
    <?php if ($readOnly): ?>
      <p class="warn-banner">La prova o l’abbonamento sono scaduti: scegli un piano per tornare a scrivere dati.</p>
    <?php elseif ($trialDaysLeft !== null): ?>
      <p class="flash flash-warn">Prova in corso: <?= (int) $trialDaysLeft ?> giorn<?= (int) $trialDaysLeft === 1 ? 'o' : 'i' ?> rimanenti.</p>
    <?php endif; ?>
  </header>

  <?php if ($plans === []): ?>
    <p class="muted">Nessun piano pubblico al momento. Contatta l’amministrazione.</p>
  <?php else: ?>
    <div class="pricing-grid">
      <?php foreach ($plans as $plan):
        $pid = (int) ($plan['id'] ?? 0);
        $features = \App\Models\AccountProfile::featureLines($plan);
        $maxUsers = (int) ($plan['max_users'] ?? 0);
        $ai = (int) ($plan['ai_daily_limit'] ?? 0);
        $isCurrent = $currentProfileId > 0 && $pid === $currentProfileId;
      ?>
        <article class="pricing-card<?= $isCurrent ? ' is-current' : '' ?>">
          <?php if (trim((string) ($plan['badge'] ?? '')) !== ''): ?>
            <span class="pricing-badge"><?= e((string) $plan['badge']) ?></span>
          <?php endif; ?>
          <h2><?= e((string) ($plan['name'] ?? '')) ?></h2>
          <?php if (trim((string) ($plan['description'] ?? '')) !== ''): ?>
            <p class="muted"><?= e((string) $plan['description']) ?></p>
          <?php endif; ?>
          <p class="pricing-price">
            <strong>€ <?= e(number_format((float) ($plan['monthly_price'] ?? 0), 2, ',', '.')) ?></strong>
            <span>/mese</span>
          </p>
          <?php if ((float) ($plan['annual_price'] ?? 0) > 0): ?>
            <p class="muted">oppure € <?= e(number_format((float) $plan['annual_price'], 2, ',', '.')) ?>/anno</p>
          <?php endif; ?>
          <ul class="pricing-features">
            <li><?= e(\App\Services\StorageQuota::formatBytes((int) ($plan['storage_quota_bytes'] ?? 0))) ?> di spazio file</li>
            <li><?= $maxUsers > 0 ? ($maxUsers . ' utent' . ($maxUsers === 1 ? 'e' : 'i')) : 'Utenti illimitati' ?></li>
            <?php if ($ai > 0): ?>
              <li><?= $ai ?> messaggi AI al giorno</li>
            <?php endif; ?>
            <?php if ((int) ($plan['trial_days'] ?? 0) > 0 && (int) ($plan['is_trial_default'] ?? 0) === 1): ?>
              <li><?= (int) $plan['trial_days'] ?> giorni di prova</li>
            <?php endif; ?>
            <?php foreach ($features as $line): ?>
              <li><?= e($line) ?></li>
            <?php endforeach; ?>
          </ul>
          <?php if ($isCurrent): ?>
            <span class="btn btn-ghost" aria-current="true">Piano attuale</span>
          <?php elseif ($authUser ?? null): ?>
            <a class="btn btn-primary" href="/app/profilo">Gestisci da Profilo</a>
          <?php else: ?>
            <a class="btn btn-primary" href="/register">Inizia la prova</a>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
