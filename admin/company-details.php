<?php
/**
 * CampusHire — Admin: Company Details (Hardening Item 7)
 * Edit profile fields + deactivate/reactivate the login. Approval/rejection
 * workflow retained on admin/companies.php (Decision 1 preserved).
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/AdminController.php';

require_role('admin');

$adminId   = current_user_id();
$companyId = (int)($_GET['id'] ?? 0);

$db = get_db();
$stmt = $db->prepare(
    'SELECT c.*, u.email, u.status AS user_status, u.id AS user_id
       FROM companies c JOIN users u ON u.id = c.user_id
      WHERE c.id = ? LIMIT 1'
);
$stmt->execute([$companyId]);
$company = $stmt->fetch();

if (!$company) {
    redirect_with_message('admin/companies.php', 'danger', 'Company not found.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token()) {
        redirect_with_message('admin/company-details.php?id=' . $companyId, 'danger', 'Security token mismatch. Please try again.');
    }

    $form = $_POST['form'] ?? '';
    if ($form === 'edit_company') {
        $result = AdminController::updateCompany($companyId, $_POST);
        redirect_with_message('admin/company-details.php?id=' . $companyId, $result['ok'] ? 'success' : 'danger',
            $result['ok'] ? 'Company updated.' : ($result['errors'][0] ?? 'Update failed.'));
    }
    if ($form === 'set_status') {
        $status = ($_POST['status'] ?? '') === 'active' ? 'active' : 'inactive';
        $result = AdminController::setUserStatus($adminId, (int)$company['user_id'], $status);
        redirect_with_message('admin/company-details.php?id=' . $companyId, $result['ok'] ? 'success' : 'danger',
            $result['ok'] ? ($status === 'active' ? 'Account reactivated — sign-in allowed.' : 'Account deactivated — sign-in blocked.') : ($result['errors'][0] ?? 'Action failed.'));
    }
    redirect('admin/company-details.php?id=' . $companyId);
}

$values = ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'edit_company' && !empty($editErrors))
    ? array_merge($company, sanitize_input($_POST))
    : $company;

$pageTitle = 'Company Details';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content" style="max-width:860px;">
        <div class="page-header">
            <div>
                <h1 class="page-title"><?= e($company['name']) ?></h1>
                <p class="page-subtitle"><?= e($company['email']) ?></p>
            </div>
            <div class="page-header-actions">
                <?= status_badge($company['approval_status']) ?>
                <?= $company['user_status'] === 'active' ? '<span class="badge badge-success">Active</span>' : '<span class="badge badge-neutral">Deactivated</span>' ?>
            </div>
        </div>

        <?= render_flash_messages() ?>

        <!-- Account actions -->
        <div class="card p-4 mb-4">
            <div class="flex gap-2 flex-wrap items-center">
                <form method="POST" action="<?= url('admin/company-details.php?id=' . $companyId) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="form" value="set_status">
                    <?php if ($company['user_status'] === 'active'): ?>
                        <input type="hidden" name="status" value="inactive">
                        <button type="submit" class="btn btn-ghost btn-sm text-error"
                                onclick="return confirm('Deactivate this company login? The recruiter will no longer be able to sign in.');">Deactivate Account</button>
                    <?php else: ?>
                        <input type="hidden" name="status" value="active">
                        <button type="submit" class="btn btn-secondary btn-sm">Reactivate Account</button>
                    <?php endif; ?>
                </form>
                <span class="body-sm text-muted">Approval status is managed from the
                    <a href="<?= url('admin/companies.php') ?>" class="text-link">Companies list</a> (Approve/Reject).</span>
            </div>
        </div>

        <?php if (!empty($editErrors)): ?>
            <div class="alert alert-danger" role="alert"><?= e(implode(' ', $editErrors)) ?></div>
        <?php endif; ?>

        <div class="card p-6">
            <h2 class="heading-sm mb-4">Edit Company</h2>
            <form method="POST" action="<?= url('admin/company-details.php?id=' . $companyId) ?>" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="form" value="edit_company">

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Company Name <span class="text-error">*</span></label>
                        <input type="text" name="name" class="form-control" required value="<?= e($values['name'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Industry</label>
                        <input type="text" name="industry" class="form-control" value="<?= e($values['industry'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Website</label>
                        <input type="url" name="website" class="form-control" value="<?= e($values['website'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Location</label>
                        <input type="text" name="location" class="form-control" value="<?= e($values['location'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Contact Person</label>
                        <input type="text" name="contact_person" class="form-control" value="<?= e($values['contact_person'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Contact Phone</label>
                        <input type="text" name="contact_phone" class="form-control" value="<?= e($values['contact_phone'] ?? '') ?>">
                    </div>
                </div>

                <button type="submit" class="btn btn-primary mt-3">Save Changes</button>
            </form>
        </div>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
