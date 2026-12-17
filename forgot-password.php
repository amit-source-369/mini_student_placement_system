<?php
/**
 * CampusHire — Forgot Password (Decision 5 — token-based reset)
 * Requests a reset token. The response is intentionally NEUTRAL — it never
 * reveals whether the account exists. Delivery: local mail outbox
 * (includes/mail.php) — see storage/mail/ on this dev deployment.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/controllers/AccountController.php';

if (is_logged_in()) {
    redirect(get_role_dashboard_url());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'forgot') {
    if (!verify_csrf_token()) {
        redirect_with_message('forgot-password.php', 'danger', 'Security token mismatch. Please try again.');
    }
    // Neutral in both cases — no account enumeration
    AccountController::requestPasswordReset((string)($_POST['email'] ?? ''));
    redirect_with_message(
        'forgot-password.php',
        'success',
        'If an account exists for that email, a password reset link has been sent. Check the local mail outbox (storage/mail) on this deployment.'
    );
}

$pageTitle = 'Forgot Password';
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
            <h1 class="auth-brand-headline">Account recovery.</h1>
            <p class="auth-brand-sub">Reset your password securely with a one-time link valid for 60 minutes.</p>
            <div class="auth-approval-notice">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
                </svg>
                <p>
                    <strong>Local deployment notice:</strong> this installation delivers email to the local
                    mail outbox at <code>storage/mail/</code> instead of an external email service (Decision 5 —
                    no third-party APIs). Open the newest message there to find your reset link.
                </p>
            </div>
        </div>
    </div>

    <!-- ── Right form panel ── -->
    <div class="auth-form-panel">
        <div class="auth-form-inner">

            <div class="auth-form-header">
                <h2 class="auth-form-title">Forgot your password?</h2>
                <p class="auth-form-subtitle">Enter your account email and we'll issue a one-time reset link.</p>
            </div>

            <?= render_flash_messages() ?>

            <form method="POST" action="<?= url('forgot-password.php') ?>" class="auth-form" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="form" value="forgot">

                <div class="form-group">
                    <label for="email" class="form-label">Account Email <span class="text-error">*</span></label>
                    <input type="email" id="email" name="email" class="form-control" required
                           placeholder="you@institution.edu" autofocus>
                </div>

                <button type="submit" class="btn btn-primary btn-full mt-4">Send Reset Link</button>

                <p class="auth-form-footer-note">
                    Remembered it? <a href="<?= url('login.php') ?>" class="text-link">Back to Sign In</a>
                </p>
            </form>

        </div>
    </div>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
