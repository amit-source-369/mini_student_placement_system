<?php
/**
 * CampusHire — Admin Placement Oversight (Phase 6, read-only)
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/AdminController.php';

require_role('admin');

$placements = AdminController::listPlacements();

$pageTitle = 'Placements & Offers';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1 class="page-title">Placements &amp; Offers</h1>
                <p class="page-subtitle"><?= count($placements) ?> placement record(s) institution-wide.</p>
            </div>
            <div class="page-header-actions">
                <a href="<?= url('admin/reports.php') ?>" class="btn btn-secondary btn-sm">Reports &amp; Analytics</a>
            </div>
        </div>

        <?= render_flash_messages() ?>

        <div class="card p-6">
            <?php if (empty($placements)): ?>
                <p class="text-muted">No placement offers recorded yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr><th>Student</th><th>Company / Drive</th><th>Package</th><th>Designation</th><th>Selection Date</th><th>Status</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($placements as $p): ?>
                                <tr>
                                    <td><strong><?= e($p['first_name'] . ' ' . $p['last_name']) ?></strong> <span class="body-sm text-muted"><?= e($p['roll_number']) ?></span></td>
                                    <td><?= e($p['company_name']) ?><br><span class="body-sm text-muted"><?= e($p['job_title']) ?></span></td>
                                    <td><?= e($p['package_offered']) ?></td>
                                    <td><?= e($p['designation']) ?></td>
                                    <td><?= e(format_date($p['selection_date'])) ?></td>
                                    <td><?= status_badge($p['status']) ?></td>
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
