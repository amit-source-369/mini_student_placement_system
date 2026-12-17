<?php
/**
 * CampusHire — Admin Student Management (Hardening Item 7)
 * Search/filter, add, edit, deactivate/reactivate, delete (safe).
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/AdminController.php';

require_role('admin');

$filters = [
    'q'          => trim((string)($_GET['q'] ?? '')),
    'department' => trim((string)($_GET['department'] ?? '')),
    'batch'      => (int)($_GET['batch'] ?? 0),
    'status'     => (string)($_GET['status'] ?? ''),
];

// Filtering done with prepared statements via the base listing extended here
$db = get_db();
$sql = 'SELECT s.*, u.email, u.status AS user_status,
               (SELECT COUNT(*) FROM applications a WHERE a.student_id = s.id) AS application_count
          FROM students s JOIN users u ON u.id = s.user_id
         WHERE 1=1';
$params = [];
if ($filters['q'] !== '') {
    $sql .= ' AND (CONCAT(s.first_name, " ", s.last_name) LIKE ? OR s.roll_number LIKE ? OR u.email LIKE ?)';
    $like = '%' . $filters['q'] . '%';
    array_push($params, $like, $like, $like);
}
if ($filters['department'] !== '') {
    $sql .= ' AND s.department = ?';
    $params[] = $filters['department'];
}
if ($filters['batch'] > 0) {
    $sql .= ' AND s.batch_year = ?';
    $params[] = $filters['batch'];
}
if (in_array($filters['status'], ['active', 'inactive'], true)) {
    $sql .= ' AND u.status = ?';
    $params[] = $filters['status'];
}
$sql .= ' ORDER BY s.batch_year ASC, s.roll_number ASC';
$stmt = $db->prepare($sql);
$stmt->execute($params);
$students = $stmt->fetchAll();

$deptRows = $db->query('SELECT DISTINCT department FROM students ORDER BY department')->fetchAll(PDO::FETCH_COLUMN);
$batchRows = $db->query('SELECT DISTINCT batch_year FROM students ORDER BY batch_year')->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = 'Student Management';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1 class="page-title">Student Management</h1>
                <p class="page-subtitle"><?= count($students) ?> student(s) matching the current filters.</p>
            </div>
            <div class="page-header-actions">
                <a href="<?= url('admin/student-add.php') ?>" class="btn btn-primary btn-sm">+ Add Student</a>
            </div>
        </div>

        <?= render_flash_messages() ?>

        <div class="card p-4 mb-4">
            <form method="GET" action="<?= url('admin/students.php') ?>" class="flex flex-wrap items-end gap-3">
                <div class="form-group mb-0" style="min-width:220px; flex:1;">
                    <label class="form-label" for="q">Search</label>
                    <input type="text" id="q" name="q" class="form-control" placeholder="Name, roll number, email…" value="<?= e($filters['q']) ?>">
                </div>
                <div class="form-group mb-0">
                    <label class="form-label" for="department">Department</label>
                    <select name="department" id="department" class="form-control form-select">
                        <option value="">All</option>
                        <?php foreach ($deptRows as $d): ?>
                            <option value="<?= e($d) ?>" <?= $filters['department'] === $d ? 'selected' : '' ?>><?= e($d) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label class="form-label" for="batch">Batch</label>
                    <select name="batch" id="batch" class="form-control form-select">
                        <option value="">All</option>
                        <?php foreach ($batchRows as $b): ?>
                            <option value="<?= (int)$b ?>" <?= $filters['batch'] === (int)$b ? 'selected' : '' ?>><?= (int)$b ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label class="form-label" for="status">Account</label>
                    <select name="status" id="status" class="form-control form-select">
                        <option value="">All</option>
                        <option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                        <option value="inactive" <?= $filters['status'] === 'inactive' ? 'selected' : '' ?>>Deactivated</option>
                    </select>
                </div>
                <div class="flex gap-2 mb-1">
                    <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                    <a href="<?= url('admin/students.php') ?>" class="btn btn-ghost btn-sm">Reset</a>
                </div>
            </form>
        </div>

        <div class="card p-6">
            <?php if (empty($students)): ?>
                <p class="text-muted mb-0">No students match the current filters.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Department / Degree</th>
                                <th>Batch</th>
                                <th>CGPA</th>
                                <th>Apps</th>
                                <th>Profile</th>
                                <th>Account</th>
                                <th class="text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($students as $s): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($s['first_name'] . ' ' . $s['last_name']) ?></strong><br>
                                        <span class="body-sm text-muted"><?= e($s['roll_number']) ?> · <?= e($s['email']) ?></span>
                                    </td>
                                    <td><?= e($s['department']) ?><br><span class="body-sm text-muted"><?= e($s['degree']) ?></span></td>
                                    <td><?= (int)$s['batch_year'] ?></td>
                                    <td><?= e($s['cgpa']) ?></td>
                                    <td><?= (int)$s['application_count'] ?></td>
                                    <td><?= (int)$s['profile_complete_pct'] ?>%</td>
                                    <td><?= $s['user_status'] === 'active' ? '<span class="badge badge-success">Active</span>' : '<span class="badge badge-neutral">Off</span>' ?>
                                        <?= $s['is_application_frozen'] ? '<span class="badge badge-warning ml-1">Frozen</span>' : '' ?></td>
                                    <td>
                                        <div class="row-actions">
                                            <a href="<?= url('admin/student-details.php?id=' . (int)$s['id']) ?>" class="btn btn-secondary btn-sm">Manage</a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
