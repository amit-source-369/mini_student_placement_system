<?php
/**
 * CampusHire — Student Notifications (Hardening Item 4)
 * Own notifications only (user_id scoped); mark read/all-read via CSRF POST.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/notifications.php';

require_role('company');

$userId = current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token()) {
        redirect_with_message('company/notifications.php', 'danger', 'Security token mismatch. Please try again.');
    }
    if (($_POST['form'] ?? '') === 'mark_read') {
        mark_notifications_read($userId, (int)($_POST['notification_id'] ?? 0));
        redirect_with_message('company/notifications.php', 'success', 'Notification marked as read.');
    }
    if (($_POST['form'] ?? '') === 'mark_all_read') {
        mark_notifications_read($userId, 0);
        redirect_with_message('company/notifications.php', 'success', 'All notifications marked as read.');
    }
    redirect('company/notifications.php');
}

$notifications = list_notifications($userId);

$pageTitle = 'Notifications';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content" style="max-width:860px;">
        <div class="page-header">
            <div>
                <h1 class="page-title">Notifications</h1>
                <p class="page-subtitle">Your placement activity updates and institutional notices.</p>
            </div>
        </div>

        <?= render_flash_messages() ?>

        <?php
        $notificationsAction = url('company/notifications.php');
        require __DIR__ . '/../includes/notifications_list.php';
        ?>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
