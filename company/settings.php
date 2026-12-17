<?php
/**
 * CampusHire — Student Settings (Hardening Item 2)
 * Change-password via the shared AccountController (all-roles logic).
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/AccountController.php';

require_role('company');

$userId = current_user_id();
$user   = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'change_password') {
    if (!verify_csrf_token()) {
        redirect_with_message('company/settings.php', 'danger', 'Security token mismatch. Please try again.');
    }
    $result = AccountController::changePassword(
        $userId,
        (string)($_POST['current_password'] ?? ''),
        (string)($_POST['new_password'] ?? ''),
        (string)($_POST['confirm_password'] ?? '')
    );
    if ($result['ok']) {
        // Safe re-authentication context: regenerate the session id after a
        // credential change (fixation hygiene). The user stays signed in.
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }
        redirect_with_message('company/settings.php', 'success', 'Password updated successfully.');
    }
    $pwErrors = $result['errors'];
}

$pageTitle = 'Settings';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content" style="max-width:760px;">
        <div class="page-header">
            <div>
                <h1 class="page-title">Settings</h1>
                <p class="page-subtitle">Manage your account security.</p>
            </div>
        </div>

        <?= render_flash_messages() ?>

        <?php if (!empty($pwErrors)): ?>
            <div class="alert alert-danger" role="alert"><?= e(implode(' ', $pwErrors)) ?></div>
        <?php endif; ?>

        <?php
        $settingsAction = url('company/settings.php');
        require __DIR__ . '/../includes/settings_form.php';
        ?>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
