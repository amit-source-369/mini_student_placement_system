<?php
/**
 * CampusHire — Student Job Details (Hardening Item 5)
 * Single-drive detail view. Only ACTIVE drives from APPROVED companies are
 * viewable; eligibility is computed server-side per the logged-in student;
 * the apply action uses the same guarded ApplicationController::apply().
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/StudentController.php';
require_once __DIR__ . '/../controllers/ApplicationController.php';

require_role('student');

$userId  = current_user_id();
$jobId   = (int)($_GET['id'] ?? 0);
$student = StudentController::getOwnStudent($userId);

// Ownership/integrity: resolve the drive directly from the DB with the
// active+approved constraints — a foreign/draft/closed id simply 404s here.
$db = get_db();
$stmt = $db->prepare(
    "SELECT j.*, c.name AS company_name, c.logo_path
       FROM jobs j
       JOIN companies c ON c.id = j.company_id
      WHERE j.id = ? AND j.status = 'active' AND c.approval_status = 'approved'
      LIMIT 1"
);
$stmt->execute([$jobId]);
$job = $stmt->fetch();

if (!$job || !$student) {
    // Render a friendly not-found card rather than a raw 404
    $pageTitle = 'Drive Not Found';
    require_once __DIR__ . '/../includes/header.php';
    require_once __DIR__ . '/../includes/navbar.php';
    echo '<div class="app-layout"><main class="main-content">';
    echo render_flash_messages();
    echo '<div class="card p-6 text-center"><h1 class="page-title">Drive not found</h1><p class="text-muted mt-2 mb-4">This drive does not exist or is not currently accepting applications.</p><a href="' . url('student/jobs.php') . '" class="btn btn-primary">Back to Drives</a></div>';
    echo '</main></div>';
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

$elig       = StudentController::evaluateEligibility($student, $job);
$appliedIds = [];
foreach (ApplicationController::listOwnApplications($userId) as $a) {
    if (!in_array($a['status'], ['withdrawn', 'rejected'], true)) {
        $appliedIds[] = (int)$a['job_id'];
    }
}
$hasApplied = in_array((int)$job['id'], $appliedIds, true);

// Apply submission (same guarded path as the discovery list)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'apply') {
    if (!verify_csrf_token()) {
        redirect_with_message('student/job-details.php?id=' . $jobId, 'danger', 'Security token mismatch. Please try again.');
    }
    $result = ApplicationController::apply($userId, $jobId);
    redirect_with_message(
        'student/job-details.php?id=' . $jobId,
        $result['ok'] ? 'success' : 'danger',
        $result['ok'] ? 'Application submitted successfully.' : ($result['errors'][0] ?? 'Application failed.')
    );
}

$departments = array_map('trim', explode(',', (string)$job['allowed_departments']));

$pageTitle = $job['title'];
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content" style="max-width:900px;">
        <div class="page-header">
            <div>
                <h1 class="page-title"><?= e($job['title']) ?></h1>
                <p class="page-subtitle"><?= e($job['company_name']) ?> · Posted drive</p>
            </div>
            <div class="page-header-actions">
                <?= $elig['eligible'] ? '<span class="badge badge-success">Eligible</span>' : '<span class="badge badge-danger">Not Eligible</span>' ?>
                <?= deadline_urgency_badge($job['deadline']) ?>
            </div>
        </div>

        <?= render_flash_messages() ?>

        <div class="card p-6 mb-4">
            <h2 class="heading-sm mb-3">Role Overview</h2>
            <div class="drive-meta">
                <span>📍 <?= e($job['location']) ?></span>
                <span>💼 <?= e(ucwords(str_replace('_', ' ', $job['job_type']))) ?></span>
                <span>💰 <?= e($job['salary_package']) ?></span>
                <span>🪑 <?= (int)$job['vacancies'] ?> vacancy(ies)</span>
                <span>⏳ Apply by <?= e(format_datetime($job['deadline'])) ?></span>
                <?php if (!empty($job['drive_date'])): ?><span>📅 Drive date: <?= e(format_date($job['drive_date'])) ?></span><?php endif; ?>
            </div>

            <p class="mt-4" style="white-space:pre-wrap;"><?= e($job['description']) ?></p>
        </div>

        <div class="card p-6 mb-4">
            <h2 class="heading-sm mb-3">Eligibility Criteria</h2>
            <div class="drive-meta">
                <span>CGPA ≥ <?= e(number_format((float)$job['min_cgpa'], 2)) ?></span>
                <span>Backlogs ≤ <?= (int)$job['max_backlogs'] ?></span>
                <span>Batch: <?= e($job['eligible_batch_years']) ?></span>
            </div>
            <div class="mt-3">
                <span class="form-label">Eligible Departments</span>
                <div class="flex flex-wrap gap-2 mt-2">
                    <?php foreach ($departments as $dept): ?>
                        <span class="badge badge-info"><?= e($dept) ?></span>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php if (!$elig['eligible']): ?>
                <h3 class="body-sm font-semibold mt-4 mb-1 text-error">Why you are not eligible:</h3>
                <ul class="body-sm text-error" style="margin:0; padding-left:18px;">
                    <?php foreach ($elig['reasons'] as $reason): ?>
                        <li><?= e($reason) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>

        <div class="card p-6">
            <h2 class="heading-sm mb-3">Your Application</h2>

            <?php if ($hasApplied): ?>
                <p class="body-sm mb-3">You have an active application for this drive.</p>
                <a href="<?= url('student/applications.php') ?>" class="btn btn-secondary btn-sm">Track Application</a>
            <?php elseif ($student['is_application_frozen']): ?>
                <div class="alert alert-warning" role="alert">
                    <strong>Applications Frozen.</strong> You accepted an official placement offer, so new applications are paused (Decision 2).
                </div>
            <?php elseif (!$elig['eligible']): ?>
                <p class="body-sm text-muted">You do not meet the eligibility criteria for this drive, so the apply action is disabled.</p>
            <?php elseif (empty($student['resume_path'])): ?>
                <p class="body-sm mb-3">A resume is required before applying.</p>
                <a href="<?= url('student/profile.php') ?>" class="btn btn-secondary btn-sm">Upload Resume</a>
            <?php else: ?>
                <p class="body-sm mb-3">You are eligible for this drive. Submitting uses your resume on file.</p>
                <form method="POST" action="<?= url('student/job-details.php?id=' . (int)$job['id']) ?>"
                      onsubmit="return confirm('Apply to <?= e($job['title']) ?> at <?= e($job['company_name']) ?>?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="form" value="apply">
                    <button type="submit" class="btn btn-primary">Apply to Drive</button>
                </form>
            <?php endif; ?>
        </div>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
