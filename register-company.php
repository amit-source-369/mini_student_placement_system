<?php
/**
 * CampusHire — College Student Placement Management System
 * Company / Recruiter Registration Page
 * Decision 1: New companies always start with approval_status = 'pending'
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/controllers/AuthController.php';

// Already authenticated → redirect to dashboard
if (is_logged_in()) {
    redirect(get_role_dashboard_url());
}

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token()) {
        redirect_with_message('register-company.php', 'danger', 'Security token mismatch. Please try again.');
    }
    AuthController::registerCompany($_POST);
}

$industries = [
    'Information Technology',
    'Software / SaaS',
    'Banking & Finance',
    'E-Commerce',
    'Consulting',
    'Manufacturing',
    'Healthcare & Pharma',
    'Automotive',
    'Telecommunications',
    'FMCG / Retail',
    'Media & Entertainment',
    'Education',
    'Government / PSU',
    'Other',
];

$pageTitle = 'Company Registration';
require_once __DIR__ . '/includes/header.php';
?>

<div class="auth-page auth-page--wide">

    <!-- ── Left brand panel ── -->
    <div class="auth-brand-panel auth-brand-panel--company">
        <div class="auth-brand-inner">
            <div class="brand-logo">
                <svg width="40" height="40" viewBox="0 0 40 40" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <rect width="40" height="40" rx="10" fill="#0058BE"/>
                    <path d="M8 28L20 10L32 28H8Z" fill="white" opacity="0.9"/>
                    <circle cx="20" cy="22" r="4" fill="white"/>
                </svg>
                <span class="brand-name"><?= e(APP_NAME) ?></span>
            </div>
            <h1 class="auth-brand-headline">Recruit top <em>campus talent</em>.</h1>
            <p class="auth-brand-sub">Register your company on CampusHire to post placement drives, manage applicants, and coordinate your entire campus recruitment process.</p>

            <div class="auth-feature-list">
                <div class="auth-feature-item">
                    <span class="auth-feature-icon">📢</span>
                    <span>Post placement drives with eligibility criteria and deadlines.</span>
                </div>
                <div class="auth-feature-item">
                    <span class="auth-feature-icon">👥</span>
                    <span>Review applicant profiles, resumes, and manage shortlisting.</span>
                </div>
                <div class="auth-feature-item">
                    <span class="auth-feature-icon">📅</span>
                    <span>Schedule and manage interview rounds from one dashboard.</span>
                </div>
            </div>

            <div class="auth-approval-notice">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
                </svg>
                <p>Company accounts are reviewed by the Placement Cell before you can publish drives. You may log in immediately after registration.</p>
            </div>

            <p class="auth-brand-note mt-6">
                Already registered?
                <a href="<?= url('login.php') ?>" class="text-white underline font-semibold">Sign in</a>
            </p>
        </div>
    </div>

    <!-- ── Right form panel ── -->
    <div class="auth-form-panel">
        <div class="auth-form-inner auth-form-inner--wide">

            <div class="auth-form-header">
                <h2 class="auth-form-title">Register your company</h2>
                <p class="auth-form-subtitle">All fields marked <span class="text-error">*</span> are required.</p>
            </div>

            <?= render_flash_messages() ?>

            <form method="POST" action="<?= url('register-company.php') ?>" class="auth-form" novalidate>
                <?= csrf_field() ?>

                <!-- Company Details -->
                <fieldset class="form-fieldset">
                    <legend class="form-fieldset-legend">Company Information</legend>

                    <div class="form-group">
                        <label for="company_name" class="form-label">Company Name <span class="text-error">*</span></label>
                        <input
                            type="text"
                            id="company_name"
                            name="company_name"
                            class="form-control"
                            placeholder="Acme Technologies Pvt. Ltd."
                            value="<?= e($_POST['company_name'] ?? '') ?>"
                            required
                            autofocus
                        >
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="industry" class="form-label">Industry</label>
                            <select id="industry" name="industry" class="form-control form-select">
                                <option value="">Select industry…</option>
                                <?php foreach ($industries as $ind): ?>
                                    <option value="<?= e($ind) ?>" <?= (($_POST['industry'] ?? '') === $ind) ? 'selected' : '' ?>><?= e($ind) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="location" class="form-label">Location</label>
                            <input
                                type="text"
                                id="location"
                                name="location"
                                class="form-control"
                                placeholder="Bengaluru, India"
                                value="<?= e($_POST['location'] ?? '') ?>"
                            >
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="website" class="form-label">Company Website</label>
                        <input
                            type="url"
                            id="website"
                            name="website"
                            class="form-control"
                            placeholder="https://www.company.com"
                            value="<?= e($_POST['website'] ?? '') ?>"
                            autocomplete="url"
                        >
                    </div>
                </fieldset>

                <!-- Contact & Account -->
                <fieldset class="form-fieldset">
                    <legend class="form-fieldset-legend">Recruiter Contact & Account</legend>

                    <div class="form-group">
                        <label for="contact_person" class="form-label">Contact Person Name <span class="text-error">*</span></label>
                        <input
                            type="text"
                            id="contact_person"
                            name="contact_person"
                            class="form-control"
                            placeholder="Priya Mehta (HR Manager)"
                            value="<?= e($_POST['contact_person'] ?? '') ?>"
                            required
                            autocomplete="name"
                        >
                    </div>

                    <div class="form-group">
                        <label for="email" class="form-label">Official Email Address <span class="text-error">*</span></label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="form-control"
                            placeholder="hr@company.com"
                            value="<?= e($_POST['email'] ?? '') ?>"
                            required
                            autocomplete="email"
                        >
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="password" class="form-label">Password <span class="text-error">*</span></label>
                            <div class="input-with-action">
                                <input
                                    type="password"
                                    id="password"
                                    name="password"
                                    class="form-control"
                                    placeholder="Min 8 characters"
                                    required
                                    autocomplete="new-password"
                                >
                                <button type="button" class="input-action-btn" id="togglePw" aria-label="Show password">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>
                                    </svg>
                                </button>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="confirm_password" class="form-label">Confirm Password <span class="text-error">*</span></label>
                            <input
                                type="password"
                                id="confirm_password"
                                name="confirm_password"
                                class="form-control"
                                placeholder="Repeat your password"
                                required
                                autocomplete="new-password"
                            >
                        </div>
                    </div>
                </fieldset>

                <button type="submit" class="btn btn-primary btn-full mt-4">
                    Register Company
                </button>

                <p class="auth-form-footer-note">
                    Your account will be reviewed by the Placement Cell before drive publishing is enabled.
                    Already registered? <a href="<?= url('login.php') ?>" class="text-link">Sign in</a>
                </p>
            </form>

        </div>
    </div>

</div>

<script>
document.getElementById('togglePw')?.addEventListener('click', function () {
    const pw = document.getElementById('password');
    const isText = pw.type === 'text';
    pw.type = isText ? 'password' : 'text';
    this.setAttribute('aria-label', isText ? 'Show password' : 'Hide password');
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
