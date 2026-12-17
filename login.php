<?php
/**
 * CampusHire — College Student Placement Management System
 * Login Page — Unified entry portal for all roles
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/controllers/AuthController.php';

// Already authenticated → redirect to dashboard
if (is_logged_in()) {
    redirect(get_role_dashboard_url());
}

// Handle POST submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token()) {
        redirect_with_message('login.php', 'danger', 'Security token mismatch. Please try again.');
    }
    AuthController::login(
        $_POST['email']    ?? '',
        $_POST['password'] ?? ''
    );
}

// Show sign-out confirmation after logout redirect
if (!empty($_GET['logged_out'])) {
    set_flash('success', 'You have been signed out successfully. See you next time!');
}


$pageTitle = 'Sign In';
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
            <h1 class="auth-brand-headline">Your campus <em>placement journey</em> starts here.</h1>
            <p class="auth-brand-sub">Students, companies, and the placement cell — united in one platform.</p>

            <div class="auth-feature-list">
                <div class="auth-feature-item">
                    <span class="auth-feature-icon">🎓</span>
                    <span>Discover drives, apply, and track your placement pipeline in real-time.</span>
                </div>
                <div class="auth-feature-item">
                    <span class="auth-feature-icon">🏢</span>
                    <span>Post drives, shortlist candidates, and coordinate interviews with ease.</span>
                </div>
                <div class="auth-feature-item">
                    <span class="auth-feature-icon">📊</span>
                    <span>Placement officers get full institutional visibility and analytics.</span>
                </div>
            </div>
        </div>
    </div>

    <!-- ── Right form panel ── -->
    <div class="auth-form-panel">
        <div class="auth-form-inner">

            <div class="auth-form-header">
                <h2 class="auth-form-title">Sign in to <?= e(APP_NAME) ?></h2>
                <p class="auth-form-subtitle">Enter your credentials to access your workspace.</p>
            </div>

            <?= render_flash_messages() ?>

            <form method="POST" action="<?= url('login.php') ?>" class="auth-form" novalidate>
                <?= csrf_field() ?>

                <div class="form-group">
                    <label for="email" class="form-label">Email Address</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        class="form-control"
                        placeholder="you@institution.edu"
                        value="<?= e($_POST['email'] ?? '') ?>"
                        required
                        autocomplete="email"
                        autofocus
                    >
                </div>

                <div class="form-group">
                    <label for="password" class="form-label">Password</label>
                    <div class="input-with-action">
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-control"
                            placeholder="Enter your password"
                            required
                            autocomplete="current-password"
                        >
                        <button type="button" class="input-action-btn" id="togglePassword" aria-label="Show password">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <div class="auth-form-actions">
                    <a href="<?= url('forgot-password.php') ?>" class="text-sm text-link">Forgot password?</a>
                </div>

                <button type="submit" class="btn btn-primary btn-full mt-4">
                    Sign In
                </button>
            </form>

            <div class="auth-divider">
                <span>New to CampusHire?</span>
            </div>

            <div class="auth-register-links">
                <a href="<?= url('register-student.php') ?>" class="btn btn-secondary btn-full">
                    Register as Student
                </a>
                <a href="<?= url('register-company.php') ?>" class="btn btn-ghost btn-full mt-2">
                    Register as Recruiter / Company
                </a>
            </div>

        </div>
    </div>

</div>

<script>
// Password visibility toggle
document.getElementById('togglePassword')?.addEventListener('click', function () {
    const pwField = document.getElementById('password');
    const isText = pwField.type === 'text';
    pwField.type = isText ? 'password' : 'text';
    this.setAttribute('aria-label', isText ? 'Show password' : 'Hide password');
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
