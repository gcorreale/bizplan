<section class="stack">
  <div class="grid-3">
    <article class="card stat"><span class="muted">Scelte registrate</span><b><?= (int) $stats['total'] ?></b></article>
    <article class="card stat"><span class="muted">Solo tecnici</span><b><?= (int) $stats['all_no'] ?></b></article>
    <article class="card stat"><span class="muted">Accettati tutti</span><b><?= (int) $stats['all_yes'] ?></b></article>
  </div>
  <section class="card">
    <h2>Testi mostrati agli utenti</h2>
    <p class="muted">I cookie tecnici restano sempre attivi. Statistiche e profilazione partono solo dopo una scelta esplicita. Le visite pubbliche si contano solo con le statistiche accettate.</p>
    <form class="form" method="post" action="/admin/cookie">
      <?= csrf_field() ?>
      <div class="field"><label>Titolo</label><input name="cookie_title" value="<?= e(setting('cookie_title')) ?>"></div>
      <div class="field"><label>Testo del banner</label><textarea name="cookie_text"><?= e(setting('cookie_text')) ?></textarea></div>
      <div class="field"><label>Statistiche</label><textarea name="cookie_analytics_text"><?= e(setting('cookie_analytics_text')) ?></textarea></div>
      <div class="field"><label>Profilazione</label><textarea name="cookie_profiling_text"><?= e(setting('cookie_profiling_text')) ?></textarea></div>
      <button class="btn btn-primary" type="submit">Salva testi</button>
    </form>
  </section>
  <section class="card">
    <h2>Consensi</h2>
    <p>Statistiche accettate: <strong><?= (int) $stats['analytics'] ?></strong></p>
    <p>Profilazione accettata: <strong><?= (int) $stats['profiling'] ?></strong></p>
    <p class="muted">Ogni salvataggio conta una scelta, senza nome e senza IP.</p>
  </section>
</section>
