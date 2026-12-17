<?php
/**
 * CampusHire — Student Interviews (Hardening Item 1)
 * Lists interviews belonging ONLY to the logged-in student's applications.
 * Read-only view — no mutations, so no CSRF surface here.
 * Ownership: ApplicationController scopes every row on students.user_id.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/ApplicationController.php';

require_role('student');

$interviews = ApplicationController::listOwnStudentInterviews(current_user_id());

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
                <p class="page-subtitle">Interview rounds scheduled for your applications.</p>
            </div>
        </div>

        <?= render_flash_messages() ?>

        <?php if (empty($interviews)): ?>
            <div class="card p-6 text-center">
                <p class="text-muted mb-4">No interviews scheduled yet. Interviews appear here once a recruiter schedules them.</p>
                <a href="<?= url('student/applications.php') ?>" class="btn btn-secondary">View My Applications</a>
            </div>
        <?php else: ?>
            <?php foreach ($interviews as $i): ?>
                <div class="card p-6 mb-4">
                    <div class="flex items-start justify-between gap-3 flex-wrap">
                        <div>
                            <span class="body-sm text-primary font-semibold"><?= e($i['company_name']) ?></span>
                            <h2 class="heading-sm mt-1"><?= e($i['round_name']) ?></h2>
                            <div class="drive-meta mt-2">
                                <span>🎯 <?= e($i['job_title']) ?></span>
                                <span>#<?= (int)$i['round_order'] ?></span>
                                <span>📅 <?= e(format_datetime($i['scheduled_at'])) ?></span>
                                <span>⏱ <?= (int)$i['duration_minutes'] ?> min</span>
                                <span><?= $i['mode'] === 'online' ? '💻 Online' : '🏢 Offline' ?></span>
                            </div>
                        </div>
                        <div class="flex flex-col items-end gap-2">
                            <?= status_badge($i['status'] === 'scheduled' ? 'scheduled' : $i['status']) ?>
                            <?php if ($i['outcome'] !== 'pending'): ?>
                                <span class="badge <?= $i['outcome'] === 'passed' ? 'badge-success' : 'badge-danger' ?>"><?= e(ucfirst($i['outcome'])) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="card mt-3 p-4" style="box-shadow:none; background:var(--color-surface-variant, #F5F7FB);">
                        <?php if ($i['mode'] === 'online'): ?>
                            <p class="body-sm mb-1"><strong>Meeting link:</strong>
                                <a href="<?= e($i['venue_or_link']) ?>" target="_blank" rel="noopener" class="text-link"><?= e($i['venue_or_link']) ?></a>
                            </p>
                        <?php else: ?>
                            <p class="body-sm mb-1"><strong>Venue:</strong> <?= e($i['venue_or_link']) ?></p>
                        <?php endif; ?>
                        <?php if (!empty($i['instructions'])): ?>
                            <p class="body-sm text-muted mb-0"><strong>Instructions:</strong> <?= e($i['instructions']) ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
