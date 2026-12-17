<?php
/**
 * CampusHire — Admin: Add Student (Hardening Item 7)
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/AdminController.php';

require_role('admin');

$departments = [
    'Computer Science & Engineering', 'Information Technology',
    'Electronics & Communication Engineering', 'Electrical Engineering',
    'Mechanical Engineering', 'Civil Engineering', 'Chemical Engineering',
    'Biotechnology', 'Data Science & AI', 'MBA', 'MCA', 'Other',
];
$degrees = ['B.Tech', 'B.E.', 'M.Tech', 'M.E.', 'MCA', 'MBA', 'BCA', 'B.Sc', 'M.Sc', 'Other'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'add_student') {
    if (!verify_csrf_token()) {
        redirect_with_message('admin/student-add.php', 'danger', 'Security token mismatch. Please try again.');
    }
    $result = AdminController::createStudent($_POST);
    if ($result['ok']) {
        redirect_with_message('admin/students.php', 'success', 'Student account created successfully.');
    }
    $formErrors = $result['errors'];
}

$pageTitle = 'Add Student';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content" style="max-width:860px;">
        <div class="page-header">
            <div>
                <h1 class="page-title">Add Student</h1>
                <p class="page-subtitle">Create a student account on behalf of the institution. Share the password with the student securely.</p>
            </div>
            <div class="page-header-actions">
                <a href="<?= url('admin/students.php') ?>" class="btn btn-ghost btn-sm">&larr; Students</a>
            </div>
        </div>

        <?= render_flash_messages() ?>

        <?php if (!empty($formErrors)): ?>
            <div class="alert alert-danger" role="alert"><?= e(implode(' ', $formErrors)) ?></div>
        <?php endif; ?>

        <div class="card p-6">
            <form method="POST" action="<?= url('admin/student-add.php') ?>" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="form" value="add_student">

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">First Name <span class="text-error">*</span></label>
                        <input type="text" name="first_name" class="form-control" required value="<?= e($_POST['first_name'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Last Name <span class="text-error">*</span></label>
                        <input type="text" name="last_name" class="form-control" required value="<?= e($_POST['last_name'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Email <span class="text-error">*</span></label>
                        <input type="email" name="email" class="form-control" required value="<?= e($_POST['email'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Roll Number <span class="text-error">*</span></label>
                        <input type="text" name="roll_number" class="form-control" required value="<?= e($_POST['roll_number'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Department <span class="text-error">*</span></label>
                        <select name="department" class="form-control form-select" required>
                            <?php foreach ($departments as $d): ?>
                                <option value="<?= e($d) ?>" <?= (($_POST['department'] ?? '') === $d) ? 'selected' : '' ?>><?= e($d) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Degree <span class="text-error">*</span></label>
                        <select name="degree" class="form-control form-select" required>
                            <?php foreach ($degrees as $deg): ?>
                                <option value="<?= e($deg) ?>" <?= (($_POST['degree'] ?? '') === $deg) ? 'selected' : '' ?>><?= e($deg) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Batch Year <span class="text-error">*</span></label>
                        <input type="number" name="batch_year" class="form-control" min="2000" max="2100" required value="<?= e($_POST['batch_year'] ?? date('Y')) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">CGPA <span class="text-error">*</span></label>
                        <input type="number" name="cgpa" class="form-control" min="0" max="10" step="0.01" required value="<?= e($_POST['cgpa'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Initial Password <span class="text-error">*</span></label>
                    <input type="text" name="password" class="form-control" required minlength="8" placeholder="Min 8 characters">
                    <p class="body-sm text-muted mt-1 mb-0">Stored only as a BCrypt hash. The student should change it after first sign-in (Settings).</p>
                </div>

                <button type="submit" class="btn btn-primary mt-4">Create Student Account</button>
            </form>
        </div>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
