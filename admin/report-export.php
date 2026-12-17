<?php
/**
 * CampusHire — CSV Report Export (Phase 6)
 * Streams CSV reports directly from live queries. Admin-only.
 * Types: 'placements' (placement report) | 'students' (student analytics).
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/AdminController.php';

require_role('admin');

$type = $_GET['type'] ?? 'placements';

$filenames = [
    'placements' => 'placement_report_',
    'students'   => 'student_report_',
];
if (!isset($filenames[$type])) {
    redirect_with_message('admin/reports.php', 'danger', 'Unknown report type.');
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filenames[$type] . date('Y-m-d') . '.csv"');
header('Pragma: no-cache');

$out = fopen('php://output', 'w');

// BOM so Excel opens UTF-8 correctly
fwrite($out, "\xEF\xBB\xBF");

if ($type === 'placements') {
    fputcsv($out, ['Placement ID', 'Student', 'Roll Number', 'Department', 'Batch Year', 'Company', 'Drive', 'Package', 'Designation', 'Selection Date', 'Offer Status', 'Accepted At']);

    $db = get_db();
    $rows = $db->query(
        'SELECT p.id, CONCAT(s.first_name, " ", s.last_name) AS student, s.roll_number, s.department, s.batch_year,
                c.name AS company, j.title AS job, p.package_offered, p.designation,
                p.selection_date, p.status, p.accepted_at
           FROM placements p
           JOIN students s  ON s.id = p.student_id
           JOIN companies c ON c.id = p.company_id
           JOIN jobs j      ON j.id = p.job_id
          ORDER BY p.selection_date ASC, p.id ASC'
    )->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $row) {
        fputcsv($out, array_values($row));
    }

    // Summary block
    $overall = AdminController::reportPlacedUnplaced();
    fputcsv($out, []);
    fputcsv($out, ['Summary']);
    fputcsv($out, ['Total Students', $overall['total']]);
    fputcsv($out, ['Placed (Accepted Offers)', $overall['placed']]);
    fputcsv($out, ['Unplaced', $overall['unplaced']]);
    fputcsv($out, ['Placement Rate %', $overall['total'] > 0 ? round($overall['placed'] / $overall['total'] * 100, 1) : 0]);
} else {
    fputcsv($out, ['Roll Number', 'Student', 'Email', 'Department', 'Degree', 'Batch Year', 'CGPA', 'Backlogs', 'Profile Completion %', 'Applications', 'Application Frozen', 'Placement Status']);

    $db = get_db();
    $rows = $db->query(
        "SELECT s.roll_number, CONCAT(s.first_name, ' ', s.last_name) AS student, u.email,
                s.department, s.degree, s.batch_year, s.cgpa, s.active_backlogs,
                s.profile_complete_pct,
                (SELECT COUNT(*) FROM applications a WHERE a.student_id = s.id) AS applications,
                IF(s.is_application_frozen = 1, 'Yes', 'No') AS frozen,
                IF(EXISTS (SELECT 1 FROM placements p WHERE p.student_id = s.id AND p.status = 'accepted'), 'Placed', 'Unplaced') AS placement_status
           FROM students s JOIN users u ON u.id = s.user_id
          ORDER BY s.batch_year ASC, s.roll_number ASC"
    )->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $row) {
        fputcsv($out, array_values($row));
    }
}

fclose($out);
exit;
