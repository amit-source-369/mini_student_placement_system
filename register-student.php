<?php
/**
 * CampusHire — College Student Placement Management System
 * Student Registration Page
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
        redirect_with_message('register-student.php', 'danger', 'Security token mismatch. Please try again.');
    }
    AuthController::registerStudent($_POST);
}

// Department options pulled from common Indian engineering departments
$departments = [
    'Computer Science & Engineering',
    'Information Technology',
    'Electronics & Communication Engineering',
    'Electrical Engineering',
    'Mechanical Engineering',
    'Civil Engineering',
    'Chemical Engineering',
    'Biotechnology',
    'Data Science & AI',
    'MBA',
    'MCA',
    'Other',
];

$degrees = ['B.Tech', 'B.E.', 'M.Tech', 'M.E.', 'MCA', 'MBA', 'BCA', 'B.Sc', 'M.Sc', 'Other'];

$currentYear = (int)date('Y');
$batchYears  = range($currentYear - 1, $currentYear + 4);

$pageTitle = 'Student Registration';
require_once __DIR__ . '/includes/header.php';
?>

<div class="auth-page auth-page--wide">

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
            <h1 class="auth-brand-headline">Build your <em>placement profile</em>.</h1>
            <p class="auth-brand-sub">Create your CampusHire student account to discover placement drives, track your applications, and manage your entire placement journey.</p>

            <div class="auth-feature-list">
                <div class="auth-feature-item">
                    <span class="auth-feature-icon">📋</span>
                    <span>Maintain a complete profile with resume, skills, and academic details.</span>
                </div>
                <div class="auth-feature-item">
                    <span class="auth-feature-icon">🔍</span>
                    <span>Discover drives filtered by your branch, CGPA, and batch year.</span>
                </div>
                <div class="auth-feature-item">
                    <span class="auth-feature-icon">📈</span>
                    <span>Track your pipeline: Applied → Shortlisted → Interview → Placed.</span>
                </div>
            </div>

            <p class="auth-brand-note mt-6">
                Already have an account?
                <a href="<?= url('login.php') ?>" class="text-white underline font-semibold">Sign in</a>
            </p>
        </div>
    </div>

    <!-- ── Right form panel ── -->
    <div class="auth-form-panel">
        <div class="auth-form-inner auth-form-inner--wide">

            <div class="auth-form-header">
                <h2 class="auth-form-title">Create your student account</h2>
                <p class="auth-form-subtitle">All fields marked <span class="text-error">*</span> are required.</p>
            </div>

            <?= render_flash_messages() ?>

            <form method="POST" action="<?= url('register-student.php') ?>" class="auth-form" novalidate>
                <?= csrf_field() ?>

                <!-- Personal Information -->
                <fieldset class="form-fieldset">
                    <legend class="form-fieldset-legend">Personal Information</legend>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="first_name" class="form-label">First Name <span class="text-error">*</span></label>
                            <input
                                type="text"
                                id="first_name"
                                name="first_name"
                                class="form-control"
                                placeholder="Arjun"
                                value="<?= e($_POST['first_name'] ?? '') ?>"
                                required
                                autocomplete="given-name"
                                autofocus
                            >
                        </div>
                        <div class="form-group">
                            <label for="last_name" class="form-label">Last Name <span class="text-error">*</span></label>
                            <input
                                type="text"
                                id="last_name"
                                name="last_name"
                                class="form-control"
                                placeholder="Sharma"
                                value="<?= e($_POST['last_name'] ?? '') ?>"
                                required
                                autocomplete="family-name"
                            >
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="email" class="form-label">Institutional Email <span class="text-error">*</span></label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="form-control"
                            placeholder="arjun@college.edu"
                            value="<?= e($_POST['email'] ?? '') ?>"
                            required
                            autocomplete="email"
                        >
                    </div>
                </fieldset>

                <!-- Academic Details -->
                <fieldset class="form-fieldset">
                    <legend class="form-fieldset-legend">Academic Details</legend>

                    <div class="form-group">
                        <label for="roll_number" class="form-label">Roll Number <span class="text-error">*</span></label>
                        <input
                            type="text"
                            id="roll_number"
                            name="roll_number"
                            class="form-control"
                            placeholder="21CS001"
                            value="<?= e($_POST['roll_number'] ?? '') ?>"
                            required
                        >
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="department" class="form-label">Department <span class="text-error">*</span></label>
                            <select id="department" name="department" class="form-control form-select" required>
                                <option value="">Select department…</option>
                                <?php foreach ($departments as $dept): ?>
                                    <option value="<?= e($dept) ?>" <?= (($_POST['department'] ?? '') === $dept) ? 'selected' : '' ?>><?= e($dept) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="degree" class="form-label">Degree <span class="text-error">*</span></label>
                            <select id="degree" name="degree" class="form-control form-select" required>
                                <option value="">Select degree…</option>
                                <?php foreach ($degrees as $deg): ?>
                                    <option value="<?= e($deg) ?>" <?= (($_POST['degree'] ?? '') === $deg) ? 'selected' : '' ?>><?= e($deg) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="batch_year" class="form-label">Graduation Year <span class="text-error">*</span></label>
                            <select id="batch_year" name="batch_year" class="form-control form-select" required>
                                <option value="">Select year…</option>
                                <?php foreach ($batchYears as $yr): ?>
                                    <option value="<?= $yr ?>" <?= ((int)($_POST['batch_year'] ?? 0) === $yr) ? 'selected' : '' ?>><?= $yr ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="cgpa" class="form-label">Current CGPA <span class="text-error">*</span></label>
                            <input
                                type="number"
                                id="cgpa"
                                name="cgpa"
                                class="form-control"
                                placeholder="8.50"
                                value="<?= e($_POST['cgpa'] ?? '') ?>"
                                min="0"
                                max="10"
                                step="0.01"
                                required
                            >
                        </div>
                    </div>
                </fieldset>

                <!-- Account Security -->
                <fieldset class="form-fieldset">
                    <legend class="form-fieldset-legend">Account Security</legend>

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
                    Create Student Account
                </button>

                <p class="auth-form-footer-note">
                    By registering, you agree to use this platform for placement activities only.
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
