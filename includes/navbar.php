<?php
/**
 * CampusHire — College Student Placement Management System
 * Global Top Navigation Bar
 */

$user = current_user();
$isLoggedIn = is_logged_in();
$userRole = current_user_role();
$dashboardUrl = $isLoggedIn ? url(get_role_dashboard_url($userRole)) : url('index.php');

// Unread notification badge (per-role page; no extra queries for guests)
$unreadNotifications = 0;
$notificationsUrl = '';
if ($isLoggedIn && in_array($userRole, ['student', 'company', 'admin'], true)) {
    require_once __DIR__ . '/notifications.php';
    $unreadNotifications = count_unread_notifications(current_user_id());
    $notificationsUrl = url($userRole . '/notifications.php');
}
?>
<header class="app-header">
    <div class="flex items-center gap-4">
        <!-- Mobile Sidebar / Menu Toggle -->
        <?php if ($isLoggedIn): ?>
            <button type="button" class="btn btn-ghost btn-sm lg:hidden" id="sidebarToggle" aria-label="Toggle Navigation">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="3" y1="12" x2="21" y2="12"></line>
                    <line x1="3" y1="6" x2="21" y2="6"></line>
                    <line x1="3" y1="18" x2="21" y2="18"></line>
                </svg>
            </button>
        <?php endif; ?>

        <!-- Brand Logo -->
        <a href="<?= e($dashboardUrl) ?>" class="brand-logo">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M22 10v6M2 10l10-5 10 5-10 5z"></path>
                <path d="M6 12v5c3 3 9 3 12 0v-5"></path>
            </svg>
            <span>CampusHire</span>
            <span class="brand-badge"><?= $isLoggedIn ? strtoupper(e($userRole)) : 'PORTAL' ?></span>
        </a>
    </div>

    <!-- Desktop Navigation Links -->
    <nav class="flex items-center gap-4">
        <?php if ($isLoggedIn): ?>
            <div class="flex items-center gap-3">
                <span class="body-sm text-muted hidden md:flex">
                    Signed in as <strong class="text-primary ml-1"><?= e($user['name'] ?? $user['email']) ?></strong>
                </span>
                <?php if ($notificationsUrl !== ''): ?>
                    <a href="<?= e($notificationsUrl) ?>" class="btn btn-ghost btn-sm" title="Notifications" style="position:relative;">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
                        <?php if ($unreadNotifications > 0): ?>
                            <span style="position:absolute; top:-6px; right:-6px; background:var(--color-error, #EF4444); color:#fff; border-radius:999px; font-size:0.65rem; padding:1px 5px; font-weight:700;"><?= $unreadNotifications > 9 ? '9+' : $unreadNotifications ?></span>
                        <?php endif; ?>
                    </a>
                <?php endif; ?>
                <a href="<?= e($dashboardUrl) ?>" class="btn btn-secondary btn-sm">Dashboard</a>
                <a href="<?= url('logout.php') ?>" class="btn btn-ghost btn-sm text-error">Logout</a>
            </div>
        <?php else: ?>
            <div class="hidden md:flex items-center gap-4">
                <a href="<?= url('index.php#about') ?>" class="body-md text-muted hover:text-primary">About</a>
                <a href="<?= url('index.php#how-it-works') ?>" class="body-md text-muted hover:text-primary">How It Works</a>
                <a href="<?= url('index.php#companies') ?>" class="body-md text-muted hover:text-primary">Companies</a>
                <a href="<?= url('index.php#contact') ?>" class="body-md text-muted hover:text-primary">Contact</a>
            </div>
            <div class="flex items-center gap-2">
                <a href="<?= url('login.php') ?>" class="btn btn-secondary btn-sm">Sign In</a>
                <a href="<?= url('register-student.php') ?>" class="btn btn-primary btn-sm">Register</a>
            </div>
        <?php endif; ?>
    </nav>
</header>
