<?php
/**
 * CampusHire — College Student Placement Management System
 * Recruiter Applicant Management (Phase 5)
 * Ownership: every query/action joins jobs.company_id → companies.user_id
 * = session user id. Cross-company access is impossible by construction.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/CompanyController.php';
require_once __DIR__ . '/../controllers/ApplicationController.php';
require_once __DIR__ . '/../controllers/PlacementController.php';

require_role('company');

$userId  = current_user_id();
$company = CompanyController::getOwnCompany($userId);

// ── Row actions: shortlist / reject / schedule / select / offer ──
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token()) {
        redirect_with_message('company/applicants.php', 'danger', 'Security token mismatch. Please try again.');
    }
    $appId  = (int)($_POST['application_id'] ?? 0);
    $action = $_POST['form'] ?? '';

    if ($action === 'shortlist') {
        $r = ApplicationController::shortlist($userId, $appId);
        redirect_with_message('company/applicants.php', $r['ok'] ? 'success' : 'danger',
            $r['ok'] ? 'Applicant shortlisted.' : ($r['errors'][0] ?? 'Action failed.'));
    }

    if ($action === 'reject') {
        $r = ApplicationController::reject($userId, $appId);
        redirect_with_message('company/applicants.php', $r['ok'] ? 'success' : 'danger',
            $r['ok'] ? 'Applicant rejected.' : ($r['errors'][0] ?? 'Action failed.'));
    }

    if ($action === 'select') {
        $r = PlacementController::markSelected($userId, $appId);
        redirect_with_message('company/applicants.php', $r['ok'] ? 'success' : 'danger',
            $r['ok'] ? 'Applicant marked as selected.' : ($r['errors'][0] ?? 'Action failed.'));
    }

    if ($action === 'offer') {
        $r = PlacementController::createOffer($userId, $appId, $_POST);
        redirect_with_message('company/placements.php', $r['ok'] ? 'success' : 'danger',
            $r['ok'] ? 'Placement offer created. The student can now respond from their Offers page.' : ($r['errors'][0] ?? 'Offer failed.'));
    }

    if ($action === 'schedule') {
        $post = $_POST;
        $post['application_id'] = $appId;
        $r = ApplicationController::scheduleInterview($userId, $appId, $post);
        redirect_with_message('company/applicants.php', $r['ok'] ? 'success' : 'danger',
            $r['ok'] ? 'Interview scheduled and applicant moved to the interview stage.' : ($r['errors'][0] ?? 'Scheduling failed.'));
    }

    redirect('company/applicants.php');
}

$filterJobId = isset($_GET['job_id']) && $_GET['job_id'] !== '' ? (int)$_GET['job_id'] : null;
$filters = [
    'q'          => trim((string)($_GET['q'] ?? '')),
    'department' => trim((string)($_GET['department'] ?? '')),
    'status'     => (string)($_GET['status'] ?? ''),
    'stage'      => (string)($_GET['stage'] ?? ''),
];
$applicants = ApplicationController::listOwnApplicants($userId, $filterJobId, $filters);

// Distinct own drive titles for the filter dropdown
$db = get_db();
$ownDrives = $db->prepare('SELECT j.id, j.title FROM jobs j JOIN companies c ON c.id = j.company_id WHERE c.user_id = ? ORDER BY j.title');
$ownDrives->execute([$userId]);
$ownDrives = $ownDrives->fetchAll();

// Distinct departments across the company's applicants (dropdown)
$depts = $db->prepare(
    'SELECT DISTINCT s.department
       FROM applications a
       JOIN students s  ON s.id = a.student_id
       JOIN jobs j      ON j.id = a.job_id
       JOIN companies c ON c.id = j.company_id
      WHERE c.user_id = ? ORDER BY s.department'
);
$depts->execute([$userId]);
$departments = $depts->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = 'Applicants Funnel';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1 class="page-title">Applicants Funnel</h1>
                <p class="page-subtitle">Applicants across your company's placement drives.</p>
            </div>
            <div class="page-header-actions">
                <a href="<?= url('company/interviews.php') ?>" class="btn btn-secondary btn-sm">Interview Schedule</a>
            </div>
        </div>

        <?= render_flash_messages() ?>
        <?php require_once __DIR__ . '/../includes/company_pending_banner.php'; ?>

        <?php if (!empty($ownDrives)): ?>
        <div class="card p-4 mb-4">
            <form method="GET" action="<?= url('company/applicants.php') ?>" class="flex flex-wrap items-end gap-3">
                <div class="form-group mb-0" style="min-width:200px; flex:1;">
                    <label for="q" class="form-label">Search applicant</label>
                    <input type="text" id="q" name="q" class="form-control" placeholder="Name or roll number…" value="<?= e($filters['q']) ?>">
                </div>
                <div class="form-group mb-0">
                    <label for="job_id" class="form-label">Drive</label>
                    <select name="job_id" id="job_id" class="form-control form-select">
                        <option value="">All drives</option>
                        <?php foreach ($ownDrives as $d): ?>
                            <option value="<?= (int)$d['id'] ?>" <?= $filterJobId === (int)$d['id'] ? 'selected' : '' ?>>
                                <?= e($d['title']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label for="department" class="form-label">Department</label>
                    <select name="department" id="department" class="form-control form-select">
                        <option value="">All</option>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?= e($dept) ?>" <?= $filters['department'] === $dept ? 'selected' : '' ?>><?= e($dept) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label for="status" class="form-label">Status</label>
                    <select name="status" id="status" class="form-control form-select">
                        <option value="">All</option>
                        <?php foreach (['in_progress' => 'In Progress', 'shortlisted' => 'Shortlisted', 'selected' => 'Selected', 'rejected' => 'Rejected', 'withdrawn' => 'Withdrawn'] as $vk => $vl): ?>
                            <option value="<?= e($vk) ?>" <?= $filters['status'] === $vk ? 'selected' : '' ?>><?= e($vl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label for="stage" class="form-label">Stage</label>
                    <select name="stage" id="stage" class="form-control form-select">
                        <option value="">All</option>
                        <?php foreach (['applied' => 'Applied', 'assessment' => 'OA / Assessment', 'technical_interview' => 'Technical', 'hr_interview' => 'HR Round', 'selected' => 'Selected'] as $vk => $vl): ?>
                            <option value="<?= e($vk) ?>" <?= $filters['stage'] === $vk ? 'selected' : '' ?>><?= e($vl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="flex gap-2 mb-1">
                    <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                    <a href="<?= url('company/applicants.php') ?>" class="btn btn-ghost btn-sm">Reset</a>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <?php if (empty($applicants)): ?>
            <div class="card p-6 text-center">
                <p class="text-muted">No applicants yet. Publish drives to start receiving applications.</p>
            </div>
        <?php else: ?>
            <?php foreach ($applicants as $ap): ?>
                <div class="card p-6 mb-4">
                    <div class="flex items-start justify-between gap-3 flex-wrap">
                        <div>
                            <h2 class="heading-sm"><?= e($ap['first_name'] . ' ' . $ap['last_name']) ?>
                                <span class="body-sm text-muted ml-2"><?= e($ap['roll_number']) ?></span></h2>
                            <div class="drive-meta mt-2">
                                <span>🎯 <?= e($ap['job_title']) ?></span>
                                <span>🎓 <?= e($ap['department']) ?> · <?= e($ap['degree']) ?> · <?= (int)$ap['batch_year'] ?></span>
                                <span>📊 CGPA <?= e($ap['cgpa']) ?></span>
                                <span>⚠️ <?= (int)$ap['active_backlogs'] ?> backlog(s)</span>
                                <span>📅 Applied <?= e(format_datetime($ap['applied_at'])) ?></span>
                            </div>
                            <?php if (!empty($ap['skills'])): ?>
                                <p class="body-sm text-muted mt-2"><strong>Skills:</strong> <?= e($ap['skills']) ?></p>
                            <?php endif; ?>
                        </div>
                        <div class="flex flex-col items-end gap-2">
                            <?= status_badge($ap['status']) ?>
                            <span class="body-sm text-muted"><?= e(stage_label($ap['current_stage'])) ?></span>
                            <a href="<?= url('company/applicant-details.php?id=' . (int)$ap['application_id']) ?>" class="btn btn-secondary btn-sm">View Details</a>
                            <a href="<?= url($ap['resume_path']) ?>" target="_blank" rel="noopener" class="btn btn-ghost btn-sm">View Resume</a>
                        </div>
                    </div>

                    <?php if (!in_array($ap['status'], ['rejected', 'withdrawn'], true)): ?>
                        <div class="flex gap-2 flex-wrap mt-4 pt-4" style="border-top:1px solid var(--color-outline-variant);">
                            <?php if ($ap['status'] === 'in_progress'): ?>
                                <form method="POST" action="<?= url('company/applicants.php') ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="form" value="shortlist">
                                    <input type="hidden" name="application_id" value="<?= (int)$ap['application_id'] ?>">
                                    <button type="submit" class="btn btn-secondary btn-sm">Shortlist</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($ap['status'] === 'shortlisted'): ?>
                                <form method="POST" action="<?= url('company/applicants.php') ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="form" value="select">
                                    <input type="hidden" name="application_id" value="<?= (int)$ap['application_id'] ?>">
                                    <button type="submit" class="btn btn-primary btn-sm">Mark Selected</button>
                                </form>
                            <?php endif; ?>
                            <form method="POST" action="<?= url('company/applicants.php') ?>"
                                  onsubmit="return confirm('Reject this applicant? This cannot be undone.');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="form" value="reject">
                                <input type="hidden" name="application_id" value="<?= (int)$ap['application_id'] ?>">
                                <button type="submit" class="btn btn-ghost btn-sm text-error">Reject</button>
                            </form>
                            <button type="button" class="btn btn-primary btn-sm"
                                    onclick="document.getElementById('sched-<?= (int)$ap['application_id'] ?>').classList.toggle('hidden')">
                                Schedule Interview
                            </button>
                            <?php if (in_array($ap['status'], ['shortlisted', 'selected'], true)): ?>
                                <button type="button" class="btn btn-secondary btn-sm"
                                        onclick="document.getElementById('offer-<?= (int)$ap['application_id'] ?>').classList.toggle('hidden')">
                                    Make Offer
                                </button>
                            <?php endif; ?>
                        </div>

                        <?php if (in_array($ap['status'], ['shortlisted', 'selected'], true)): ?>
                        <form method="POST" action="<?= url('company/applicants.php') ?>" id="offer-<?= (int)$ap['application_id'] ?>" class="hidden mt-4" style="border-top:1px solid var(--color-outline-variant); padding-top:var(--space-md);">
                            <?= csrf_field() ?>
                            <input type="hidden" name="form" value="offer">
                            <input type="hidden" name="application_id" value="<?= (int)$ap['application_id'] ?>">
                            <h3 class="body-sm font-semibold mb-2">Placement Offer</h3>
                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Package Offered <span class="text-error">*</span></label>
                                    <input type="text" name="package_offered" class="form-control" required placeholder="e.g. INR 12.0 LPA">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Designation <span class="text-error">*</span></label>
                                    <input type="text" name="designation" class="form-control" required placeholder="e.g. Software Engineer I">
                                </div>
                            </div>
                            <div class="form-group" style="max-width:320px;">
                                <label class="form-label">Selection Date <span class="text-error">*</span></label>
                                <input type="date" name="selection_date" class="form-control" required>
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm">Create Offer</button>
                            <p class="body-sm text-muted mt-2">The student accepts or declines from their Offers page. Applications freeze only after the student accepts (Decision 2).</p>
                        </form>
                        <?php endif; ?>

                        <form method="POST" action="<?= url('company/applicants.php') ?>" id="sched-<?= (int)$ap['application_id'] ?>" class="hidden mt-4" style="border-top:1px solid var(--color-outline-variant); padding-top:var(--space-md);">
                            <?= csrf_field() ?>
                            <input type="hidden" name="form" value="schedule">
                            <input type="hidden" name="application_id" value="<?= (int)$ap['application_id'] ?>">
                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Round Name <span class="text-error">*</span></label>
                                    <input type="text" name="round_name" class="form-control" required
                                           placeholder="e.g. Technical Round 1 / HR Round">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Round Order <span class="text-error">*</span></label>
                                    <input type="number" name="round_order" class="form-control" min="1" max="20" required value="1">
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Date &amp; Time <span class="text-error">*</span></label>
                                    <input type="datetime-local" name="scheduled_at" class="form-control" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Mode</label>
                                    <select name="mode" class="form-control form-select">
                                        <option value="online">Online</option>
                                        <option value="offline">Offline</option>
                                    </select>
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Meeting Link / Venue <span class="text-error">*</span></label>
                                    <input type="text" name="venue_or_link" class="form-control" required
                                           placeholder="https://meet.example.com/x  or  Seminar Hall B">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Duration (minutes)</label>
                                    <input type="number" name="duration_minutes" class="form-control" min="5" max="480" value="45">
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Instructions (optional)</label>
                                <input type="text" name="instructions" class="form-control" placeholder="Join 5 minutes early with your resume">
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm">Confirm Interview</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
