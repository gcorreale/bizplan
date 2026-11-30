<?php
use App\Models\HouseholdPerson;

$people = is_array($people ?? null) ? $people : [];
$filters = is_array($filters ?? null) ? $filters : [];
$q = trim((string) ($filters['q'] ?? ''));
$stato = (string) ($filters['stato'] ?? '');
$roleId = (int) ($filters['roleId'] ?? 0);
$roleOptions = is_array($roleOptions ?? null) ? $roleOptions : [];
$roleName = 'Tutti';
foreach ($roleOptions as $opt) {
    if ((int) ($opt['id'] ?? 0) === $roleId) {
        $roleName = (string) $opt['name'];
        break;
    }
}
$statoLabel = match ($stato) {
    'attivi' => 'Attivi',
    'disattivi' => 'Disattivi',
    default => 'Tutti',
};
$bits = ['Stato: ' . e($statoLabel), 'Ruolo: ' . e($roleName)];
if ($q !== '') {
    $bits[] = 'Cerca: «' . e($q) . '»';
}
$bits[] = 'Stampato il ' . e(date('d/m/Y H:i'));
$printHeading = 'Componenti azienda';
$printMeta = implode(' · ', $bits);
require dirname(__DIR__) . '/partials/print-document-start.php';
?>
<?php if ($people === []): ?>
  <p class="empty">Nessun componente con i filtri selezionati.</p>
<?php else: ?>
  <table>
    <thead>
      <tr>
        <th>Nome</th>
        <th>Ruolo</th>
        <th>Email</th>
        <th>Telefono</th>
        <th>Città</th>
        <th>Stato</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($people as $person): ?>
        <tr>
          <td><?= e(HouseholdPerson::displayName($person)) ?></td>
          <td><?= e((string) (($person['membership_role'] ?? '') === 'owner' ? 'Referente' : ($person['role_name'] ?? '—'))) ?></td>
          <td><?= e((string) ($person['email'] ?? '')) ?></td>
          <td><?= e((string) ($person['phone'] ?? '')) ?></td>
          <td><?= e((string) ($person['city'] ?? '')) ?></td>
          <td><?= (int) ($person['is_active'] ?? 1) === 1 ? 'Attivo' : 'Disattivo' ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
<?php require dirname(__DIR__) . '/partials/print-document-end.php'; ?>
