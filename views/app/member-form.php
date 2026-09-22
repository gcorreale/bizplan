<section class="card">
  <p><a href="/app/famiglia">← Famiglia</a></p>
  <h2>Aggiungi utente</h2>
  <p class="lede">Per aggiungere un utente come familiare deve essere già registrato sulla piattaforma. Inserisci l'email dell'account. Da quel momento incassi e spese si sommano per tutti i componenti.</p>
  <form class="form" method="post" action="/app/famiglia">
    <?= csrf_field() ?>
    <div class="field">
      <label for="member-email">Email dell'utente</label>
      <input id="member-email" type="email" name="email" required placeholder="nome@email.it" value="<?= e($old['email'] ?? '') ?>">
    </div>
    <button class="btn btn-primary" type="submit">Aggiungi</button>
  </form>
</section>
