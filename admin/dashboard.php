<?php
/**
 * CampusHire — Admin / Placement Cell Dashboard (Phase 6)
 * Live institutional KPIs, pending-approval queue preview, recent activity.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/AdminController.php';

require_role('admin');

$user  = current_user();
$stats = AdminController::getStats();
$overall = AdminController::reportPlacedUnplaced();
$placementPct = $overall['total'] > 0 ? round($overall['placed'] / $overall['total'] * 100, 1) : 0.0;
$pendingCompanies = AdminController::listCompanies('pending');
$recentApplications = array_slice(AdminController::listApplications(), 0, 5);

// Pending-action indicators (live SQL)
$pendingActions = [];
if ($stats['companies_pending'] > 0) {
    $pendingActions[] = ['label' => $stats['companies_pending'] . ' company approval(s) waiting', 'url' => 'admin/companies.php?status=pending', 'type' => 'warning'];
}
if ($stats['unread_messages'] > 0) {
    $pendingActions[] = ['label' => $stats['unread_messages'] . ' unread inquiry message(s)', 'url' => 'admin/messages.php', 'type' => 'info'];
}
if ($stats['offers_pending'] > 0) {
    $pendingActions[] = ['label' => $stats['offers_pending'] . ' placement offer(s) awaiting student response', 'url' => 'admin/placements.php', 'type' => 'info'];
}

$pageTitle = 'Placement Cell Dashboard';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1 class="page-title">Placement Cell Dashboard</h1>
                <p class="page-subtitle">Institutional overview — companies, drives, applications, and placements.</p>
            </div>
            <div class="page-header-actions">
                <span class="badge badge-success">Admin</span>
            </div>
        </div>

        <?= render_flash_messages() ?>

        <div class="grid grid-cols-4 gap-4 mt-4">
            <div class="metric-card">
                <div class="metric-card__label">Registered Students</div>
                <div class="metric-card__value"><?= $stats['students'] ?></div>
            </div>
            <div class="metric-card">
                <div class="metric-card__label">Approved Companies</div>
                <div class="metric-card__value"><?= $stats['companies_approved'] ?></div>
            </div>
            <div class="metric-card metric-card--warning">
                <div class="metric-card__label">Pending Approvals</div>
                <div class="metric-card__value"><?= $stats['companies_pending'] ?></div>
            </div>
            <div class="metric-card">
                <div class="metric-card__label">Active Drives</div>
                <div class="metric-card__value"><?= $stats['drives_active'] ?></div>
            </div>
            <div class="metric-card">
                <div class="metric-card__label">Total Applications</div>
                <div class="metric-card__value"><?= $stats['applications'] ?></div>
            </div>
            <div class="metric-card">
                <div class="metric-card__label">Shortlisted / Selected</div>
                <div class="metric-card__value"><?= $stats['shortlisted'] ?></div>
            </div>
            <div class="metric-card metric-card--success">
                <div class="metric-card__label">Placements Accepted</div>
                <div class="metric-card__value"><?= $stats['placements_accepted'] ?></div>
            </div>
            <div class="metric-card">
                <div class="metric-card__label">Unread Inquiries</div>
                <div class="metric-card__value"><?= $stats['unread_messages'] ?></div>
            </div>
            <div class="metric-card">
                <div class="metric-card__label">Placement Percentage</div>
                <div class="metric-card__value"><?= $placementPct ?>%</div>
            </div>
            <div class="metric-card">
                <div class="metric-card__label">Offers Pending Response</div>
                <div class="metric-card__value"><?= $stats['offers_pending'] ?></div>
            </div>
        </div>

        <?php if (!empty($pendingActions)): ?>
            <div class="card mt-6 p-6" style="border-left:4px solid var(--color-secondary);">
                <h2 class="heading-sm mb-3">Pending Actions</h2>
                <?php foreach ($pendingActions as $pa): ?>
                    <p class="body-sm mb-2">
                        <span class="badge <?= $pa['type'] === 'warning' ? 'badge-warning' : 'badge-info' ?>">Action</span>
                        <a href="<?= url($pa['url']) ?>" class="text-link ml-2"><?= e($pa['label']) ?></a>
                    </p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($pendingCompanies)): ?>
            <div class="card mt-6 p-6" style="border-left:4px solid var(--color-warning, #F59E0B);">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="heading-sm">Company Approval Queue (<?= count($pendingCompanies) ?>)</h2>
                    <a href="<?= url('admin/companies.php?status=pending') ?>" class="btn btn-secondary btn-sm">Review All</a>
                </div>
                <table class="table">
                    <tbody>
                        <?php foreach (array_slice($pendingCompanies, 0, 3) as $c): ?>
                            <tr>
                                <td><strong><?= e($c['name']) ?></strong><br><span class="body-sm text-muted"><?= e($c['email']) ?></span></td>
                                <td><?= e($c['industry'] ?: '—') ?></td>
                                <td class="text-right"><span class="badge badge-warning">Pending</span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <div class="card mt-4 p-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="heading-sm">Recent Applications</h2>
                <a href="<?= url('admin/applications.php') ?>" class="btn btn-ghost btn-sm">View All</a>
            </div>
            <?php if (empty($recentApplications)): ?>
                <p class="text-muted">No applications yet.</p>
            <?php else: ?>
                <table class="table">
                    <thead><tr><th>Student</th><th>Drive</th><th>Company</th><th>Applied</th><th>Status</th></tr></thead>
                    <tbody>
                        <?php foreach ($recentApplications as $a): ?>
                            <tr>
                                <td><strong><?= e($a['first_name'] . ' ' . $a['last_name']) ?></strong> <span class="body-sm text-muted"><?= e($a['roll_number']) ?></span></td>
                                <td><?= e($a['job_title']) ?></td>
                                <td><?= e($a['company_name']) ?></td>
                                <td><?= e(format_datetime($a['applied_at'])) ?></td>
                                <td><?= status_badge($a['status']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <div class="card mt-4 p-6">
            <h2 class="heading-sm mb-2">Signed in as Admin</h2>
            <table class="table">
                <tbody>
                    <tr><td class="table-label">Email</td><td><?= e($user['email']) ?></td></tr>
                    <tr><td class="table-label">Role</td><td><?= status_badge('active') ?> Administrator</td></tr>
                </tbody>
            </table>
        </div>

        <div class="mt-4">
            <a href="<?= url('logout.php') ?>" class="btn btn-ghost">Sign Out</a>
        </div>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
