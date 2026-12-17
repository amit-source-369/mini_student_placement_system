<?php
/**
 * CampusHire — College Student Placement Management System
 * Student Applications — Pipeline Tracking & Withdrawal (Phase 5)
 * Ownership: all queries scoped on students.user_id = session user id.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/stepper.php';
require_once __DIR__ . '/../controllers/ApplicationController.php';

require_role('student');

$userId = current_user_id();

// ── Withdraw action (permitted only while status = in_progress) ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'withdraw') {
    if (!verify_csrf_token()) {
        redirect_with_message('student/applications.php', 'danger', 'Security token mismatch. Please try again.');
    }
    $result = ApplicationController::withdraw($userId, (int)($_POST['application_id'] ?? 0));
    redirect_with_message(
        'student/applications.php',
        $result['ok'] ? 'success' : 'danger',
        $result['ok'] ? 'Application withdrawn.' : ($result['errors'][0] ?? 'Withdrawal failed.')
    );
}

$applications = ApplicationController::listOwnApplications($userId);

$pageTitle = 'My Applications';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1 class="page-title">My Applications</h1>
                <p class="page-subtitle"><?= count($applications) ?> application(s) — track your pipeline from Applied to Placed.</p>
            </div>
            <div class="page-header-actions">
                <a href="<?= url('student/jobs.php') ?>" class="btn btn-primary btn-sm">Browse Drives</a>
            </div>
        </div>

        <?= render_flash_messages() ?>

        <?php if (empty($applications)): ?>
            <div class="card p-6 text-center">
                <p class="text-muted mb-4">You haven't applied to any placement drives yet.</p>
                <a href="<?= url('student/jobs.php') ?>" class="btn btn-primary">Find Eligible Drives</a>
            </div>
        <?php else: ?>
            <?php foreach ($applications as $a): ?>
                <div class="card p-6 mb-4">
                    <div class="flex items-start justify-between gap-3 flex-wrap">
                        <div>
                            <span class="body-sm text-primary font-semibold"><?= e($a['company_name']) ?></span>
                            <h2 class="heading-sm mt-1"><?= e($a['job_title']) ?></h2>
                            <div class="drive-meta mt-2">
                                <span>📍 <?= e($a['job_location']) ?></span>
                                <span>💰 <?= e($a['salary_package']) ?></span>
                                <span>📅 Applied <?= e(format_datetime($a['applied_at'])) ?></span>
                            </div>
                        </div>
                        <div class="flex flex-col items-end gap-2">
                            <?= status_badge($a['status']) ?>
                            <span class="body-sm text-muted"><?= e(stage_label($a['current_stage'])) ?></span>
                        </div>
                    </div>

                    <?= render_pipeline_stepper($a['current_stage'], $a['status']) ?>

                    <div class="flex items-center justify-between gap-3 flex-wrap">
                        <a href="<?= url($a['resume_path']) ?>" target="_blank" rel="noopener" class="body-sm text-link">Resume submitted</a>
                        <?php if ($a['status'] === 'in_progress'): ?>
                            <form method="POST" action="<?= url('student/applications.php') ?>"
                                  onsubmit="return confirm('Withdraw this application? This cannot be undone.');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="form" value="withdraw">
                                <input type="hidden" name="application_id" value="<?= (int)$a['id'] ?>">
                                <button type="submit" class="btn btn-ghost btn-sm text-error">Withdraw</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
