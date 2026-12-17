<?php
/**
 * CampusHire — Reset Password (Decision 5 — token-based reset)
 * Validates the one-time token (hash lookup + expiry + single-use) and sets
 * the new password. On success the token is consumed and the visitor is sent
 * to the login page; old credentials no longer work.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/controllers/AccountController.php';

if (is_logged_in()) {
    redirect(get_role_dashboard_url());
}

$rawToken = trim((string)($_GET['token'] ?? ($_POST['token'] ?? '')));
$email    = trim((string)($_GET['email'] ?? ($_POST['email'] ?? '')));

$check = AccountController::validateResetToken($rawToken, $email);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'reset') {
    if (!verify_csrf_token()) {
        redirect_with_message('forgot-password.php', 'danger', 'Security token mismatch. Please request a new reset link.');
    }
    $result = AccountController::resetPassword($rawToken, $email, (string)($_POST['new_password'] ?? ''), (string)($_POST['confirm_password'] ?? ''));
    if ($result['ok']) {
        redirect_with_message('login.php', 'success', 'Password reset successfully. Please sign in with your new password.');
    }
    $resetErrors = $result['errors'];
}

$pageTitle = 'Reset Password';
require_once __DIR__ . '/includes/header.php';
?>

<div class="auth-page">

    <!-- ── Left brand panel ── -->
    <div class="auth-brand-panel">
        <div class="auth-brand-inner">
            <div class="brand-logo">
                <svg width="40" height="40" viewBox="0 0 40 40" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <rect width="40" height="40" rx="10" fill="#0058BE"/>
                    <path d="M8 28L20 10L32 28H8Z" fill="white" opacity="0.9"/>
                    <circle cx="20" cy="22" r="4" fill="white"/>
                </svg>
                <span class="brand-name"><?= e(APP_NAME) ?></span>
            </div>
            <h1 class="auth-brand-headline">Choose a new password.</h1>
            <p class="auth-brand-sub">Reset links are single-use and expire after 60 minutes.</p>
        </div>
    </div>

    <!-- ── Right form panel ── -->
    <div class="auth-form-panel">
        <div class="auth-form-inner">

            <div class="auth-form-header">
                <h2 class="auth-form-title">Reset your password</h2>
                <p class="auth-form-subtitle"><?= $check['valid'] ? 'Set a new password for ' . e($email) . '.' : 'This reset link is not usable.' ?></p>
            </div>

            <?= render_flash_messages() ?>

            <?php if (!empty($resetErrors)): ?>
                <div class="alert alert-danger" role="alert"><?= e(implode(' ', $resetErrors)) ?></div>
            <?php endif; ?>

            <?php if ($check['valid']): ?>
                <form method="POST" action="<?= url('reset-password.php') ?>" class="auth-form" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="form" value="reset">
                    <input type="hidden" name="token" value="<?= e($rawToken) ?>">
                    <input type="hidden" name="email" value="<?= e($email) ?>">

                    <div class="form-group">
                        <label for="new_password" class="form-label">New Password <span class="text-error">*</span></label>
                        <input type="password" id="new_password" name="new_password" class="form-control" required
                               autocomplete="new-password" placeholder="Min 8 characters">
                    </div>

                    <div class="form-group">
                        <label for="confirm_password" class="form-label">Confirm New Password <span class="text-error">*</span></label>
                        <input type="password" id="confirm_password" name="confirm_password" class="form-control" required
                               autocomplete="new-password">
                    </div>

                    <button type="submit" class="btn btn-primary btn-full mt-4">Reset Password</button>
                </form>
            <?php else: ?>
                <div class="alert alert-warning" role="alert"><?= e($check['error']) ?></div>
                <a href="<?= url('forgot-password.php') ?>" class="btn btn-secondary btn-full">Request a New Link</a>
            <?php endif; ?>

        </div>
    </div>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
