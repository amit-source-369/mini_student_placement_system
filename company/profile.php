<?php
/**
 * CampusHire — College Student Placement Management System
 * Company Profile — View/Edit Own Profile + Logo Upload (Phase 3)
 * Ownership: CompanyController scopes all reads/writes on session user id.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/CompanyController.php';

require_role('company');

$userId  = current_user_id();
$company = CompanyController::getOwnCompany($userId);

if (!$company) {
    redirect_with_message('logout.php', 'danger', 'Company profile not found. Please contact the Placement Cell.');
}

$approved = $company['approval_status'] === 'approved';

// ── Profile update ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'profile') {
    if (!verify_csrf_token()) {
        redirect_with_message('company/profile.php', 'danger', 'Security token mismatch. Please try again.');
    }
    $result = CompanyController::updateProfile($userId, $_POST);
    if ($result['ok']) {
        redirect_with_message('company/profile.php', 'success', 'Company profile updated successfully.');
    }
    // Fall through with errors rendered below (form repopulated from $_POST)
    $formErrors = $result['errors'];
}

// ── Logo upload ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'logo') {
    if (!verify_csrf_token()) {
        redirect_with_message('company/profile.php', 'danger', 'Security token mismatch. Please try again.');
    }
    $result = CompanyController::uploadLogo($userId, $_FILES['logo'] ?? []);
    if ($result['ok']) {
        redirect_with_message('company/profile.php', 'success', 'Company logo updated successfully.');
    }
    $logoErrors = $result['errors'];
}

// Repopulate: POSTed values (on validation failure) otherwise stored row
$profileValues = $_SERVER['REQUEST_METHOD'] === 'POST' && !empty($formErrors)
    ? array_merge($company, sanitize_input($_POST))
    : $company;

$pageTitle = 'Company Profile';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1 class="page-title">Company Profile</h1>
                <p class="page-subtitle">Manage the information students and the Placement Cell see about your company.</p>
            </div>
        </div>

        <?= render_flash_messages() ?>
        <?php require_once __DIR__ . '/../includes/company_pending_banner.php'; ?>

        <?php if (!empty($formErrors)): ?>
            <div class="alert alert-danger" role="alert"><?= e(implode(' ', $formErrors)) ?></div>
        <?php endif; ?>
        <?php if (!empty($logoErrors)): ?>
            <div class="alert alert-danger" role="alert"><?= e(implode(' ', $logoErrors)) ?></div>
        <?php endif; ?>

        <!-- ── Logo ── -->
        <div class="card p-6 mb-4">
            <h2 class="heading-sm mb-4">Company Logo</h2>
            <div class="logo-upload">
                <div class="logo-preview">
                    <?php if (!empty($company['logo_path']) && is_file(ROOT_DIR . '/' . $company['logo_path'])): ?>
                        <img src="<?= url($company['logo_path']) ?>" alt="Company logo">
                    <?php else: ?>
                        <span class="logo-preview-placeholder"><?= e(mb_strtoupper(mb_substr($company['name'], 0, 1))) ?></span>
                    <?php endif; ?>
                </div>
                <div>
                    <form method="POST" action="<?= url('company/profile.php') ?>" enctype="multipart/form-data" class="flex items-center gap-3">
                        <?= csrf_field() ?>
                        <input type="hidden" name="form" value="logo">
                        <input type="file" name="logo" accept=".jpg,.jpeg,.png,.webp" class="form-control" required>
                        <button type="submit" class="btn btn-secondary btn-sm">Upload Logo</button>
                    </form>
                    <p class="body-sm text-muted mt-2">JPG, PNG, or WebP. Max <?= MAX_UPLOAD_SIZE_BYTES / 1024 / 1024 ?> MB.</p>
                </div>
            </div>
        </div>

        <!-- ── Profile form ── -->
        <div class="card p-6">
            <h2 class="heading-sm mb-4">Company Information</h2>

            <form method="POST" action="<?= url('company/profile.php') ?>" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="form" value="profile">

                <div class="form-row">
                    <div class="form-group">
                        <label for="name" class="form-label">Company Name <span class="text-error">*</span></label>
                        <input type="text" id="name" name="name" class="form-control" required
                               value="<?= e($profileValues['name'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label for="industry" class="form-label">Industry</label>
                        <input type="text" id="industry" name="industry" class="form-control"
                               placeholder="e.g. Information Technology"
                               value="<?= e($profileValues['industry'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="website" class="form-label">Website</label>
                        <input type="url" id="website" name="website" class="form-control"
                               placeholder="https://www.company.com"
                               value="<?= e($profileValues['website'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label for="location" class="form-label">Location</label>
                        <input type="text" id="location" name="location" class="form-control"
                               placeholder="e.g. Bengaluru, India"
                               value="<?= e($profileValues['location'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="contact_person" class="form-label">Contact Person</label>
                        <input type="text" id="contact_person" name="contact_person" class="form-control"
                               placeholder="e.g. Priya Mehta (HR Manager)"
                               value="<?= e($profileValues['contact_person'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label for="contact_phone" class="form-label">Contact Phone</label>
                        <input type="tel" id="contact_phone" name="contact_phone" class="form-control"
                               placeholder="e.g. +91 9876543210"
                               value="<?= e($profileValues['contact_phone'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label for="description" class="form-label">Company Description</label>
                    <textarea id="description" name="description" class="form-control" rows="4"
                              placeholder="Tell students about your company, products, and culture…"><?= e($profileValues['description'] ?? '') ?></textarea>
                </div>

                <div class="mt-4 flex gap-3">
                    <button type="submit" class="btn btn-primary">Save Profile</button>
                    <a href="<?= url('company/dashboard.php') ?>" class="btn btn-ghost">Back to Dashboard</a>
                </div>
            </form>
        </div>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
