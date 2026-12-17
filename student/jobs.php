<?php
/**
 * CampusHire — College Student Placement Management System
 * Student Drive Discovery (Phase 4)
 * Lists ACTIVE drives from APPROVED companies with server-side eligibility
 * evaluation (StudentController::evaluateEligibility). No request input
 * participates in eligibility — only the authenticated student's DB record.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/StudentController.php';
require_once __DIR__ . '/../controllers/ApplicationController.php';

require_role('student');

$userId  = current_user_id();
$student = StudentController::getOwnStudent($userId);

// ── Application submission (server-side eligibility, never POST-supplied) ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'apply') {
    if (!verify_csrf_token()) {
        redirect_with_message('student/jobs.php', 'danger', 'Security token mismatch. Please try again.');
    }
    $result = ApplicationController::apply($userId, (int)($_POST['job_id'] ?? 0));
    redirect_with_message(
        'student/jobs.php',
        $result['ok'] ? 'success' : 'danger',
        $result['ok']
            ? 'Application submitted successfully. Track it under My Applications.'
            : ($result['errors'][0] ?? 'Application failed.')
    );
}

// Already-applied drive ids (to render correct button state)
$appliedJobIds = [];
foreach (ApplicationController::listOwnApplications($userId) as $a) {
    if (!in_array($a['status'], ['withdrawn', 'rejected'], true)) {
        $appliedJobIds[] = (int)$a['job_id'];
    }
}

// ── Search / filters (GET, prepared SQL; eligibility engine stays authoritative) ──
$filters = [
    'q'           => trim((string)($_GET['q'] ?? '')),
    'company_id'  => (int)($_GET['company_id'] ?? 0),
    'job_type'    => (string)($_GET['job_type'] ?? ''),
    'location'    => trim((string)($_GET['location'] ?? '')),
    'min_lpa'     => (float)($_GET['min_lpa'] ?? 0),
    'eligibility' => (string)($_GET['eligibility'] ?? ''),
];
$drives = StudentController::searchDrivesWithEligibility($userId, $filters);
$companies = StudentController::activeDriveCompanies();

$eligibleCount = count(array_filter($drives, fn($d) => $d['eligibility']['eligible']));

$pageTitle = 'Placement Drives';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1 class="page-title">Placement Drives</h1>
                <p class="page-subtitle">
                    <?= count($drives) ?> active drive(s) from approved companies ·
                    <strong class="text-success"><?= $eligibleCount ?></strong> eligible for you
                </p>
            </div>
        </div>

        <?= render_flash_messages() ?>

        <?php if (!empty($student) && $student['is_application_frozen']): ?>
            <div class="alert alert-warning" role="alert">
                <strong>Applications Frozen.</strong>
                Per placement policy, your application privileges are frozen because you have accepted an official placement offer.
                You can still browse drives, but you cannot submit new applications.
            </div>
        <?php endif; ?>

        <!-- ── Search & Filters (server-side; cannot bypass eligibility) ── -->
        <div class="card p-4 mb-4">
            <form method="GET" action="<?= url('student/jobs.php') ?>" class="flex flex-wrap items-end gap-3">
                <div class="form-group mb-0" style="min-width:220px; flex:1;">
                    <label for="q" class="form-label">Search</label>
                    <input type="text" id="q" name="q" class="form-control" placeholder="Title, company, description…"
                           value="<?= e($filters['q']) ?>">
                </div>
                <div class="form-group mb-0">
                    <label for="f_company" class="form-label">Company</label>
                    <select id="f_company" name="company_id" class="form-control form-select">
                        <option value="">All companies</option>
                        <?php foreach ($companies as $c): ?>
                            <option value="<?= (int)$c['id'] ?>" <?= $filters['company_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label for="f_type" class="form-label">Job Type</label>
                    <select id="f_type" name="job_type" class="form-control form-select">
                        <option value="">All types</option>
                        <?php foreach (['full_time' => 'Full Time', 'internship' => 'Internship', 'internship_plus_fte' => 'Internship + FTE'] as $vt => $vl): ?>
                            <option value="<?= e($vt) ?>" <?= $filters['job_type'] === $vt ? 'selected' : '' ?>><?= e($vl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label for="f_loc" class="form-label">Location</label>
                    <input type="text" id="f_loc" name="location" class="form-control" placeholder="e.g. Bengaluru" value="<?= e($filters['location']) ?>">
                </div>
                <div class="form-group mb-0">
                    <label for="f_lpa" class="form-label">Min Package (LPA)</label>
                    <select id="f_lpa" name="min_lpa" class="form-control form-select">
                        <option value="">Any</option>
                        <?php foreach ([3, 5, 8, 10, 15, 20] as $lpa): ?>
                            <option value="<?= $lpa ?>" <?= $filters['min_lpa'] === (float)$lpa ? 'selected' : '' ?>>≥ <?= $lpa ?> LPA</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label for="f_elig" class="form-label">Eligibility</label>
                    <select id="f_elig" name="eligibility" class="form-control form-select">
                        <option value="">All drives</option>
                        <option value="eligible" <?= $filters['eligibility'] === 'eligible' ? 'selected' : '' ?>>Eligible only</option>
                    </select>
                </div>
                <div class="flex gap-2 mb-1">
                    <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                    <a href="<?= url('student/jobs.php') ?>" class="btn btn-ghost btn-sm">Reset</a>
                </div>
            </form>
        </div>

        <?php if (empty($drives)): ?>
            <div class="card p-6 text-center">
                <p class="text-muted">No active placement drives right now. Check back soon!</p>
            </div>
        <?php else: ?>
            <div class="grid grid-cols-2 gap-4">
                <?php foreach ($drives as $d): ?>
                    <?php $elig = $d['eligibility']; ?>
                    <article class="card p-6">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <span class="body-sm text-primary font-semibold"><?= e($d['company_name']) ?></span>
                                <h2 class="heading-sm mt-1"><?= e($d['title']) ?></h2>
                            </div>
                            <div class="flex flex-col items-end gap-1">
                                <?= $elig['eligible']
                                    ? '<span class="badge badge-success">Eligible</span>'
                                    : '<span class="badge badge-danger">Not Eligible</span>' ?>
                                <?= deadline_urgency_badge($d['deadline']) ?>
                            </div>
                        </div>

                        <div class="drive-meta mt-3">
                            <span>📍 <?= e($d['location']) ?></span>
                            <span>💼 <?= e(ucwords(str_replace('_', ' ', $d['job_type']))) ?></span>
                            <span>💰 <?= e($d['salary_package']) ?></span>
                            <span>🪑 <?= (int)$d['vacancies'] ?> vacancy(ies)</span>
                            <span>⏳ Apply by <?= e(format_datetime($d['deadline'])) ?></span>
                        </div>

                        <?php if (!empty($d['description'])): ?>
                            <p class="body-sm text-muted mt-3"><?= e(mb_strimwidth($d['description'], 0, 180, '…')) ?></p>
                        <?php endif; ?>

                        <div class="card mt-3 p-4" style="box-shadow:none; background:var(--color-surface-variant, #F5F7FB);">
                            <h3 class="body-sm font-semibold mb-2">Eligibility Criteria</h3>
                            <div class="drive-meta">
                                <span>CGPA ≥ <?= e(number_format((float)$d['min_cgpa'], 2)) ?></span>
                                <span>Backlogs ≤ <?= (int)$d['max_backlogs'] ?></span>
                                <span>Batch: <?= e($d['eligible_batch_years']) ?></span>
                                <span>Depts: <?= e(implode(', ', array_map('trim', explode(',', $d['allowed_departments'])))) ?></span>
                            </div>

                            <?php if (!$elig['eligible']): ?>
                                <h3 class="body-sm font-semibold mt-3 mb-1 text-error">Why you are not eligible:</h3>
                                <ul class="body-sm text-error" style="margin:0; padding-left:18px;">
                                    <?php foreach ($elig['reasons'] as $reason): ?>
                                        <li><?= e($reason) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>

                        <?php if ($d['status'] !== 'active'): ?>
                            <p class="body-sm text-muted mt-2">This drive is not accepting applications.</p>
                        <?php elseif (in_array((int)$d['id'], $appliedJobIds, true)): ?>
                            <span class="badge badge-success mt-3">Applied</span>
                            <a href="<?= url('student/applications.php') ?>" class="btn btn-ghost btn-sm mt-2">View Application</a>
                        <?php elseif (!$elig['eligible']): ?>
                            <button type="button" class="btn btn-ghost btn-sm mt-3" disabled>Not Eligible — Cannot Apply</button>
                        <?php elseif ($student['is_application_frozen']): ?>
                            <button type="button" class="btn btn-ghost btn-sm mt-3" disabled title="Applications frozen (Decision 2)">Apply — Frozen</button>
                        <?php elseif (empty($student['resume_path'])): ?>
                            <a href="<?= url('student/profile.php') ?>" class="btn btn-secondary btn-sm mt-3">Upload Resume to Apply</a>
                        <?php else: ?>
                            <form method="POST" action="<?= url('student/jobs.php') ?>" class="mt-3"
                                  onsubmit="return confirm('Apply to <?= e($d['title']) ?> at <?= e($d['company_name']) ?>?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="form" value="apply">
                                <input type="hidden" name="job_id" value="<?= (int)$d['id'] ?>">
                                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                            </form>
                        <?php endif; ?>
                        <a href="<?= url('student/job-details.php?id=' . (int)$d['id']) ?>" class="btn btn-ghost btn-sm mt-2">View Details</a>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
