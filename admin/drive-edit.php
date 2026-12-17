<?php
/**
 * CampusHire — Admin: Edit Drive (Hardening Item 7)
 * Admin edits core drive fields. No per-job approval (Decision 1).
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/AdminController.php';

require_role('admin');

$jobId = (int)($_GET['id'] ?? 0);
$job   = AdminController::getDrive($jobId);

if (!$job) {
    redirect_with_message('admin/drives.php', 'danger', 'Drive not found.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'edit_drive') {
    if (!verify_csrf_token()) {
        redirect_with_message('admin/drive-edit.php?id=' . $jobId, 'danger', 'Security token mismatch. Please try again.');
    }
    $result = AdminController::updateDrive($jobId, $_POST);
    redirect_with_message('admin/drive-edit.php?id=' . $jobId, $result['ok'] ? 'success' : 'danger',
        $result['ok'] ? 'Drive updated.' : ($result['errors'][0] ?? 'Update failed.'));
}

$values = ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'edit_drive' && !empty($editErrors))
    ? array_merge($job, sanitize_input($_POST))
    : $job;

$pageTitle = 'Edit Drive';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content" style="max-width:760px;">
        <div class="page-header">
            <div>
                <h1 class="page-title">Edit Drive</h1>
                <p class="page-subtitle"><?= e($job['company_name']) ?> · <?= status_badge($job['status']) ?></p>
            </div>
            <div class="page-header-actions">
                <a href="<?= url('admin/drives.php') ?>" class="btn btn-ghost btn-sm">&larr; Drives</a>
            </div>
        </div>

        <?= render_flash_messages() ?>

        <?php if (!empty($editErrors)): ?>
            <div class="alert alert-danger" role="alert"><?= e(implode(' ', $editErrors)) ?></div>
        <?php endif; ?>

        <div class="card p-6">
            <form method="POST" action="<?= url('admin/drive-edit.php?id=' . $jobId) ?>" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="form" value="edit_drive">

                <div class="form-group">
                    <label class="form-label">Drive Title <span class="text-error">*</span></label>
                    <input type="text" name="title" class="form-control" required value="<?= e($values['title'] ?? '') ?>">
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Location <span class="text-error">*</span></label>
                        <input type="text" name="location" class="form-control" required value="<?= e($values['location'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Salary / Package <span class="text-error">*</span></label>
                        <input type="text" name="salary_package" class="form-control" required value="<?= e($values['salary_package'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Vacancies <span class="text-error">*</span></label>
                        <input type="number" name="vacancies" class="form-control" min="1" max="1000" required value="<?= e($values['vacancies'] ?? '1') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Application Deadline <span class="text-error">*</span></label>
                        <input type="datetime-local" name="deadline" class="form-control" required
                               value="<?= e(!empty($values['deadline']) ? date('Y-m-d\TH:i', strtotime($values['deadline'])) : '') ?>">
                    </div>
                </div>

                <p class="body-sm text-muted">Eligibility criteria and description remain company-managed; the admin edits operational fields only.</p>
                <button type="submit" class="btn btn-primary mt-2">Save Changes</button>
            </form>
        </div>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
