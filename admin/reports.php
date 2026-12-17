<?php
/**
 * CampusHire — Admin Reports & Analytics (Phase 6)
 * All figures from live queries (AdminController::report*).
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/AdminController.php';

require_role('admin');

$byDepartment = AdminController::reportByDepartment();
$byBatch      = AdminController::reportByBatch();
$byCompany    = AdminController::reportByCompany();
$overall      = AdminController::reportPlacedUnplaced();
$stats        = AdminController::getStats();
$placementPct = $overall['total'] > 0 ? round($overall['placed'] / $overall['total'] * 100, 1) : 0.0;

$pageTitle = 'Reports & Analytics';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1 class="page-title">Reports &amp; Analytics</h1>
                <p class="page-subtitle">Live institutional placement analytics. Export as CSV below.</p>
            </div>
            <div class="page-header-actions">
                <a href="<?= url('admin/report-export.php?type=placements') ?>" class="btn btn-primary btn-sm">Export Placement Report (CSV)</a>
                <a href="<?= url('admin/report-export.php?type=students') ?>" class="btn btn-secondary btn-sm">Export Student Report (CSV)</a>
            </div>
        </div>

        <?= render_flash_messages() ?>

        <!-- Overall -->
        <div class="grid grid-cols-4 gap-4 mt-4">
            <div class="metric-card">
                <div class="metric-card__label">Total Students</div>
                <div class="metric-card__value"><?= $overall['total'] ?></div>
            </div>
            <div class="metric-card metric-card--success">
                <div class="metric-card__label">Placed (Accepted Offers)</div>
                <div class="metric-card__value"><?= $overall['placed'] ?></div>
            </div>
            <div class="metric-card">
                <div class="metric-card__label">Unplaced</div>
                <div class="metric-card__value"><?= $overall['unplaced'] ?></div>
            </div>
            <div class="metric-card">
                <div class="metric-card__label">Placement Rate</div>
                <div class="metric-card__value"><?= $placementPct ?>%</div>
            </div>
            <div class="metric-card">
                <div class="metric-card__label">Total Applications</div>
                <div class="metric-card__value"><?= $stats['applications'] ?></div>
            </div>
            <div class="metric-card">
                <div class="metric-card__label">Shortlisted / Selected</div>
                <div class="metric-card__value"><?= $stats['shortlisted'] ?></div>
            </div>
            <div class="metric-card">
                <div class="metric-card__label">Offers Pending</div>
                <div class="metric-card__value"><?= $stats['offers_pending'] ?></div>
            </div>
            <div class="metric-card">
                <div class="metric-card__label">Active Drives</div>
                <div class="metric-card__value"><?= $stats['drives_active'] ?></div>
            </div>
        </div>

        <!-- By department -->
        <div class="card mt-6 p-6">
            <h2 class="heading-sm mb-4">Placement Progress by Department</h2>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Department</th><th>Students</th><th>Applications</th><th>Shortlisted/Selected</th><th>Placed</th></tr></thead>
                    <tbody>
                        <?php foreach ($byDepartment as $d): ?>
                            <tr>
                                <td><strong><?= e($d['department']) ?></strong></td>
                                <td><?= (int)$d['students'] ?></td>
                                <td><?= (int)$d['applications'] ?></td>
                                <td><?= (int)$d['shortlisted'] ?></td>
                                <td><span class="badge badge-success"><?= (int)$d['placed'] ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- By batch -->
        <div class="card mt-4 p-6">
            <h2 class="heading-sm mb-4">Placement Progress by Batch / Cohort</h2>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Batch Year</th><th>Students</th><th>Applications</th><th>Placed</th></tr></thead>
                    <tbody>
                        <?php foreach ($byBatch as $b): ?>
                            <tr>
                                <td><strong><?= (int)$b['batch_year'] ?></strong></td>
                                <td><?= (int)$b['students'] ?></td>
                                <td><?= (int)$b['applications'] ?></td>
                                <td><span class="badge badge-success"><?= (int)$b['placed'] ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- By company -->
        <div class="card mt-4 p-6">
            <h2 class="heading-sm mb-4">Company-wise Participation</h2>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Company</th><th>Status</th><th>Drives</th><th>Applications</th><th>Placements Accepted</th></tr></thead>
                    <tbody>
                        <?php foreach ($byCompany as $c): ?>
                            <tr>
                                <td><strong><?= e($c['company_name']) ?></strong></td>
                                <td><?= status_badge($c['approval_status']) ?></td>
                                <td><?= (int)$c['drives'] ?></td>
                                <td><?= (int)$c['applications'] ?></td>
                                <td><span class="badge badge-success"><?= (int)$c['placements_accepted'] ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
