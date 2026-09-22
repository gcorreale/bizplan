<section class="card">
  <div class="section-head">
    <h2>Sondaggi</h2>
    <a class="btn btn-primary" href="/admin/sondaggi/nuovo">Nuovo sondaggio</a>
  </div>
  <p class="muted">Un sondaggio attivo in registrazione compare nel modulo di iscrizione. Uno attivo in utilizzo compare nell'area personale solo se l'utente ha accettato i cookie di profilazione.</p>
  <table class="table">
    <thead><tr><th>Titolo</th><th>Quando</th><th>Risposte</th><th>Stato</th><th></th></tr></thead>
    <tbody>
    <?php if ($surveys === []): ?>
      <tr><td colspan="5" class="muted">Nessun sondaggio.</td></tr>
    <?php endif; ?>
    <?php foreach ($surveys as $survey): ?>
      <tr>
        <td><?= e($survey['title']) ?></td>
        <td><?= $survey['placement'] === 'register' ? 'registrazione' : 'utilizzo' ?><?= (int) $survey['is_required'] ? ' · obbligatorio' : '' ?></td>
        <td><?= (int) $survey['responses'] ?></td>
        <td><?= (int) $survey['is_active'] ? 'attivo' : 'in pausa' ?></td>
        <td class="row-actions">
          <a class="icon-action" href="/admin/sondaggi/<?= (int) $survey['id'] ?>" aria-label="Modifica" title="Modifica"><?= icon('pencil', 'nav-icon') ?></a>
          <form method="post" action="/admin/sondaggi/<?= (int) $survey['id'] ?>/elimina"><?= csrf_field() ?>
            <button class="icon-action icon-action-danger" type="submit" aria-label="Elimina" title="Elimina"><?= icon('trash', 'nav-icon') ?></button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
