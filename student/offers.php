<?php
/**
 * CampusHire — Student Placement Offers (Phase 6)
 * Accept/Decline own offers. Accepting freezes applications (Decision 2)
 * inside PlacementController::respond() in a single transaction.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/PlacementController.php';
require_once __DIR__ . '/../controllers/StudentController.php';

require_role('student');

$userId = current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'respond') {
    if (!verify_csrf_token()) {
        redirect_with_message('student/offers.php', 'danger', 'Security token mismatch. Please try again.');
    }
    $action = ($_POST['response'] ?? '') === 'accept' ? 'accept' : 'decline';
    $r = PlacementController::respond($userId, (int)($_POST['placement_id'] ?? 0), $action);
    redirect_with_message('student/offers.php', $r['ok'] ? 'success' : 'danger',
        $r['ok']
            ? ($action === 'accept'
                ? 'Offer accepted! Congratulations — your applications are now frozen per placement policy.'
                : 'Offer declined. You can continue applying to other drives.')
            : ($r['errors'][0] ?? 'Action failed.'));
}

$placements = PlacementController::listOwnStudentPlacements($userId);
$student    = StudentController::getOwnStudent($userId);

$pageTitle = 'Offers & Placement';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1 class="page-title">Offers &amp; Placement</h1>
                <p class="page-subtitle">Official placement offers made to you through the Placement Cell.</p>
            </div>
        </div>

        <?= render_flash_messages() ?>

        <?php if (!empty($student) && $student['is_application_frozen']): ?>
            <div class="alert alert-info" role="alert">
                <strong>Applications Frozen.</strong>
                You accepted an official placement offer, so new applications are paused per placement policy (Decision 2).
                Your full application history remains visible under <a href="<?= url('student/applications.php') ?>">My Applications</a>.
            </div>
        <?php endif; ?>

        <?php if (empty($placements)): ?>
            <div class="card p-6 text-center">
                <p class="text-muted">No placement offers yet. Keep tracking your applications!</p>
            </div>
        <?php else: ?>
            <?php foreach ($placements as $p): ?>
                <div class="card p-6 mb-4">
                    <div class="flex items-start justify-between gap-3 flex-wrap">
                        <div>
                            <span class="body-sm text-primary font-semibold"><?= e($p['company_name']) ?></span>
                            <h2 class="heading-sm mt-1"><?= e($p['designation']) ?></h2>
                            <div class="drive-meta mt-2">
                                <span>🎯 <?= e($p['job_title']) ?></span>
                                <span>💰 <?= e($p['package_offered']) ?></span>
                                <span>📅 Selection date: <?= e(format_date($p['selection_date'])) ?></span>
                                <?php if ($p['accepted_at']): ?><span>✅ Accepted <?= e(format_datetime($p['accepted_at'])) ?></span><?php endif; ?>
                            </div>
                        </div>
                        <?php if ($p['status'] === 'offered'): ?>
                            <span class="badge badge-warning">Offer Pending</span>
                        <?php elseif ($p['status'] === 'accepted'): ?>
                            <span class="badge badge-success">Accepted — Placed</span>
                        <?php else: ?>
                            <span class="badge badge-neutral">Declined</span>
                        <?php endif; ?>
                    </div>

                    <?php if ($p['status'] === 'offered'): ?>
                        <div class="flex gap-3 mt-4 pt-4" style="border-top:1px solid var(--color-outline-variant);">
                            <form method="POST" action="<?= url('student/offers.php') ?>"
                                  onsubmit="return confirm('Accept this offer? Your applications will be frozen per placement policy.');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="form" value="respond">
                                <input type="hidden" name="placement_id" value="<?= (int)$p['id'] ?>">
                                <input type="hidden" name="response" value="accept">
                                <button type="submit" class="btn btn-primary">Accept Offer</button>
                            </form>
                            <form method="POST" action="<?= url('student/offers.php') ?>"
                                  onsubmit="return confirm('Decline this offer? This cannot be undone.');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="form" value="respond">
                                <input type="hidden" name="placement_id" value="<?= (int)$p['id'] ?>">
                                <input type="hidden" name="response" value="decline">
                                <button type="submit" class="btn btn-ghost text-error">Decline Offer</button>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
