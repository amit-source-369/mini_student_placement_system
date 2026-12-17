<?php
/**
 * CampusHire — Admin: Student Details (Hardening Item 7)
 * Edit profile fields, deactivate/reactivate the login, delete (only when
 * the student has zero applications — never silently orphaning history).
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/AdminController.php';

require_role('admin');

$adminId   = current_user_id();
$studentId = (int)($_GET['id'] ?? 0);

$db = get_db();
$stmt = $db->prepare(
    'SELECT s.*, u.email, u.status AS user_status, u.id AS user_id
       FROM students s JOIN users u ON u.id = s.user_id
      WHERE s.id = ? LIMIT 1'
);
$stmt->execute([$studentId]);
$student = $stmt->fetch();

if (!$student) {
    redirect_with_message('admin/students.php', 'danger', 'Student not found.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token()) {
        redirect_with_message('admin/student-details.php?id=' . $studentId, 'danger', 'Security token mismatch. Please try again.');
    }

    $form = $_POST['form'] ?? '';
    if ($form === 'edit_student') {
        $result = AdminController::updateStudent($studentId, $_POST);
        redirect_with_message('admin/student-details.php?id=' . $studentId, $result['ok'] ? 'success' : 'danger',
            $result['ok'] ? 'Student updated.' : ($result['errors'][0] ?? 'Update failed.'));
    }
    if ($form === 'set_status') {
        $status = ($_POST['status'] ?? '') === 'active' ? 'active' : 'inactive';
        $result = AdminController::setUserStatus($adminId, (int)$student['user_id'], $status);
        redirect_with_message('admin/student-details.php?id=' . $studentId, $result['ok'] ? 'success' : 'danger',
            $result['ok'] ? ($status === 'active' ? 'Account reactivated — sign-in allowed.' : 'Account deactivated — sign-in blocked.') : ($result['errors'][0] ?? 'Action failed.'));
    }
    if ($form === 'delete_student') {
        $result = AdminController::deleteStudent($studentId);
        redirect_with_message('admin/students.php', $result['ok'] ? 'success' : 'danger',
            $result['ok'] ? 'Student account deleted.' : ($result['errors'][0] ?? 'Delete failed.'));
    }
    redirect('admin/student-details.php?id=' . $studentId);
}

// Repopulate on failed edit round-trip
$values = ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'edit_student' && !empty($formErrors))
    ? array_merge($student, sanitize_input($_POST))
    : $student;

$pageTitle = 'Student Details';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content" style="max-width:860px;">
        <div class="page-header">
            <div>
                <h1 class="page-title"><?= e(trim($student['first_name'] . ' ' . $student['last_name'])) ?></h1>
                <p class="page-subtitle"><?= e($student['roll_number']) ?> · <?= e($student['email']) ?></p>
            </div>
            <div class="page-header-actions">
                <?= $student['user_status'] === 'active' ? '<span class="badge badge-success">Active</span>' : '<span class="badge badge-neutral">Deactivated</span>' ?>
                <?php if ($student['is_application_frozen']): ?><span class="badge badge-warning">Frozen (offer accepted)</span><?php endif; ?>
            </div>
        </div>

        <?= render_flash_messages() ?>

        <!-- Account actions -->
        <div class="card p-4 mb-4">
            <div class="flex gap-2 flex-wrap items-center">
                <form method="POST" action="<?= url('admin/student-details.php?id=' . $studentId) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="form" value="set_status">
                    <?php if ($student['user_status'] === 'active'): ?>
                        <input type="hidden" name="status" value="inactive">
                        <button type="submit" class="btn btn-ghost btn-sm text-error"
                                onclick="return confirm('Deactivate this account? The student will no longer be able to sign in.');">Deactivate Account</button>
                    <?php else: ?>
                        <input type="hidden" name="status" value="active">
                        <button type="submit" class="btn btn-secondary btn-sm">Reactivate Account</button>
                    <?php endif; ?>
                </form>
                <form method="POST" action="<?= url('admin/student-details.php?id=' . $studentId) ?>"
                      onsubmit="return confirm('Permanently delete this student? Only possible with zero applications.');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="form" value="delete_student">
                    <button type="submit" class="btn btn-ghost btn-sm text-error">Delete Account</button>
                </form>
            </div>
        </div>

        <?php if (!empty($editErrors)): ?>
            <div class="alert alert-danger" role="alert"><?= e(implode(' ', $editErrors)) ?></div>
        <?php endif; ?>

        <!-- Edit form -->
        <div class="card p-6">
            <h2 class="heading-sm mb-4">Edit Student</h2>
            <form method="POST" action="<?= url('admin/student-details.php?id=' . $studentId) ?>" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="form" value="edit_student">

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Name</label>
                        <input type="text" class="form-control" value="<?= e(trim($student['first_name'] . ' ' . $student['last_name'])) ?>" disabled>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Roll Number</label>
                        <input type="text" class="form-control" value="<?= e($student['roll_number']) ?>" disabled>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Phone</label>
                    <input type="text" name="phone" class="form-control" value="<?= e($values['phone'] ?? '') ?>">
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Department <span class="text-error">*</span></label>
                        <input type="text" name="department" class="form-control" required value="<?= e($values['department'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Degree <span class="text-error">*</span></label>
                        <input type="text" name="degree" class="form-control" required value="<?= e($values['degree'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Batch Year <span class="text-error">*</span></label>
                        <input type="number" name="batch_year" class="form-control" min="2000" max="2100" required value="<?= e($values['batch_year'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">CGPA <span class="text-error">*</span></label>
                        <input type="number" name="cgpa" class="form-control" min="0" max="10" step="0.01" required value="<?= e($values['cgpa'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Active Backlogs</label>
                        <input type="number" name="active_backlogs" class="form-control" min="0" max="50" value="<?= e($values['active_backlogs'] ?? '0') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Skills</label>
                        <input type="text" name="skills" class="form-control" value="<?= e($values['skills'] ?? '') ?>">
                    </div>
                </div>

                <button type="submit" class="btn btn-primary mt-3">Save Changes</button>
            </form>
        </div>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
