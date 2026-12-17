<?php
/**
 * CampusHire — Admin Application Oversight (Phase 6, read-only)
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/AdminController.php';

require_role('admin');

$applications = AdminController::listApplications();

$pageTitle = 'Applications';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1 class="page-title">Applications</h1>
                <p class="page-subtitle"><?= count($applications) ?> application(s) institution-wide.</p>
            </div>
        </div>

        <?= render_flash_messages() ?>

        <div class="card p-6">
            <?php if (empty($applications)): ?>
                <p class="text-muted">No applications yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr><th>Student</th><th>Drive</th><th>Company</th><th>Applied</th><th>Stage</th><th>Status</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($applications as $a): ?>
                                <tr>
                                    <td><strong><?= e($a['first_name'] . ' ' . $a['last_name']) ?></strong> <span class="body-sm text-muted"><?= e($a['roll_number']) ?></span></td>
                                    <td><?= e($a['job_title']) ?></td>
                                    <td><?= e($a['company_name']) ?></td>
                                    <td><?= e(format_datetime($a['applied_at'])) ?></td>
                                    <td><?= e(stage_label($a['current_stage'])) ?></td>
                                    <td><?= status_badge($a['status']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
