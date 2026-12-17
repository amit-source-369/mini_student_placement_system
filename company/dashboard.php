<?php
/**
 * CampusHire — College Student Placement Management System
 * Company Workspace Dashboard (Phase 3)
 * Live recruiter KPIs, recent drives, and Decision 1 pending banner.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/CompanyController.php';
require_once __DIR__ . '/../controllers/DriveController.php';
require_once __DIR__ . '/../controllers/ApplicationController.php';

require_role('company');

$userId  = current_user_id();
$user    = current_user();
$company = CompanyController::getOwnCompany($userId);
$approved = $company ? ($company['approval_status'] === 'approved') : false;
$pipeline = ApplicationController::getCompanyPipelineStats($userId);

// Live workspace KPIs
$activeDrives    = 0;
$draftDrives     = 0;
$closedDrives    = 0;
$totalApplicants = DriveController::countOwnApplications($userId);
$recentDrives    = DriveController::listOwnDrives($userId);

foreach ($recentDrives as $d) {
    if ($d['status'] === 'active')   $activeDrives++;
    if ($d['status'] === 'draft')    $draftDrives++;
    if ($d['status'] === 'closed')   $closedDrives++;
}
$recentDrives = array_slice($recentDrives, 0, 5);

$pageTitle = 'Recruiter Dashboard';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1 class="page-title">Welcome, <?= e($company['name'] ?? $user['name'] ?? 'Recruiter') ?>!</h1>
                <p class="page-subtitle">Your recruiter workspace — drives, applicants, and company profile.</p>
            </div>
            <div class="page-header-actions">
                <a href="<?= url('company/drive-create.php') ?>" class="btn btn-primary btn-sm">+ Post New Drive</a>
            </div>
        </div>

        <?= render_flash_messages() ?>
        <?php require_once __DIR__ . '/../includes/company_pending_banner.php'; ?>

        <div class="grid grid-cols-4 gap-4 mt-4">
            <div class="metric-card">
                <div class="metric-card__label">Active Drives</div>
                <div class="metric-card__value"><?= $activeDrives ?></div>
            </div>
            <div class="metric-card">
                <div class="metric-card__label">Total Applicants</div>
                <div class="metric-card__value"><?= $totalApplicants ?></div>
            </div>
            <div class="metric-card">
                <div class="metric-card__label">Shortlisted</div>
                <div class="metric-card__value"><?= $pipeline['shortlisted'] ?></div>
            </div>
            <div class="metric-card">
                <div class="metric-card__label">Interviews Scheduled</div>
                <div class="metric-card__value"><?= $pipeline['interviews_scheduled'] ?></div>
            </div>
            <div class="metric-card">
                <div class="metric-card__label">Offers Pending Response</div>
                <div class="metric-card__value"><?= $pipeline['offers_pending'] ?></div>
            </div>
            <div class="metric-card metric-card--success">
                <div class="metric-card__label">Offers Accepted</div>
                <div class="metric-card__value"><?= $pipeline['offers_accepted'] ?></div>
            </div>
            <div class="metric-card">
                <div class="metric-card__label">Draft Drives</div>
                <div class="metric-card__value"><?= $draftDrives ?></div>
            </div>
            <div class="metric-card <?= $approved ? '' : 'metric-card--warning' ?>">
                <div class="metric-card__label">Approval Status</div>
                <div class="metric-card__value"><?= status_badge($company['approval_status'] ?? 'pending') ?></div>
            </div>
        </div>

        <div class="card mt-6 p-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="heading-sm">Recent Drives</h2>
                <a href="<?= url('company/drives.php') ?>" class="btn btn-ghost btn-sm">View All</a>
            </div>

            <?php if (empty($recentDrives)): ?>
                <p class="text-muted">No drives yet. <a href="<?= url('company/drive-create.php') ?>">Post your first placement drive</a> to start receiving applications.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Drive</th>
                                <th>Package</th>
                                <th>Deadline</th>
                                <th>Applicants</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentDrives as $d): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($d['title']) ?></strong><br>
                                        <span class="body-sm text-muted"><?= e($d['location']) ?></span>
                                    </td>
                                    <td><?= e($d['salary_package']) ?></td>
                                    <td><?= e(format_datetime($d['deadline'])) ?></td>
                                    <td><?= (int)$d['application_count'] ?></td>
                                    <td><?= status_badge($d['status']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <div class="card mt-4 p-6">
            <h2 class="heading-sm mb-2">Company Details</h2>
            <table class="table">
                <tbody>
                    <tr><td class="table-label">Company Name</td><td><?= e($company['name'] ?? '—') ?></td></tr>
                    <tr><td class="table-label">Email</td><td><?= e($user['email']) ?></td></tr>
                    <tr><td class="table-label">Industry</td><td><?= e($company['industry'] ?? '—') ?></td></tr>
                    <tr><td class="table-label">Location</td><td><?= e($company['location'] ?? '—') ?></td></tr>
                    <tr><td class="table-label">Approval</td><td><?= status_badge($company['approval_status'] ?? 'pending') ?></td></tr>
                </tbody>
            </table>
            <a href="<?= url('company/profile.php') ?>" class="btn btn-secondary btn-sm mt-2">Edit Company Profile</a>
        </div>

        <div class="mt-4">
            <a href="<?= url('logout.php') ?>" class="btn btn-ghost">Sign Out</a>
        </div>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
