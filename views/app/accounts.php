<section class="card">
  <h2>Nuovo conto</h2>
  <form class="form" method="post" action="/app/conti">
    <?= csrf_field() ?>
    <div class="grid-2">
      <div class="field"><label>Nome</label><input name="name" required></div>
      <div class="field">
        <label>Tipo</label>
        <select name="type">
          <option value="checking">Conto corrente</option>
          <option value="savings">Risparmio</option>
          <option value="cash">Contanti</option>
          <option value="credit">Carta</option>
          <option value="other">Altro</option>
        </select>
      </div>
      <div class="field"><label>Saldo iniziale</label><input type="number" step="0.01" name="opening_balance" value="0"></div>
      <div class="field"><label>Valuta</label><input name="currency" value="EUR" maxlength="3"></div>
      <div class="field"><label>Colore</label><input type="color" name="color" value="#1F5C45"></div>
    </div>
    <button class="btn btn-primary" type="submit">Aggiungi conto</button>
  </form>
</section>

<section class="card" style="margin-top:18px">
  <h2>I tuoi conti</h2>
  <?php if (empty($rows)): ?>
    <p class="muted">Nessun conto ancora.</p>
  <?php else: foreach ($rows as $row): $a = $row['account']; ?>
    <form class="form" method="post" action="/app/conti/<?= (int) $a['id'] ?>" style="margin-bottom:18px">
      <?= csrf_field() ?>
      <div class="grid-2">
        <div class="field"><label>Nome</label><input name="name" value="<?= e($a['name']) ?>"></div>
        <div class="field">
          <label>Tipo</label>
          <select name="type">
            <?php foreach (['checking'=>'Conto corrente','savings'=>'Risparmio','cash'=>'Contanti','credit'=>'Carta','other'=>'Altro'] as $k=>$lab): ?>
              <option value="<?= e($k) ?>" <?= $a['type'] === $k ? 'selected' : '' ?>><?= e($lab) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field"><label>Saldo iniziale</label><input type="number" step="0.01" name="opening_balance" value="<?= e($a['opening_balance']) ?>"></div>
        <div class="field"><label>Valuta</label><input name="currency" value="<?= e($a['currency']) ?>"></div>
        <div class="field"><label>Colore</label><input type="color" name="color" value="<?= e($a['color']) ?>"></div>
        <div class="field"><label><input type="checkbox" name="is_archived" <?= (int)$a['is_archived'] ? 'checked' : '' ?>> Archiviato</label></div>
      </div>
      <p><strong>Saldo attuale:</strong> <?= e(money($row['balance'], $a['currency'])) ?></p>
      <div class="row-actions">
        <button class="btn btn-primary btn-sm" type="submit">Salva</button>
      </div>
    </form>
    <form method="post" action="/app/conti/<?= (int) $a['id'] ?>/elimina" data-confirm="Eliminare questo conto?">
      <?= csrf_field() ?><button class="btn btn-danger btn-sm" type="submit">Elimina</button>
    </form>
  <?php endforeach; endif; ?>
</section>
