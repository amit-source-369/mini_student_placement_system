<?php
/**
 * CampusHire — Admin Interview Monitor (Hardening Item 1)
 * Institution-wide, read-only view of every scheduled/completed interview.
 * Admin-only; no mutations, so no CSRF surface here.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/AdminController.php';

require_role('admin');

$interviews = AdminController::listInterviews();

$pageTitle = 'Interviews';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1 class="page-title">Interviews</h1>
                <p class="page-subtitle">Institution-wide interview activity and outcomes (monitoring view).</p>
            </div>
        </div>

        <?= render_flash_messages() ?>

        <div class="card p-6">
            <?php if (empty($interviews)): ?>
                <p class="text-muted mb-0">No interviews scheduled yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Company</th>
                                <th>Drive</th>
                                <th>Round</th>
                                <th>Schedule</th>
                                <th>Mode</th>
                                <th>Status / Outcome</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($interviews as $i): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($i['student_name']) ?></strong><br>
                                        <span class="body-sm text-muted"><?= e($i['roll_number']) ?></span>
                                    </td>
                                    <td><?= e($i['company_name']) ?></td>
                                    <td><?= e($i['job_title']) ?></td>
                                    <td>
                                        <?= e($i['round_name']) ?><br>
                                        <span class="body-sm text-muted">Round #<?= (int)$i['round_order'] ?></span>
                                    </td>
                                    <td><?= e(format_datetime($i['scheduled_at'])) ?></td>
                                    <td>
                                        <?= e(ucfirst($i['mode'])) ?><br>
                                        <span class="body-sm text-muted">
                                            <?= $i['mode'] === 'online' ? e(mb_strimwidth($i['venue_or_link'], 0, 26, '…')) : e($i['venue_or_link']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?= status_badge($i['status'] === 'scheduled' ? 'scheduled' : $i['status']) ?>
                                        <?php if ($i['outcome'] !== 'pending'): ?>
                                            <span class="badge <?= $i['outcome'] === 'passed' ? 'badge-success' : 'badge-danger' ?> ml-1"><?= e(ucfirst($i['outcome'])) ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
