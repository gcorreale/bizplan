<?php
$roles = is_array($roles ?? null) ? $roles : [];
$filters = is_array($filters ?? null) ? $filters : [];
$q = trim((string) ($filters['q'] ?? ''));
$stato = (string) ($filters['stato'] ?? '');
$statoLabel = match ($stato) {
    'attivi' => 'Attivi',
    'disattivi' => 'Disattivi',
    default => 'Tutti',
};
$bits = ['Stato: ' . e($statoLabel)];
if ($q !== '') {
    $bits[] = 'Cerca: «' . e($q) . '»';
}
$bits[] = 'Stampato il ' . e(date('d/m/Y H:i'));
$printHeading = 'Ruoli azienda';
$printMeta = implode(' · ', $bits);
require dirname(__DIR__) . '/partials/print-document-start.php';
?>
<?php if ($roles === []): ?>
  <p class="empty">Nessun ruolo con i filtri selezionati.</p>
<?php else: ?>
  <table>
    <thead>
      <tr>
        <th>Nome</th>
        <th>Codice</th>
        <th>Stato</th>
        <th>Descrizione</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($roles as $role): ?>
        <tr>
          <td><?= e((string) ($role['name'] ?? '')) ?></td>
          <td><?= e((string) ($role['code'] ?? '')) ?></td>
          <td><?= (int) ($role['is_active'] ?? 0) === 1 ? 'Attivo' : 'Disattivo' ?></td>
          <td><?= e((string) ($role['description'] ?? '')) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
<?php require dirname(__DIR__) . '/partials/print-document-end.php'; ?>
