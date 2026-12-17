<?php
/**
 * CampusHire — Admin Drive Oversight (Phase 6, read-only oversight)
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/AdminController.php';

require_role('admin');

// Row actions: close & delete (POST, CSRF-protected)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token()) {
        redirect_with_message('admin/drives.php', 'danger', 'Security token mismatch. Please try again.');
    }
    $jobId = (int)($_POST['job_id'] ?? 0);
    $action = $_POST['row_action'] ?? '';

    if ($action === 'close') {
        $r = AdminController::closeDrive($jobId);
        redirect_with_message('admin/drives.php', $r['ok'] ? 'success' : 'danger',
            $r['ok'] ? 'Drive closed.' : ($r['errors'][0] ?? 'Action failed.'));
    }
    if ($action === 'delete') {
        $r = AdminController::deleteDrive($jobId);
        redirect_with_message('admin/drives.php', $r['ok'] ? 'success' : 'danger',
            $r['ok'] ? 'Drive deleted.' : ($r['errors'][0] ?? 'Action failed.'));
    }
    redirect('admin/drives.php');
}

$drives = AdminController::listDrives();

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
                <p class="page-subtitle">Institution-wide drive oversight (read-only).</p>
            </div>
        </div>

        <?= render_flash_messages() ?>

        <div class="card p-6">
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Drive</th>
                            <th>Company</th>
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
                                <td><strong><?= e($d['title']) ?></strong><br><span class="body-sm text-muted"><?= e($d['location']) ?></span></td>
                                <td>
                                    <?= e($d['company_name']) ?><br>
                                    <?= status_badge($d['company_approval']) ?>
                                </td>
                                <td><?= e($d['salary_package']) ?></td>
                                <td><?= e(format_datetime($d['deadline'])) ?></td>
                                <td><?= (int)$d['application_count'] ?></td>
                                <td><?= status_badge($d['status']) ?></td>
                                <td>
                                    <div class="row-actions">
                                        <a href="<?= url('admin/drive-edit.php?id=' . (int)$d['id']) ?>" class="btn btn-secondary btn-sm">Edit</a>
                                        <?php if (in_array($d['status'], ['active', 'draft'], true)): ?>
                                            <form method="POST" action="<?= url('admin/drives.php') ?>" onsubmit="return confirm('Close this drive?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="job_id" value="<?= (int)$d['id'] ?>">
                                                <input type="hidden" name="row_action" value="close">
                                                <button type="submit" class="btn btn-ghost btn-sm">Close</button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if ((int)$d['application_count'] === 0): ?>
                                            <form method="POST" action="<?= url('admin/drives.php') ?>" onsubmit="return confirm('Permanently delete this drive?');">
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
        </div>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
