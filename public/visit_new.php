<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Clinic\Auth;
use Clinic\Database;
use Clinic\Icd10;
use Clinic\View;

$user     = Auth::require();
$tenantId = Auth::tenantId();

$errors  = [];
$success = null;

// Patients and doctors offered in the form: this tenant's only. The POST
// handler re-checks ownership anyway — the form is convenience, the WHERE
// clause is the control.
$patients = Database::select(
    'SELECT id, record_number, first_name, last_name
     FROM patients WHERE tenant_id = :tenant
     ORDER BY last_name, first_name',
    ['tenant' => $tenantId]
);

$codes = Database::select('SELECT code, description FROM icd10_codes ORDER BY code');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Auth::checkCsrf();

    $patientId = (int) ($_POST['patient_id'] ?? 0);
    $visitDate = trim((string) ($_POST['visit_date'] ?? ''));
    $reason    = trim((string) ($_POST['reason'] ?? ''));
    $notes     = trim((string) ($_POST['notes'] ?? ''));
    $rawCodes  = array_slice((array) ($_POST['dx'] ?? []), 0, 10);
    $primary   = Icd10::normalize((string) ($_POST['primary_dx'] ?? ''));

    // Ownership check: the posted patient id must belong to this tenant.
    $owned = Database::selectOne(
        'SELECT id FROM patients WHERE id = :id AND tenant_id = :tenant',
        ['id' => $patientId, 'tenant' => $tenantId]
    );

    if ($owned === null) {
        $errors[] = 'Select a patient.';
    }

    $parsedDate = \DateTimeImmutable::createFromFormat('Y-m-d', $visitDate);

    if ($parsedDate === false || $parsedDate->format('Y-m-d') !== $visitDate) {
        $errors[] = 'Visit date must be a valid date (YYYY-MM-DD).';
    }

    if ($reason === '' || mb_strlen($reason) > 255) {
        $errors[] = 'Reason is required (255 characters max).';
    }

    $resolved = Icd10::resolve(array_map(strval(...), $rawCodes));

    if ($resolved['unknown'] !== []) {
        $errors[] = 'Unknown ICD-10-CM code(s): ' . implode(', ', $resolved['unknown']);
    }

    if ($resolved['found'] === []) {
        $errors[] = 'Add at least one diagnosis code.';
    } elseif ($primary !== '' && !isset($resolved['found'][$primary])) {
        $errors[] = 'The primary diagnosis must be one of the entered codes.';
    }

    if ($errors === []) {
        try {
            Database::beginTransaction();

            Database::execute(
                'INSERT INTO visits (tenant_id, patient_id, doctor_id, visit_date, reason, notes)
                 VALUES (:tenant, :patient, :doctor, :date, :reason, :notes)',
                [
                    'tenant'  => $tenantId,
                    'patient' => $patientId,
                    'doctor'  => $user['id'],
                    'date'    => $visitDate,
                    'reason'  => $reason,
                    'notes'   => $notes !== '' ? $notes : null,
                ]
            );

            $visitId = Database::lastInsertId();

            foreach (array_keys($resolved['found']) as $code) {
                Database::execute(
                    'INSERT INTO visit_diagnoses (tenant_id, visit_id, icd10_code, is_primary)
                     VALUES (:tenant, :visit, :code, :primary)',
                    [
                        'tenant'  => $tenantId,
                        'visit'   => $visitId,
                        'code'    => $code,
                        'primary' => (int) ($code === $primary || count($resolved['found']) === 1),
                    ]
                );
            }

            Database::commit();
            $success = "Visit saved (#$visitId) with " . count($resolved['found']) . ' diagnosis code(s).';
        } catch (\Throwable $exception) {
            Database::rollBack();
            error_log('Visit save failed: ' . $exception->getMessage());
            $errors[] = 'The visit could not be saved. Nothing was written.';
        }
    }
}

View::header('New visit');
$e = View::e(...);
$preselect = (int) ($_GET['patient'] ?? 0);
?>
<h1>Record a visit</h1>

<?php foreach ($errors as $error): ?><div class="error"><?= $e($error) ?></div><?php endforeach; ?>
<?php if ($success !== null): ?><div class="ok"><?= $e($success) ?> <a href="/index.php">Back to dashboard</a></div><?php endif; ?>

<form class="card" method="post" action="/visit_new.php">
  <input type="hidden" name="csrf" value="<?= $e(Auth::csrfToken()) ?>">

  <label for="patient_id">Patient</label>
  <select id="patient_id" name="patient_id" required>
    <option value="">— select —</option>
    <?php foreach ($patients as $patient): ?>
      <option value="<?= (int) $patient['id'] ?>" <?= $preselect === (int) $patient['id'] ? 'selected' : '' ?>>
        <?= $e($patient['last_name']) ?>, <?= $e($patient['first_name']) ?> (<?= $e($patient['record_number']) ?>)
      </option>
    <?php endforeach; ?>
  </select>

  <label for="visit_date">Visit date</label>
  <input id="visit_date" name="visit_date" type="date" required value="<?= $e(date('Y-m-d')) ?>">

  <label for="reason">Reason for visit</label>
  <input id="reason" name="reason" required maxlength="255">

  <label for="notes">Notes</label>
  <textarea id="notes" name="notes"></textarea>

  <label>Diagnoses (ICD-10-CM)</label>
  <?php for ($slot = 0; $slot < 4; $slot++): ?>
    <div class="dxrow">
      <input name="dx[]" list="icd10" placeholder="e.g. E11.9" maxlength="8" style="max-width:140px">
      <span class="muted" style="align-self:center">start typing a code, or pick from the list</span>
    </div>
  <?php endfor; ?>

  <datalist id="icd10">
    <?php foreach ($codes as $code): ?>
      <option value="<?= $e($code['code']) ?>"><?= $e($code['description']) ?></option>
    <?php endforeach; ?>
  </datalist>

  <label for="primary_dx">Primary diagnosis (one of the codes above)</label>
  <input id="primary_dx" name="primary_dx" list="icd10" maxlength="8" style="max-width:140px">

  <p class="muted">The doctor recording this visit is you (<?= $e($user['name']) ?>). Codes are
  validated against the reference table; the clinical judgment stays with the clinician.</p>

  <button type="submit">Save visit</button>
</form>
<?php View::footer();
