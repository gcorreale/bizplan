<section class="card">
  <p><a href="/app/azienda">← Azienda</a></p>
  <h2>Invita utente</h2>
  <p class="lede">L'utente deve essere già registrato. Riceve un invito via email e lo vede anche in Azienda. Calendario, spese e budget si condividono solo dopo l'accettazione. I conti restano personali.</p>
  <form class="form" method="post" action="/app/azienda/invita">
    <?= csrf_field() ?>
    <div class="field">
      <label for="member-email">Email dell'utente</label>
      <input id="member-email" type="email" name="email" required placeholder="nome@email.it" value="<?= e($old['email'] ?? '') ?>">
    </div>
    <button class="btn btn-primary" type="submit"><?= icon('mail', 'btn-icon') ?> Invia invito</button>
  </form>
</section>
