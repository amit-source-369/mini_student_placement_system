<?php
/**
 * CampusHire — Admin Company Management & Approval Queue (Phase 6)
 * Approve/reject companies — writes the real companies.approval_status,
 * completing the Decision 1 loop with the Phase 3 publish guard.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/AdminController.php';

require_role('admin');

$adminId = current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token()) {
        redirect_with_message('admin/companies.php', 'danger', 'Security token mismatch. Please try again.');
    }
    $action = $_POST['form'] ?? '';
    if ($action === 'approve' || $action === 'reject') {
        $status = $action === 'approve' ? 'approved' : 'rejected';
        $r = AdminController::setCompanyApproval($adminId, (int)($_POST['company_id'] ?? 0), $status);
        redirect_with_message('admin/companies.php', $r['ok'] ? 'success' : 'danger',
            $r['ok'] ? ($status === 'approved' ? 'Company approved — drive publishing unlocked.' : 'Company registration rejected.') : ($r['errors'][0] ?? 'Action failed.'));
    }
    redirect('admin/companies.php');
}

$filter = $_GET['status'] ?? null;
$companies = AdminController::listCompanies(in_array($filter, ['pending', 'approved', 'rejected'], true) ? $filter : null);

$pageTitle = 'Company Management';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1 class="page-title">Company Management</h1>
                <p class="page-subtitle">Review registrations and manage recruiter access to drive publishing.</p>
            </div>
        </div>

        <?= render_flash_messages() ?>

        <div class="card p-4 mb-4">
            <div class="flex gap-2 flex-wrap">
                <a href="<?= url('admin/companies.php') ?>" class="btn <?= $filter ? 'btn-ghost' : 'btn-secondary' ?> btn-sm">All</a>
                <a href="<?= url('admin/companies.php?status=pending') ?>" class="btn <?= $filter === 'pending' ? 'btn-secondary' : 'btn-ghost' ?> btn-sm">Pending</a>
                <a href="<?= url('admin/companies.php?status=approved') ?>" class="btn <?= $filter === 'approved' ? 'btn-secondary' : 'btn-ghost' ?> btn-sm">Approved</a>
                <a href="<?= url('admin/companies.php?status=rejected') ?>" class="btn <?= $filter === 'rejected' ? 'btn-secondary' : 'btn-ghost' ?> btn-sm">Rejected</a>
            </div>
        </div>

        <?php if (empty($companies)): ?>
            <div class="card p-6 text-center"><p class="text-muted">No companies in this view.</p></div>
        <?php else: ?>
            <div class="card p-6">
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Company</th>
                                <th>Industry / Location</th>
                                <th>Contact</th>
                                <th>Status</th>
                                <th class="text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($companies as $c): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($c['name']) ?></strong><br>
                                        <span class="body-sm text-muted"><?= e($c['email']) ?></span>
                                    </td>
                                    <td><?= e($c['industry'] ?: '—') ?><br><span class="body-sm text-muted"><?= e($c['location'] ?: '—') ?></span></td>
                                    <td>
                                        <?= e($c['contact_person'] ?: '—') ?><br>
                                        <span class="body-sm text-muted"><?= e($c['contact_phone'] ?: '—') ?></span>
                                    </td>
                                    <td><?= status_badge($c['approval_status']) ?></td>
                                    <td>
                                        <div class="row-actions">
                                            <a href="<?= url('admin/company-details.php?id=' . (int)$c['id']) ?>" class="btn btn-secondary btn-sm">Manage</a>
                                            <?php if ($c['approval_status'] !== 'approved'): ?>
                                                <form method="POST" action="<?= url('admin/companies.php') ?>">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="form" value="approve">
                                                    <input type="hidden" name="company_id" value="<?= (int)$c['id'] ?>">
                                                    <button type="submit" class="btn btn-primary btn-sm">Approve</button>
                                                </form>
                                            <?php endif; ?>
                                            <?php if ($c['approval_status'] !== 'rejected'): ?>
                                                <form method="POST" action="<?= url('admin/companies.php') ?>"
                                                      onsubmit="return confirm('Reject <?= e($c['name']) ?>? They will not be able to publish drives.');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="form" value="reject">
                                                    <input type="hidden" name="company_id" value="<?= (int)$c['id'] ?>">
                                                    <button type="submit" class="btn btn-ghost btn-sm text-error">Reject</button>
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
        <?php endif; ?>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
