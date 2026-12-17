<?php
/**
 * CampusHire — College Student Placement Management System
 * Edit Placement Drive (Phase 3)
 * Ownership: DriveController::getOwnDrive() only returns drives belonging
 * to the authenticated company; foreign ids resolve to a not-found state.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/CompanyController.php';
require_once __DIR__ . '/../controllers/DriveController.php';

require_role('company');

$userId  = current_user_id();
$company = CompanyController::getOwnCompany($userId);
$approved = $company ? ($company['approval_status'] === 'approved') : false;

$jobId = (int)($_GET['id'] ?? 0);
$drive = DriveController::getOwnDrive($userId, $jobId);

if (!$drive) {
    redirect_with_message('company/drives.php', 'danger', 'Drive not found among your company drives.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token()) {
        redirect_with_message('company/drive-edit.php?id=' . $jobId, 'danger', 'Security token mismatch. Please try again.');
    }

    $result = DriveController::update($userId, $jobId, $_POST);

    if (!empty($result['not_found'])) {
        redirect_with_message('company/drives.php', 'danger', $result['errors'][0] ?? 'Drive not found.');
    }

    if ($result['ok']) {
        $msg = ($_POST['action'] ?? 'draft') === 'publish'
            ? 'Drive updated and published successfully.'
            : 'Drive updated successfully.';
        redirect_with_message('company/drives.php', 'success', $msg);
    }

    $formErrors = $result['errors'];
    // Keep the submitted values on the failed round-trip
    $drive = array_merge($drive, sanitize_input($_POST));
}

$pageTitle = 'Edit Drive';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1 class="page-title">Edit Drive</h1>
                <p class="page-subtitle"><?= e($drive['title']) ?> · <?= status_badge($drive['status']) ?></p>
            </div>
            <div class="page-header-actions">
                <a href="<?= url('company/drives.php') ?>" class="btn btn-ghost btn-sm">&larr; Back to Drives</a>
            </div>
        </div>

        <?= render_flash_messages() ?>
        <?php require_once __DIR__ . '/../includes/company_pending_banner.php'; ?>

        <?php if (!empty($formErrors)): ?>
            <div class="alert alert-danger" role="alert">
                <strong>Please fix the following:</strong><br><?= e(implode(' ', $formErrors)) ?>
            </div>
        <?php endif; ?>

        <div class="card p-6">
            <?php
            $formAction = url('company/drive-edit.php?id=' . $jobId);
            require __DIR__ . '/_drive-form.php';
            ?>
        </div>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
