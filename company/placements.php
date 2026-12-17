<?php
/**
 * CampusHire — Company Placements (Phase 6)
 * Lists placement offers on the company's drives with live response status.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/CompanyController.php';
require_once __DIR__ . '/../controllers/PlacementController.php';

require_role('company');

$userId     = current_user_id();
$company    = CompanyController::getOwnCompany($userId);
$placements = PlacementController::listOwnCompanyPlacements($userId);

$pageTitle = 'Placement Offers';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1 class="page-title">Placement Offers</h1>
                <p class="page-subtitle">Offers created for applicants on your drives. Offers come from the Applicants Funnel.</p>
            </div>
            <div class="page-header-actions">
                <a href="<?= url('company/applicants.php') ?>" class="btn btn-primary btn-sm">Applicants Funnel</a>
            </div>
        </div>

        <?= render_flash_messages() ?>
        <?php require_once __DIR__ . '/../includes/company_pending_banner.php'; ?>

        <?php if (empty($placements)): ?>
            <div class="card p-6 text-center">
                <p class="text-muted">No placement offers yet. Shortlist an applicant and use “Make Offer”.</p>
            </div>
        <?php else: ?>
            <div class="card p-6">
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Drive</th>
                                <th>Package</th>
                                <th>Designation</th>
                                <th>Selection Date</th>
                                <th>Status</th>
                                <th>Accepted At</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($placements as $p): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($p['first_name'] . ' ' . $p['last_name']) ?></strong><br>
                                        <span class="body-sm text-muted"><?= e($p['roll_number']) ?> · <?= e($p['department']) ?></span>
                                    </td>
                                    <td><?= e($p['job_title']) ?></td>
                                    <td><?= e($p['package_offered']) ?></td>
                                    <td><?= e($p['designation']) ?></td>
                                    <td><?= e(format_date($p['selection_date'])) ?></td>
                                    <td><?= status_badge($p['status'] === 'offered' ? 'in_progress' : $p['status']) ?>
                                        <?php if ($p['status'] === 'offered'): ?><span class="body-sm text-muted">Awaiting response</span><?php endif; ?>
                                    </td>
                                    <td><?= $p['accepted_at'] ? e(format_datetime($p['accepted_at'])) : '—' ?></td>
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
