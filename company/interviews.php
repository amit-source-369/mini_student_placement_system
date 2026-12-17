<?php
/**
 * CampusHire — College Student Placement Management System
 * Recruiter Interview Schedule (Phase 5)
 * Lists interviews for the company's own drives; outcome recording
 * (passed keeps the pipeline, failed rejects the application).
 * Ownership enforced via jobs.company_id → companies.user_id join.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/ApplicationController.php';

require_role('company');

$userId = current_user_id();

// ── Outcome action ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'outcome') {
    if (!verify_csrf_token()) {
        redirect_with_message('company/interviews.php', 'danger', 'Security token mismatch. Please try again.');
    }
    $r = ApplicationController::recordOutcome($userId, (int)($_POST['interview_id'] ?? 0), $_POST['outcome'] ?? '');
    redirect_with_message('company/interviews.php', $r['ok'] ? 'success' : 'danger',
        $r['ok'] ? 'Interview outcome recorded.' : ($r['errors'][0] ?? 'Action failed.'));
}

$interviews = ApplicationController::listOwnInterviews($userId);

$pageTitle = 'Interviews';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1 class="page-title">Interviews</h1>
                <p class="page-subtitle">Scheduled interview rounds for your drives' applicants.</p>
            </div>
            <div class="page-header-actions">
                <a href="<?= url('company/applicants.php') ?>" class="btn btn-secondary btn-sm">Applicants Funnel</a>
            </div>
        </div>

        <?= render_flash_messages() ?>

        <?php if (empty($interviews)): ?>
            <div class="card p-6 text-center">
                <p class="text-muted">No interviews scheduled yet. Schedule one from the Applicants Funnel.</p>
            </div>
        <?php else: ?>
            <div class="card p-6">
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Applicant</th>
                                <th>Drive</th>
                                <th>Round</th>
                                <th>Schedule</th>
                                <th>Mode</th>
                                <th>Status / Outcome</th>
                                <th class="text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($interviews as $i): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($i['first_name'] . ' ' . $i['last_name']) ?></strong><br>
                                        <span class="body-sm text-muted"><?= e($i['roll_number']) ?></span>
                                    </td>
                                    <td><?= e($i['job_title']) ?></td>
                                    <td>
                                        <?= e($i['round_name']) ?><br>
                                        <span class="body-sm text-muted">Round #<?= (int)$i['round_order'] ?></span>
                                    </td>
                                    <td>
                                        <?= e(format_datetime($i['scheduled_at'])) ?><br>
                                        <span class="body-sm text-muted"><?= (int)$i['duration_minutes'] ?> min</span>
                                    </td>
                                    <td>
                                        <?= e(ucfirst($i['mode'])) ?><br>
                                        <?php if ($i['mode'] === 'online'): ?>
                                            <a href="<?= e($i['venue_or_link']) ?>" target="_blank" rel="noopener" class="body-sm text-link">Meeting link</a>
                                        <?php else: ?>
                                            <span class="body-sm text-muted"><?= e($i['venue_or_link']) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?= status_badge($i['status'] === 'scheduled' ? 'scheduled' : $i['status']) ?>
                                        <?php if ($i['outcome'] !== 'pending'): ?>
                                            <span class="badge <?= $i['outcome'] === 'passed' ? 'badge-success' : 'badge-danger' ?> ml-1"><?= e(ucfirst($i['outcome'])) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($i['status'] === 'scheduled'): ?>
                                            <div class="row-actions">
                                                <form method="POST" action="<?= url('company/interviews.php') ?>">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="form" value="outcome">
                                                    <input type="hidden" name="interview_id" value="<?= (int)$i['id'] ?>">
                                                    <input type="hidden" name="outcome" value="passed">
                                                    <button type="submit" class="btn btn-ghost btn-sm">Pass</button>
                                                </form>
                                                <form method="POST" action="<?= url('company/interviews.php') ?>">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="form" value="outcome">
                                                    <input type="hidden" name="interview_id" value="<?= (int)$i['id'] ?>">
                                                    <input type="hidden" name="outcome" value="failed">
                                                    <button type="submit" class="btn btn-ghost btn-sm text-error">Fail</button>
                                                </form>
                                            </div>
                                        <?php else: ?>
                                            <span class="body-sm text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
