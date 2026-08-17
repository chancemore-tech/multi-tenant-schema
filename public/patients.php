<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Clinic\Auth;
use Clinic\Database;
use Clinic\View;

Auth::require();
$tenantId = Auth::tenantId();

$search = trim((string) ($_GET['q'] ?? ''));
$where  = 'p.tenant_id = :tenant';
$params = ['tenant' => $tenantId];

if ($search !== '') {
    $where .= ' AND (p.last_name LIKE :q OR p.first_name LIKE :q OR p.record_number LIKE :q)';
    $params['q'] = '%' . $search . '%';
}

$patients = Database::select(
    "SELECT p.id, p.record_number, p.first_name, p.last_name, p.date_of_birth, p.sex, p.phone,
            COUNT(v.id) AS visit_count,
            MAX(v.visit_date) AS last_visit
     FROM patients p
     LEFT JOIN visits v ON v.patient_id = p.id AND v.tenant_id = p.tenant_id
     WHERE $where
     GROUP BY p.id
     ORDER BY p.last_name, p.first_name",
    $params
);

View::header('Patients');
$e = View::e(...);
?>
<h1>Patients</h1>

<form method="get" action="/patients.php" style="margin-bottom:14px">
  <input name="q" value="<?= $e($search) ?>" placeholder="Search name or record number"
         style="max-width:320px;display:inline-block"> <button type="submit" style="margin-top:0">Search</button>
</form>

<table>
  <tr><th>Record #</th><th>Name</th><th>Date of birth</th><th>Phone</th><th>Visits</th><th>Last visit</th></tr>
  <?php foreach ($patients as $patient): ?>
  <tr>
    <td><?= $e($patient['record_number']) ?></td>
    <td><a href="/patient.php?id=<?= (int) $patient['id'] ?>"><?= $e($patient['last_name']) ?>, <?= $e($patient['first_name']) ?></a></td>
    <td><?= $e($patient['date_of_birth']) ?></td>
    <td><?= $e($patient['phone'] ?? '—') ?></td>
    <td><?= (int) $patient['visit_count'] ?></td>
    <td><?= $e($patient['last_visit'] ?? '—') ?></td>
  </tr>
  <?php endforeach; ?>
</table>
<?php View::footer();
