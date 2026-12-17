<?php
/**
 * CampusHire — College Student Placement Management System
 * Company Drives — List Own Placement Drives (Phase 3)
 * Close / delete actions route through DriveController with ownership checks.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/CompanyController.php';
require_once __DIR__ . '/../controllers/DriveController.php';

require_role('company');

$userId  = current_user_id();
$company = CompanyController::getOwnCompany($userId);
$approved = $company ? ($company['approval_status'] === 'approved') : false;

// Row actions: close & delete (POST, CSRF-protected)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token()) {
        redirect_with_message('company/drives.php', 'danger', 'Security token mismatch. Please try again.');
    }

    $jobId = (int)($_POST['job_id'] ?? 0);
    $action = $_POST['row_action'] ?? '';

    if ($action === 'close') {
        $result = DriveController::update($userId, $jobId, ['action' => 'close']);
        redirect_with_message(
            'company/drives.php',
            $result['ok'] ? 'success' : 'danger',
            $result['ok'] ? 'Drive closed. It no longer accepts new applications.' : ($result['errors'][0] ?? 'Action failed.')
        );
    }

    if ($action === 'delete') {
        $result = DriveController::delete($userId, $jobId);
        redirect_with_message(
            'company/drives.php',
            $result['ok'] ? 'success' : 'danger',
            $result['ok'] ? 'Drive deleted.' : ($result['errors'][0] ?? 'Action failed.')
        );
    }

    redirect('company/drives.php');
}

$drives = DriveController::listOwnDrives($userId);

$pageTitle = 'Placement Drives';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1 class="page-title">Placement Drives</h1>
                <p class="page-subtitle">Manage your company's published drives and drafts.</p>
            </div>
            <div class="page-header-actions">
                <a href="<?= url('company/drive-create.php') ?>" class="btn btn-primary btn-sm">+ Post New Drive</a>
            </div>
        </div>

        <?= render_flash_messages() ?>
        <?php require_once __DIR__ . '/../includes/company_pending_banner.php'; ?>

        <?php if (empty($drives)): ?>
            <div class="card p-6 text-center">
                <p class="text-muted mb-4">You haven't created any placement drives yet.</p>
                <a href="<?= url('company/drive-create.php') ?>" class="btn btn-primary">Create Your First Drive</a>
            </div>
        <?php else: ?>
            <div class="card p-6">
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Drive</th>
                                <th>Type</th>
                                <th>Package</th>
                                <th>Deadline</th>
                                <th>Applicants</th>
                                <th>Status</th>
                                <th class="text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($drives as $d): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($d['title']) ?></strong><br>
                                        <span class="body-sm text-muted"><?= e($d['location']) ?> · <?= (int)$d['vacancies'] ?> vacancy(ies)</span>
                                    </td>
                                    <td><?= e(ucwords(str_replace('_', ' ', $d['job_type']))) ?></td>
                                    <td><?= e($d['salary_package']) ?></td>
                                    <td><?= e(format_datetime($d['deadline'])) ?></td>
                                    <td><?= (int)$d['application_count'] ?></td>
                                    <td><?= status_badge($d['status']) ?></td>
                                    <td>
                                        <div class="row-actions">
                                            <a href="<?= url('company/drive-edit.php?id=' . (int)$d['id']) ?>" class="btn btn-ghost btn-sm">Edit</a>

                                            <?php if ($d['status'] === 'active' || $d['status'] === 'draft'): ?>
                                                <form method="POST" action="<?= url('company/drives.php') ?>" class="inline-form"
                                                      onsubmit="return confirm('Close this drive? It will no longer accept applications.');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="job_id" value="<?= (int)$d['id'] ?>">
                                                    <input type="hidden" name="row_action" value="close">
                                                    <button type="submit" class="btn btn-ghost btn-sm">Close</button>
                                                </form>
                                            <?php endif; ?>

                                            <?php if ((int)$d['application_count'] === 0): ?>
                                                <form method="POST" action="<?= url('company/drives.php') ?>" class="inline-form"
                                                      onsubmit="return confirm('Permanently delete this drive? This cannot be undone.');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="job_id" value="<?= (int)$d['id'] ?>">
                                                    <input type="hidden" name="row_action" value="delete">
                                                    <button type="submit" class="btn btn-ghost btn-sm text-error">Delete</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if (!$approved): ?>
                    <p class="body-sm text-muted mt-4">
                        Draft drives become visible to students only after they are published — publishing unlocks once your company is approved.
                    </p>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
