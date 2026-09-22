<?php
use App\Core\Consent;
$analytics = Consent::allows('analytics');
$profiling = Consent::allows('profiling');
$chosen = Consent::hasChoice();
?>
<section class="card" style="margin-top:28px">
  <h1>Cookie</h1>
  <p class="lede"><?= e(setting('cookie_text')) ?></p>
  <form class="form" method="post" action="/cookie">
    <?= csrf_field() ?>
    <input type="hidden" name="mode" value="custom">
    <label class="check"><input type="checkbox" checked disabled> Tecnici, sempre attivi. Servono per accesso e sicurezza.</label>
    <label class="check"><input type="checkbox" name="analytics" <?= $chosen && $analytics ? 'checked' : '' ?>> Statistiche. <?= e(setting('cookie_analytics_text')) ?></label>
    <label class="check"><input type="checkbox" name="profiling" <?= $chosen && $profiling ? 'checked' : '' ?>> Profilazione. <?= e(setting('cookie_profiling_text')) ?></label>
    <button class="btn btn-primary" type="submit">Salva preferenze</button>
  </form>
</section>
