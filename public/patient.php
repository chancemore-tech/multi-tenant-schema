<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Clinic\Auth;
use Clinic\Database;
use Clinic\View;

Auth::require();
$tenantId = Auth::tenantId();

// The tenant filter sits inside the lookup itself: a valid id belonging to
// another clinic produces the same "not found" as a nonsense id, so patient
// ids cannot be probed across tenants.
$patient = Database::selectOne(
    'SELECT id, record_number, first_name, last_name, date_of_birth, sex, phone
     FROM patients
     WHERE id = :id AND tenant_id = :tenant
     LIMIT 1',
    ['id' => (int) ($_GET['id'] ?? 0), 'tenant' => $tenantId]
);

if ($patient === null) {
    http_response_code(404);
    View::header('Not found');
    echo '<h1>Patient not found</h1><p><a href="/patients.php">Back to patients</a></p>';
    View::footer();
    exit;
}

$visits = Database::select(
    'SELECT v.id, v.visit_date, v.reason, v.notes, u.full_name AS doctor
     FROM visits v
     JOIN users u ON u.id = v.doctor_id AND u.tenant_id = v.tenant_id
     WHERE v.tenant_id = :tenant AND v.patient_id = :patient
     ORDER BY v.visit_date DESC, v.id DESC',
    ['tenant' => $tenantId, 'patient' => $patient['id']]
);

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

View::header($patient['last_name'] . ', ' . $patient['first_name']);
$e = View::e(...);
?>
<h1><?= $e($patient['last_name']) ?>, <?= $e($patient['first_name']) ?>
    <span class="muted"><?= $e($patient['record_number']) ?></span></h1>

<p class="muted">
  Born <?= $e($patient['date_of_birth']) ?> · <?= $e($patient['sex']) ?> ·
  <?= $e($patient['phone'] ?? 'no phone on file') ?>
</p>

<h2 style="font-size:17px">Visit history</h2>

<?php if ($visits === []): ?>
  <p>No visits recorded.</p>
<?php endif; ?>

<?php foreach ($visits as $visit): ?>
  <div class="card" style="max-width:none;margin-bottom:12px">
    <strong><?= $e($visit['visit_date']) ?></strong> — <?= $e($visit['reason']) ?>
    <span class="muted">(<?= $e($visit['doctor']) ?>)</span>
    <div style="margin:6px 0">
      <?php foreach ($dxByVisit[$visit['id']] ?? [] as $dx): ?>
        <span class="tag<?= $dx['is_primary'] ? ' primary' : '' ?>">
          <?= $e($dx['icd10_code']) ?> · <?= $e($dx['description']) ?></span>
      <?php endforeach; ?>
    </div>
    <?php if (!empty($visit['notes'])): ?>
      <div class="muted"><?= nl2br($e($visit['notes'])) ?></div>
    <?php endif; ?>
  </div>
<?php endforeach; ?>

<p><a href="/visit_new.php?patient=<?= (int) $patient['id'] ?>">Record a new visit for this patient →</a></p>
<?php View::footer();
