<section class="card">
  <h2>Nuova categoria</h2>
  <form class="form inline" method="post" action="/app/categorie">
    <?= csrf_field() ?>
    <div class="field"><label>Nome</label><input name="name" required></div>
    <div class="field">
      <label>Tipo</label>
      <select name="type"><option value="expense">Spesa</option><option value="income">Entrata</option></select>
    </div>
    <div class="field"><label>Colore</label><input type="color" name="color" value="#D4784A"></div>
    <button class="btn btn-primary" type="submit">Aggiungi</button>
  </form>
</section>
<section class="card" style="margin-top:18px">
  <table class="table">
    <thead><tr><th>Nome</th><th>Tipo</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($categories as $cat): ?>
      <tr>
        <td><?= e($cat['name']) ?></td>
        <td><?= e($cat['type'] === 'income' ? 'Entrata' : 'Spesa') ?></td>
        <td>
          <form method="post" action="/app/categorie/<?= (int) $cat['id'] ?>/elimina" data-confirm="Eliminare la categoria?">
            <?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Elimina</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
