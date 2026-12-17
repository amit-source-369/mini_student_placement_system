<?php
/**
 * CampusHire — Shared Drive Form Fields (create & edit)
 * Expects:
 *   $drive      array  Job row or empty (create mode)
 *   $approved   bool   Whether the authenticated company is approved
 *   $formAction string  Form action URL
 *
 * Departments mirror register-student.php and the eligibility engine.
 */

$drive = $drive ?? [];
$approved = $approved ?? false;

$driveDepartments = [
    'Computer Science & Engineering',
    'Information Technology',
    'Electronics & Communication Engineering',
    'Electrical Engineering',
    'Mechanical Engineering',
    'Civil Engineering',
    'Chemical Engineering',
    'Biotechnology',
    'Data Science & AI',
    'MBA',
    'MCA',
    'Other',
];

$driveJobTypes = [
    'full_time'            => 'Full Time',
    'internship'           => 'Internship',
    'internship_plus_fte'  => 'Internship + FTE',
];

$driveBatches = DriveController::BATCH_YEARS;

$selDepartments = $drive['allowed_departments'] ?? '';
$selDepartments = $selDepartments === '' ? [] : explode(',', $selDepartments);
$selBatches     = $drive['eligible_batch_years'] ?? '';
$selBatches     = $selBatches === '' ? [] : explode(',', $selBatches);

$isPublished = ($drive['status'] ?? '') === 'active';
?>

<form method="POST" action="<?= e($formAction) ?>" class="auth-form" novalidate>
    <?= csrf_field() ?>

    <!-- ── Role & Compensation ── -->
    <fieldset class="form-fieldset">
        <legend class="form-fieldset-legend">Role Details</legend>

        <div class="form-group">
            <label for="title" class="form-label">Drive Title <span class="text-error">*</span></label>
            <input type="text" id="title" name="title" class="form-control" required
                   placeholder="e.g. Associate Software Engineer"
                   value="<?= e($drive['title'] ?? ($_POST['title'] ?? '')) ?>">
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="job_type" class="form-label">Job Type</label>
                <select id="job_type" name="job_type" class="form-control form-select">
                    <?php $curType = $drive['job_type'] ?? ($_POST['job_type'] ?? 'full_time'); ?>
                    <?php foreach ($driveJobTypes as $val => $label): ?>
                        <option value="<?= e($val) ?>" <?= $curType === $val ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="vacancies" class="form-label">Vacancies <span class="text-error">*</span></label>
                <input type="number" id="vacancies" name="vacancies" class="form-control" min="1" max="1000"
                       required value="<?= e($drive['vacancies'] ?? ($_POST['vacancies'] ?? '1')) ?>">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="location" class="form-label">Location <span class="text-error">*</span></label>
                <input type="text" id="location" name="location" class="form-control" required
                       placeholder="e.g. Bengaluru / Hybrid"
                       value="<?= e($drive['location'] ?? ($_POST['location'] ?? '')) ?>">
            </div>
            <div class="form-group">
                <label for="salary_package" class="form-label">Salary / Package <span class="text-error">*</span></label>
                <input type="text" id="salary_package" name="salary_package" class="form-control" required
                       placeholder="e.g. INR 12.0 LPA"
                       value="<?= e($drive['salary_package'] ?? ($_POST['salary_package'] ?? '')) ?>">
            </div>
        </div>

        <div class="form-group">
            <label for="description" class="form-label">Role Description <span class="text-error">*</span></label>
            <textarea id="description" name="description" class="form-control" rows="5" required
                      placeholder="Responsibilities, requirements, selection process…"><?= e($drive['description'] ?? ($_POST['description'] ?? '')) ?></textarea>
        </div>
    </fieldset>

    <!-- ── Eligibility ── -->
    <fieldset class="form-fieldset">
        <legend class="form-fieldset-legend">Eligibility Criteria</legend>

        <div class="form-row">
            <div class="form-group">
                <label for="min_cgpa" class="form-label">Minimum CGPA</label>
                <input type="number" id="min_cgpa" name="min_cgpa" class="form-control" min="0" max="10" step="0.01"
                       value="<?= e($drive['min_cgpa'] ?? ($_POST['min_cgpa'] ?? '0')) ?>">
            </div>
            <div class="form-group">
                <label for="max_backlogs" class="form-label">Maximum Allowed Backlogs</label>
                <input type="number" id="max_backlogs" name="max_backlogs" class="form-control" min="0" max="50"
                       value="<?= e($drive['max_backlogs'] ?? ($_POST['max_backlogs'] ?? '0')) ?>">
            </div>
        </div>

        <div class="form-group">
            <span class="form-label">Eligible Departments <span class="text-error">*</span></span>
            <div class="mt-2" style="display:grid; grid-template-columns:repeat(auto-fill, minmax(240px, 1fr)); gap:8px;">
                <?php foreach ($driveDepartments as $dept): ?>
                    <label class="flex items-center gap-2 body-sm">
                        <input type="checkbox" name="allowed_departments[]" value="<?= e($dept) ?>"
                            <?= in_array($dept, $selDepartments, true) ? 'checked' : '' ?>>
                        <?= e($dept) ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="form-group">
            <span class="form-label">Eligible Batch Years <span class="text-error">*</span></span>
            <div class="mt-2 flex flex-wrap gap-3">
                <?php foreach ($driveBatches as $yr): ?>
                    <label class="flex items-center gap-2 body-sm">
                        <input type="checkbox" name="eligible_batch_years[]" value="<?= (int)$yr ?>"
                            <?= in_array((string)$yr, $selBatches, true) ? 'checked' : '' ?>>
                        <?= (int)$yr ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>
    </fieldset>

    <!-- ── Schedule ── -->
    <fieldset class="form-fieldset">
        <legend class="form-fieldset-legend">Schedule</legend>

        <div class="form-row">
            <div class="form-group">
                <label for="deadline" class="form-label">Application Deadline <span class="text-error">*</span></label>
                <input type="datetime-local" id="deadline" name="deadline" class="form-control" required
                       value="<?= e(!empty($drive['deadline']) ? date('Y-m-d\TH:i', strtotime($drive['deadline'])) : ($_POST['deadline'] ?? '')) ?>">
            </div>
            <div class="form-group">
                <label for="drive_date" class="form-label">Drive / Interview Date (optional)</label>
                <input type="date" id="drive_date" name="drive_date" class="form-control"
                       value="<?= e(!empty($drive['drive_date']) ? date('Y-m-d', strtotime($drive['drive_date'])) : ($_POST['drive_date'] ?? '')) ?>">
            </div>
        </div>
    </fieldset>

    <!-- ── Actions ── -->
    <?php if ($approved): ?>
        <div class="flex gap-3 flex-wrap">
            <?php if ($isPublished): ?>
                <button type="submit" name="action" value="publish" class="btn btn-primary">
                    Update Published Drive
                </button>
                <button type="submit" name="action" value="draft" class="btn btn-ghost">
                    Unpublish &amp; Save as Draft
                </button>
            <?php else: ?>
                <button type="submit" name="action" value="publish" class="btn btn-primary">
                    Publish Drive
                </button>
                <button type="submit" name="action" value="draft" class="btn btn-ghost">
                    Save as Draft
                </button>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="alert alert-info" role="alert">
            Your account is pending approval. You can <strong>save this drive as a draft</strong> now;
            the Publish option becomes available once the Placement Cell approves your company.
        </div>
        <button type="submit" name="action" value="draft" class="btn btn-primary">
            Save as Draft
        </button>
    <?php endif; ?>
</form>
