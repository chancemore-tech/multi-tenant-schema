<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Clinic\Auth;
use Clinic\Database;
use Clinic\View;

$user     = Auth::require();
$tenantId = Auth::tenantId();

// Everything on this page is scoped by tenant_id — including the joined
// tables, so an id collision in another tenant can never leak through a join.
$visits = Database::select(
    'SELECT v.id, v.visit_date, v.reason,
            p.id AS patient_id, p.first_name, p.last_name, p.record_number,
            u.full_name AS doctor
     FROM visits v
     JOIN patients p ON p.id = v.patient_id AND p.tenant_id = v.tenant_id
     JOIN users    u ON u.id = v.doctor_id  AND u.tenant_id = v.tenant_id
     WHERE v.tenant_id = :tenant
     ORDER BY v.visit_date DESC, v.id DESC
     LIMIT 20',
    ['tenant' => $tenantId]
);

// Diagnoses for the listed visits, fetched in one query rather than one per
// row.
$dxByVisit = [];

if ($visits !== []) {
    $ids          = array_column($visits, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    $rows = Database::select(
        "SELECT d.visit_id, d.icd10_code, d.is_primary, c.description
         FROM visit_diagnoses d
         JOIN icd10_codes c ON c.code = d.icd10_code
         WHERE d.tenant_id = ? AND d.visit_id IN ($placeholders)
         ORDER BY d.is_primary DESC, d.icd10_code",
        array_merge([$tenantId], $ids)
    );

    foreach ($rows as $row) {
        $dxByVisit[$row['visit_id']][] = $row;
    }
}

View::header('Dashboard');
$e = View::e(...);
?>
<h1>Recent visits — <?= $e($user['tenant_name']) ?></h1>

<table>
  <tr><th>Date</th><th>Patient</th><th>Doctor</th><th>Reason</th><th>Diagnoses (ICD-10-CM)</th></tr>
  <?php foreach ($visits as $visit): ?>
  <tr>
    <td><?= $e($visit['visit_date']) ?></td>
    <td><a href="/patient.php?id=<?= (int) $visit['patient_id'] ?>"><?= $e($visit['last_name']) ?>, <?= $e($visit['first_name']) ?></a>
        <span class="muted"><?= $e($visit['record_number']) ?></span></td>
    <td><?= $e($visit['doctor']) ?></td>
    <td><?= $e($visit['reason']) ?></td>
    <td>
      <?php foreach ($dxByVisit[$visit['id']] ?? [] as $dx): ?>
        <span class="tag<?= $dx['is_primary'] ? ' primary' : '' ?>"
              title="<?= $e($dx['description']) ?>"><?= $e($dx['icd10_code']) ?></span>
      <?php endforeach; ?>
    </td>
  </tr>
  <?php endforeach; ?>
</table>

<p class="muted">Showing the 20 most recent visits for your clinic only — data is scoped to
your tenant in every query and enforced again by composite foreign keys in the schema.</p>
<?php View::footer();
