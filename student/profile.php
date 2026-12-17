<?php
/**
 * CampusHire — College Student Placement Management System
 * Student Profile — View/Edit Own Profile + Resume Upload (Phase 4)
 * Ownership: StudentController scopes all reads/writes on session user id.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/StudentController.php';

require_role('student');

$userId  = current_user_id();
$student = StudentController::getOwnStudent($userId);

if (!$student) {
    redirect_with_message('logout.php', 'danger', 'Student profile not found. Please contact the Placement Cell.');
}

// ── Profile update ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'profile') {
    if (!verify_csrf_token()) {
        redirect_with_message('student/profile.php', 'danger', 'Security token mismatch. Please try again.');
    }
    $result = StudentController::updateProfile($userId, $_POST);
    if ($result['ok']) {
        redirect_with_message('student/profile.php', 'success', 'Profile updated successfully. Completion: ' . $result['completion'] . '%.');
    }
    $formErrors = $result['errors'];
}

// ── Resume upload ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'resume') {
    if (!verify_csrf_token()) {
        redirect_with_message('student/profile.php', 'danger', 'Security token mismatch. Please try again.');
    }
    $result = StudentController::uploadResume($userId, $_FILES['resume'] ?? []);
    if ($result['ok']) {
        redirect_with_message('student/profile.php', 'success', 'Resume uploaded successfully.');
    }
    $resumeErrors = $result['errors'];
}

// ── Profile photo upload (Hardening Item 8) ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'avatar') {
    if (!verify_csrf_token()) {
        redirect_with_message('student/profile.php', 'danger', 'Security token mismatch. Please try again.');
    }
    $result = StudentController::uploadAvatar($userId, $_FILES['avatar'] ?? []);
    if ($result['ok']) {
        redirect_with_message('student/profile.php', 'success', 'Profile photo updated successfully.');
    }
    $avatarErrors = $result['errors'];
}

// Repopulate: POSTed values (on validation failure) otherwise stored row
$profileValues = $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'profile' && !empty($formErrors)
    ? array_merge($student, sanitize_input($_POST))
    : $student;

$departments = [
    'Computer Science & Engineering', 'Information Technology',
    'Electronics & Communication Engineering', 'Electrical Engineering',
    'Mechanical Engineering', 'Civil Engineering', 'Chemical Engineering',
    'Biotechnology', 'Data Science & AI', 'MBA', 'MCA', 'Other',
];
$degrees = ['B.Tech', 'B.E.', 'M.Tech', 'M.E.', 'MCA', 'MBA', 'BCA', 'B.Sc', 'M.Sc', 'Other'];

$pageTitle = 'My Profile';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1 class="page-title">My Profile &amp; Resume</h1>
                <p class="page-subtitle">Keep your placement profile complete — recruiters and the Placement Cell see this.</p>
            </div>
            <div class="page-header-actions">
                <span class="badge <?= ($student['profile_complete_pct'] ?? 0) >= 100 ? 'badge-success' : 'badge-warning' ?>">
                    Profile <?= (int)($student['profile_complete_pct'] ?? 0) ?>% complete
                </span>
            </div>
        </div>

        <?= render_flash_messages() ?>

        <?php if (!empty($formErrors)): ?>
            <div class="alert alert-danger" role="alert"><?= e(implode(' ', $formErrors)) ?></div>
        <?php endif; ?>
        <?php if (!empty($resumeErrors)): ?>
            <div class="alert alert-danger" role="alert"><?= e(implode(' ', $resumeErrors)) ?></div>
        <?php endif; ?>
        <?php if (!empty($avatarErrors)): ?>
            <div class="alert alert-danger" role="alert"><?= e(implode(' ', $avatarErrors)) ?></div>
        <?php endif; ?>

        <!-- ── Profile photo ── -->
        <div class="card p-6 mb-4">
            <h2 class="heading-sm mb-4">Profile Photo</h2>
            <div class="logo-upload">
                <div class="logo-preview">
                    <?php if (!empty($student['avatar_path']) && is_file(ROOT_DIR . '/' . $student['avatar_path'])): ?>
                        <img src="<?= url($student['avatar_path']) ?>?v=<?= time() ?>" alt="Profile photo">
                    <?php else: ?>
                        <span class="logo-preview-placeholder"><?= e(mb_strtoupper(mb_substr($student['first_name'] ?? 'S', 0, 1))) ?></span>
                    <?php endif; ?>
                </div>
                <div>
                    <form method="POST" action="<?= url('student/profile.php') ?>" enctype="multipart/form-data" class="flex items-center gap-3">
                        <?= csrf_field() ?>
                        <input type="hidden" name="form" value="avatar">
                        <input type="file" name="avatar" accept=".jpg,.jpeg,.png,.webp" class="form-control" required>
                        <button type="submit" class="btn btn-secondary btn-sm">Upload Photo</button>
                    </form>
                    <p class="body-sm text-muted mt-2 mb-0">JPG, PNG, or WebP. Max <?= MAX_UPLOAD_SIZE_BYTES / 1024 / 1024 ?> MB. Uploading replaces your current photo.</p>
                </div>
            </div>
        </div>
        <div class="card p-6 mb-4">
            <h2 class="heading-sm mb-4">Resume (PDF)</h2>
            <div class="logo-upload">
                <div class="logo-preview" aria-hidden="true">
                    <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                        <polyline points="14 2 14 8 20 8"></polyline>
                    </svg>
                </div>
                <div>
                    <?php if (!empty($student['resume_path']) && is_file(ROOT_DIR . '/' . $student['resume_path'])): ?>
                        <p class="body-sm mb-2">
                            Current resume:
                            <a href="<?= url($student['resume_path']) ?>" target="_blank" rel="noopener" class="text-link">View uploaded PDF</a>
                        </p>
                    <?php else: ?>
                        <p class="body-sm text-muted mb-2">No resume uploaded yet. Uploading a resume adds 10% to your profile completion.</p>
                    <?php endif; ?>
                    <form method="POST" action="<?= url('student/profile.php') ?>" enctype="multipart/form-data" class="flex items-center gap-3">
                        <?= csrf_field() ?>
                        <input type="hidden" name="form" value="resume">
                        <input type="file" name="resume" accept=".pdf,application/pdf" class="form-control" required>
                        <button type="submit" class="btn btn-secondary btn-sm">Upload Resume</button>
                    </form>
                    <p class="body-sm text-muted mt-2">PDF only. Max <?= MAX_UPLOAD_SIZE_BYTES / 1024 / 1024 ?> MB. Uploading replaces your previous resume.</p>
                </div>
            </div>
        </div>

        <!-- ── Profile form ── -->
        <div class="card p-6">
            <h2 class="heading-sm mb-4">Profile Details</h2>

            <form method="POST" action="<?= url('student/profile.php') ?>" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="form" value="profile">

                <fieldset class="form-fieldset">
                    <legend class="form-fieldset-legend">Personal Information</legend>

                    <div class="form-row">
                        <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Name</label>
                            <input type="text" class="form-control" value="<?= e(trim(($student['first_name'] ?? '') . ' ' . ($student['last_name'] ?? ''))) ?>" disabled>
                            <p class="body-sm text-muted mt-1">Name and roll number are fixed at registration. Contact the Placement Cell for corrections.</p>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Roll Number</label>
                            <input type="text" class="form-control" value="<?= e($student['roll_number'] ?? '') ?>" disabled>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="phone" class="form-label">Phone Number</label>
                        <input type="tel" id="phone" name="phone" class="form-control"
                               placeholder="+91 9876543210"
                               value="<?= e($profileValues['phone'] ?? '') ?>">
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="gender" class="form-label">Gender</label>
                            <select id="gender" name="gender" class="form-control form-select">
                                <?php foreach (['' => 'Prefer not to say', 'male' => 'Male', 'female' => 'Female', 'other' => 'Other'] as $val => $label): ?>
                                    <option value="<?= e($val) ?>" <?= (($profileValues['gender'] ?? '') === $val) ? 'selected' : '' ?>><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="dob" class="form-label">Date of Birth</label>
                            <input type="date" id="dob" name="dob" class="form-control"
                                   value="<?= e(!empty($profileValues['dob']) ? date('Y-m-d', strtotime($profileValues['dob'])) : '') ?>">
                        </div>
                    </div>
                </fieldset>

                <fieldset class="form-fieldset">
                    <legend class="form-fieldset-legend">Academic Details</legend>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="department" class="form-label">Department <span class="text-error">*</span></label>
                            <select id="department" name="department" class="form-control form-select" required>
                                <?php foreach ($departments as $dept): ?>
                                    <option value="<?= e($dept) ?>" <?= (($profileValues['department'] ?? '') === $dept) ? 'selected' : '' ?>><?= e($dept) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="degree" class="form-label">Degree <span class="text-error">*</span></label>
                            <select id="degree" name="degree" class="form-control form-select" required>
                                <?php foreach ($degrees as $deg): ?>
                                    <option value="<?= e($deg) ?>" <?= (($profileValues['degree'] ?? '') === $deg) ? 'selected' : '' ?>><?= e($deg) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="batch_year" class="form-label">Graduation Year <span class="text-error">*</span></label>
                            <input type="number" id="batch_year" name="batch_year" class="form-control" min="2000" max="2100" required
                                   value="<?= e($profileValues['batch_year'] ?? date('Y')) ?>">
                        </div>
                        <div class="form-group">
                            <label for="cgpa" class="form-label">Current CGPA <span class="text-error">*</span></label>
                            <input type="number" id="cgpa" name="cgpa" class="form-control" min="0" max="10" step="0.01" required
                                   value="<?= e($profileValues['cgpa'] ?? '0') ?>">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="tenth_percentage" class="form-label">10th Percentage</label>
                            <input type="number" id="tenth_percentage" name="tenth_percentage" class="form-control" min="0" max="100" step="0.01"
                                   value="<?= e($profileValues['tenth_percentage'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label for="twelfth_percentage" class="form-label">12th Percentage</label>
                            <input type="number" id="twelfth_percentage" name="twelfth_percentage" class="form-control" min="0" max="100" step="0.01"
                                   value="<?= e($profileValues['twelfth_percentage'] ?? '') ?>">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="skills" class="form-label">Skills (comma-separated)</label>
                        <textarea id="skills" name="skills" class="form-control" rows="3"
                                  placeholder="e.g. PHP, MySQL, JavaScript, Git"><?= e($profileValues['skills'] ?? '') ?></textarea>
                    </div>
                </fieldset>

                <div class="mt-4 flex gap-3">
                    <button type="submit" class="btn btn-primary">Save Profile</button>
                    <a href="<?= url('student/dashboard.php') ?>" class="btn btn-ghost">Back to Dashboard</a>
                </div>
            </form>
        </div>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
