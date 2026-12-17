<?php
/**
 * CampusHire — College Student Placement Management System
 * Post New Placement Drive (Phase 3)
 * Pending companies: form renders draft-only (Decision 1 enforced again
 * server-side inside DriveController::create()).
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/CompanyController.php';
require_once __DIR__ . '/../controllers/DriveController.php';

require_role('company');

$userId  = current_user_id();
$company = CompanyController::getOwnCompany($userId);
$approved = $company ? ($company['approval_status'] === 'approved') : false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token()) {
        redirect_with_message('company/drive-create.php', 'danger', 'Security token mismatch. Please try again.');
    }

    $result = DriveController::create($userId, $_POST);

    if ($result['ok']) {
        $msg = ($_POST['action'] ?? 'draft') === 'publish'
            ? 'Drive published successfully. Eligible students can now discover and apply.'
            : 'Drive saved as draft. Publish it after completing the details.';
        redirect_with_message('company/drives.php', 'success', $msg);
    }

    $formErrors = $result['errors'];
}

$drive = []; // create mode: empty model (values fall back to $_POST in the partial)

$pageTitle = 'Post New Drive';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1 class="page-title">Post New Placement Drive</h1>
                <p class="page-subtitle">Provide complete role, eligibility, and schedule information.</p>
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
            $formAction = url('company/drive-create.php');
            require __DIR__ . '/_drive-form.php';
            ?>
        </div>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
