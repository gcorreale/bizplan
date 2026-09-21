<section class="card">
  <h2>Aggiungi membro</h2>
  <form class="form" method="post" action="/app/famiglia">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field"><label>Nome</label><input name="name" required></div>
      <div class="field"><label>Relazione</label><input name="relationship" placeholder="Partner, figlia, ..."></div>
      <div class="field"><label>Data di nascita</label><input type="date" name="birthdate"></div>
      <div class="field"><label>Note</label><input name="notes"></div>
    </div>
    <button class="btn btn-primary" type="submit">Aggiungi</button>
  </form>
</section>
<section class="card" style="margin-top:18px">
  <table class="table">
    <thead><tr><th>Nome</th><th>Relazione</th><th>Nascita</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($members as $member): ?>
      <tr>
        <td><?= e($member['name']) ?></td>
        <td><?= e($member['relationship']) ?></td>
        <td><?= e($member['birthdate'] ?? '') ?></td>
        <td>
          <form method="post" action="/app/famiglia/<?= (int) $member['id'] ?>/elimina" data-confirm="Rimuovere questo membro?">
            <?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Rimuovi</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
