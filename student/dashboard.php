<?php
/**
 * CampusHire — Student Dashboard (Phase 4)
 * Live KPIs: applications, shortlists, profile completion, active drives.
 * Decision 2: frozen-application notice when is_application_frozen = TRUE.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/notifications.php';
require_once __DIR__ . '/../controllers/StudentController.php';

require_role('student');

$user    = current_user();
$student = StudentController::getOwnStudent(current_user_id());
$stats   = StudentController::getDashboardStats(current_user_id());

$pageTitle = 'Student Dashboard';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1 class="page-title">Welcome, <?= e($user['name'] ?? 'Student') ?>!</h1>
                <p class="page-subtitle">Your placement journey at a glance.</p>
            </div>
            <div class="page-header-actions">
                <a href="<?= url('student/jobs.php') ?>" class="btn btn-primary btn-sm">Browse Drives</a>
            </div>
        </div>

        <?= render_flash_messages() ?>

        <?php if ($stats['frozen']): ?>
            <div class="alert alert-info" role="alert">
                <strong>Applications Frozen.</strong>
                You have accepted an official placement offer, so new applications are paused per placement policy (Decision 2).
                Your application history remains visible under <a href="<?= url('student/applications.php') ?>">My Applications</a>.
            </div>
        <?php elseif ($stats['pending_offers'] > 0): ?>
            <div class="alert alert-success" role="alert">
                <strong>Action needed:</strong> you have <?= $stats['pending_offers'] ?> placement offer(s) awaiting your response.
                <a href="<?= url('student/offers.php') ?>" class="text-link">Review your offers</a>.
            </div>
        <?php elseif ($stats['profile_completion'] < 100): ?>
            <div class="alert alert-warning" role="alert">
                <strong>Action needed:</strong> your profile is <?= $stats['profile_completion'] ?>% complete.
                <a href="<?= url('student/profile.php') ?>" class="text-link">Complete your profile</a> to improve placement readiness.
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-4 gap-4 mt-4">
            <div class="metric-card">
                <div class="metric-card__label">Total Applications</div>
                <div class="metric-card__value"><?= $stats['total_applications'] ?></div>
            </div>
            <div class="metric-card">
                <div class="metric-card__label">Shortlisted</div>
                <div class="metric-card__value"><?= $stats['shortlisted'] ?></div>
            </div>
            <div class="metric-card <?= $stats['profile_completion'] >= 100 ? '' : 'metric-card--warning' ?>">
                <div class="metric-card__label">Profile Completion</div>
                <div class="metric-card__value"><?= $stats['profile_completion'] ?>%</div>
            </div>
            <div class="metric-card">
                <div class="metric-card__label">Active Drives</div>
                <div class="metric-card__value"><?= $stats['active_drives'] ?></div>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-4 mt-6">
            <div class="card p-6">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="heading-sm">Upcoming Interviews</h2>
                    <a href="<?= url('student/interviews.php') ?>" class="btn btn-ghost btn-sm">View All</a>
                </div>
                <?php if (empty($stats['upcoming_interviews'])): ?>
                    <p class="text-muted mb-0">No interviews scheduled. Interviews appear here once a recruiter schedules them.</p>
                <?php else: ?>
                    <?php foreach ($stats['upcoming_interviews'] as $iv): ?>
                        <div class="card p-4 mb-2" style="box-shadow:none; background:var(--color-surface-variant, #F5F7FB);">
                            <strong class="body-sm"><?= e($iv['round_name']) ?></strong> <span class="badge badge-info ml-1"><?= $iv['mode'] === 'online' ? 'Online' : 'Offline' ?></span>
                            <p class="body-sm text-muted mb-0 mt-1">
                                <?= e($iv['company_name']) ?> · <?= e($iv['job_title']) ?><br>
                                📅 <?= e(format_datetime($iv['scheduled_at'])) ?> (<?= (int)$iv['duration_minutes'] ?> min)
                            </p>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <div class="card p-6">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="heading-sm">Upcoming Active Drives</h2>
                    <a href="<?= url('student/jobs.php') ?>" class="btn btn-ghost btn-sm">View All</a>
                </div>
                <?php if (empty($stats['recent_drives'])): ?>
                    <p class="text-muted">No active drives right now.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr><th>Drive</th><th>Company</th><th>Package</th><th>Deadline</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($stats['recent_drives'] as $d): ?>
                                    <tr>
                                        <td><strong><?= e($d['title']) ?></strong><br><span class="body-sm text-muted"><?= e($d['location']) ?></span></td>
                                        <td><?= e($d['company_name']) ?></td>
                                        <td><?= e($d['salary_package']) ?></td>
                                        <td><?= e(format_datetime($d['deadline'])) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <div class="card p-6">
                <h2 class="heading-sm mb-2">My Details</h2>
                <table class="table">
                    <tbody>
                        <tr><td class="table-label">Email</td><td><?= e($user['email']) ?></td></tr>
                        <tr><td class="table-label">Roll Number</td><td><?= e($student['roll_number'] ?? '—') ?></td></tr>
                        <tr><td class="table-label">Department</td><td><?= e($student['department'] ?? '—') ?></td></tr>
                        <tr><td class="table-label">Degree</td><td><?= e($student['degree'] ?? '—') ?></td></tr>
                        <tr><td class="table-label">Batch Year</td><td><?= e($student['batch_year'] ?? '—') ?></td></tr>
                        <tr><td class="table-label">CGPA</td><td><?= e($student['cgpa'] ?? '—') ?></td></tr>
                        <tr><td class="table-label">Active Backlogs</td><td><?= e($student['active_backlogs'] ?? '0') ?></td></tr>
                        <tr>
                            <td class="table-label">Resume</td>
                            <td>
                                <?php if (!empty($student['resume_path'])): ?>
                                    <a href="<?= url($student['resume_path']) ?>" target="_blank" rel="noopener" class="text-link">View resume</a>
                                <?php else: ?>
                                    <span class="text-muted">Not uploaded — <a href="<?= url('student/profile.php') ?>">add it now</a></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <a href="<?= url('student/profile.php') ?>" class="btn btn-secondary btn-sm mt-2">Edit Profile</a>
            </div>
        </div>

        <div class="mt-4">
            <a href="<?= url('logout.php') ?>" class="btn btn-ghost">Sign Out</a>
        </div>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
