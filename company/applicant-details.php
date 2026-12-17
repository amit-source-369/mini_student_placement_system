<?php
/**
 * CampusHire — Company Applicant Details (Hardening Item 6)
 * Full detail for ONE application on the authenticated company's own drive.
 * Ownership: ApplicationController::getOwnApplicantDetails() joins
 * companies.user_id = session user id — foreign ids resolve to not-found.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/ApplicationController.php';

require_role('company');

$userId = current_user_id();
$appId  = (int)($_GET['id'] ?? 0);
$app    = ApplicationController::getOwnApplicantDetails($userId, $appId);

$pageTitle = 'Applicant Details';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content" style="max-width:900px;">
        <div class="page-header">
            <div>
                <h1 class="page-title">Applicant Details</h1>
                <p class="page-subtitle">Full profile, application state, interview, and offer history.</p>
            </div>
            <div class="page-header-actions">
                <a href="<?= url('company/applicants.php') ?>" class="btn btn-ghost btn-sm">&larr; Applicants Funnel</a>
            </div>
        </div>

        <?= render_flash_messages() ?>

        <?php if (!$app): ?>
            <div class="card p-6 text-center">
                <p class="text-muted">Application not found among your company drives.</p>
            </div>
        <?php else: ?>

            <!-- ── Student profile ── -->
            <div class="card p-6 mb-4">
                <div class="flex items-start justify-between gap-3 flex-wrap">
                    <div>
                        <h2 class="heading-sm"><?= e($app['first_name'] . ' ' . $app['last_name']) ?>
                            <span class="body-sm text-muted ml-2"><?= e($app['roll_number']) ?></span></h2>
                        <div class="drive-meta mt-2">
                            <span>🎓 <?= e($app['department']) ?> · <?= e($app['degree']) ?> · <?= (int)$app['batch_year'] ?></span>
                            <span>📊 CGPA <?= e($app['cgpa']) ?></span>
                            <span>⚠️ <?= (int)$app['active_backlogs'] ?> backlog(s)</span>
                            <span>📧 <?= e($app['student_email']) ?></span>
                            <?php if (!empty($app['phone'])): ?><span>📞 <?= e($app['phone']) ?></span><?php endif; ?>
                        </div>
                        <?php if (!empty($app['skills'])): ?>
                            <p class="body-sm text-muted mt-2 mb-0"><strong>Skills:</strong> <?= e($app['skills']) ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="flex flex-col items-end gap-2">
                        <?= status_badge($app['status']) ?>
                        <span class="body-sm text-muted"><?= e(stage_label($app['current_stage'])) ?></span>
                        <a href="<?= url($app['resume_path']) ?>" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">View Resume</a>
                    </div>
                </div>
            </div>

            <!-- ── Application ── -->
            <div class="card p-6 mb-4">
                <h2 class="heading-sm mb-3">Application</h2>
                <table class="table">
                    <tbody>
                        <tr><td class="table-label">Drive</td><td><?= e($app['job_title']) ?> (<?= e($app['job_location']) ?> · <?= e($app['salary_package']) ?>)</td></tr>
                        <tr><td class="table-label">Applied</td><td><?= e(format_datetime($app['applied_at'])) ?></td></tr>
                        <tr><td class="table-label">Stage</td><td><?= e(stage_label($app['current_stage'])) ?></td></tr>
                        <tr><td class="table-label">Status</td><td><?= status_badge($app['status']) ?></td></tr>
                    </tbody>
                </table>
            </div>

            <!-- ── Interview history ── -->
            <div class="card p-6 mb-4">
                <h2 class="heading-sm mb-3">Interview History</h2>
                <?php if (empty($app['interviews'])): ?>
                    <p class="text-muted mb-0">No interviews scheduled for this application.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table">
                            <thead><tr><th>Round</th><th>Order</th><th>Schedule</th><th>Mode</th><th>Status</th><th>Outcome</th></tr></thead>
                            <tbody>
                                <?php foreach ($app['interviews'] as $iv): ?>
                                    <tr>
                                        <td><?= e($iv['round_name']) ?></td>
                                        <td>#<?= (int)$iv['round_order'] ?></td>
                                        <td><?= e(format_datetime($iv['scheduled_at'])) ?></td>
                                        <td><?= e(ucfirst($iv['mode'])) ?> — <?= e(mb_strimwidth($iv['venue_or_link'], 0, 32, '…')) ?></td>
                                        <td><?= status_badge($iv['status'] === 'scheduled' ? 'scheduled' : $iv['status']) ?></td>
                                        <td><?= $iv['outcome'] === 'pending' ? '—' : '<span class="badge ' . ($iv['outcome'] === 'passed' ? 'badge-success">Passed' : 'badge-danger">Failed') . '</span>' ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- ── Offer / placement history ── -->
            <div class="card p-6 mb-4">
                <h2 class="heading-sm mb-3">Offer / Placement History</h2>
                <?php if (empty($app['placements'])): ?>
                    <p class="text-muted mb-0">No placement offers for this application.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table">
                            <thead><tr><th>Package</th><th>Designation</th><th>Selection Date</th><th>Status</th><th>Accepted At</th></tr></thead>
                            <tbody>
                                <?php foreach ($app['placements'] as $p): ?>
                                    <tr>
                                        <td><?= e($p['package_offered']) ?></td>
                                        <td><?= e($p['designation']) ?></td>
                                        <td><?= e(format_date($p['selection_date'])) ?></td>
                                        <td><?= status_badge($p['status'] === 'offered' ? 'in_progress' : $p['status']) ?></td>
                                        <td><?= $p['accepted_at'] ? e(format_datetime($p['accepted_at'])) : '—' ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

        <?php endif; ?>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
