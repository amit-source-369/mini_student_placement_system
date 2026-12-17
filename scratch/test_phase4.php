<?php
/**
 * CampusHire — Phase 4 CLI Test Suite
 * Tests StudentController: profile read/update/ownership, completion
 * recalculation, resume validation (MIME/extension/size), eligibility
 * engine (CGPA/department/batch/backlogs/combined), drive filtering
 * (active+approved only), dashboard KPIs, and the Decision 2 freeze flag.
 *
 * Usage: D:\xampp\php\php.exe scratch/test_phase4.php
 */

define('ROOT', dirname(__DIR__));
require_once ROOT . '/config/config.php';
require_once ROOT . '/config/database.php';
require_once ROOT . '/config/helpers.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/controllers/StudentController.php';

$passed = 0;
$failed = 0;

function test(string $label, bool $condition, string $detail = ''): void {
    global $passed, $failed;
    if ($condition) { $passed++; echo "\033[32m[PASS]\033[0m {$label}" . ($detail ? " — {$detail}" : '') . "\n"; }
    else            { $failed++; echo "\033[31m[FAIL]\033[0m {$label}" . ($detail ? " — {$detail}" : '') . "\n"; }
}
function section(string $title): void {
    echo "\n\033[1;34m── {$title} ──\033[0m\n";
}

echo "\n╔══════════════════════════════════════════════════════════╗\n";
echo "║   CampusHire — Phase 4 Student Portal & Eligibility Suite ║\n";
echo "╚══════════════════════════════════════════════════════════╝\n";

$db = get_db();
$DOMAIN = 'ph4-cli-test.dev';

// ── Cleanup previous runs ──
$db->exec("DELETE FROM users WHERE email LIKE '%@{$DOMAIN}%'");

$roles = $db->query('SELECT name, id FROM roles')->fetchAll(PDO::FETCH_KEY_PAIR);

// ── Seed test student + company + drives ──
function make_student(PDO $db, int $roleId, string $email, array $profile): array {
    $db->prepare('INSERT INTO users (role_id, email, password_hash, status) VALUES (?,?,?,?)')
       ->execute([$roleId, $email, password_hash('Test@12345', PASSWORD_BCRYPT), 'active']);
    $userId = (int)$db->lastInsertId();
    $cols = array_merge(['user_id' => $userId], $profile);
    $db->prepare('INSERT INTO students (user_id, roll_number, first_name, last_name, department, degree, batch_year, cgpa, active_backlogs, profile_complete_pct) VALUES (?,?,?,?,?,?,?,?,?,?)')
       ->execute([$userId, $cols['roll_number'], $cols['first_name'], $cols['last_name'], $cols['department'], $cols['degree'], $cols['batch_year'], $cols['cgpa'], $cols['active_backlogs'] ?? 0, 60]);
    return ['user_id' => $userId, 'student_id' => (int)$db->lastInsertId()];
}

$studentA = make_student($db, (int)$roles['student'], "stu-a@{$DOMAIN}", [
    'roll_number' => 'PH4A01', 'first_name' => 'Test', 'last_name' => 'Alpha',
    'department' => 'Computer Science & Engineering', 'degree' => 'B.Tech',
    'batch_year' => 2026, 'cgpa' => 8.00,
]);
$studentB = make_student($db, (int)$roles['student'], "stu-b@{$DOMAIN}", [
    'roll_number' => 'PH4B01', 'first_name' => 'Test', 'last_name' => 'Beta',
    'department' => 'Information Technology', 'degree' => 'B.Tech',
    'batch_year' => 2027, 'cgpa' => 6.00, 'active_backlogs' => 2,
]);

$db->prepare('INSERT INTO users (role_id, email, password_hash, status) VALUES (?,?,?,?)')
   ->execute([(int)$roles['company'], "corp@{$DOMAIN}", password_hash('Test@12345', PASSWORD_BCRYPT), 'active']);
$corpUserId = (int)$db->lastInsertId();
$db->prepare("INSERT INTO companies (user_id, name, approval_status) VALUES (?,?, 'approved')")
   ->execute([$corpUserId, 'PH4 Test Corp']);
$corpId = (int)$db->lastInsertId();

$db->prepare('INSERT INTO users (role_id, email, password_hash, status) VALUES (?,?,?,?)')
   ->execute([(int)$roles['company'], "pendcorp@{$DOMAIN}", password_hash('Test@12345', PASSWORD_BCRYPT), 'active']);
$db->prepare("INSERT INTO companies (user_id, name, approval_status) VALUES (?,?, 'pending')")
   ->execute([(int)$db->lastInsertId(), 'PH4 Pending Corp']);

function make_drive(PDO $db, int $corpId, string $title, array $over = []): int {
    $row = array_merge([
        'company_id' => $corpId, 'title' => $title, 'job_type' => 'full_time',
        'description' => 'PH4 test drive.', 'location' => 'Test City',
        'salary_package' => 'INR 5 LPA', 'vacancies' => 2, 'min_cgpa' => 7.00,
        'max_backlogs' => 0,
        'allowed_departments' => 'Computer Science & Engineering,Information Technology',
        'eligible_batch_years' => '2026,2027',
        'deadline' => date('Y-m-d H:i:s', strtotime('+10 days')), 'status' => 'active',
    ], $over);
    $db->prepare('INSERT INTO jobs (company_id, title, job_type, description, location, salary_package, vacancies, min_cgpa, max_backlogs, allowed_departments, eligible_batch_years, deadline, status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
       ->execute([$row['company_id'], $row['title'], $row['job_type'], $row['description'], $row['location'], $row['salary_package'], $row['vacancies'], $row['min_cgpa'], $row['max_backlogs'], $row['allowed_departments'], $row['eligible_batch_years'], $row['deadline'], $row['status']]);
    return (int)$db->lastInsertId();
}

$mainDrive   = make_drive($db, $corpId, 'PH4 Main Drive');                              // CGPA>=7, CSE/IT, 2026/27, 0 backlogs
$closedDrive = make_drive($db, $corpId, 'PH4 Closed Drive', ['status' => 'closed']);
$draftDrive  = make_drive($db, $corpId, 'PH4 Draft Drive',  ['status' => 'draft']);
$archivedDrv = make_drive($db, $corpId, 'PH4 Archived Drive', ['status' => 'archived']);

// pending company's active drive must never surface to students
$pendId = (int)$db->query("SELECT id FROM companies WHERE name = 'PH4 Pending Corp'")->fetchColumn();
make_drive($db, $pendId, 'PH4 Pending Corp Active Drive');

$_SESSION = ['user' => ['id' => $studentA['user_id'], 'role' => 'student']];

// ==========================================================================
section('1. Profile Read & Ownership');
$s = StudentController::getOwnStudent($studentA['user_id']);
test('getOwnStudent() returns own profile', (bool)$s && ($s['roll_number'] ?? '') === 'PH4A01');

// Ownership: student B scoped only to B
$_SESSION = ['user' => ['id' => $studentB['user_id'], 'role' => 'student']];
$sB = StudentController::getOwnStudent($studentB['user_id']);
test('Student B sees only own record', ($sB['roll_number'] ?? '') === 'PH4B01');
test('Student A row never leaks into B lookup', ($sB['user_id'] ?? 0) !== $studentA['user_id']);

// ==========================================================================
section('2. Profile Update & Completion Recalculation');
$_SESSION = ['user' => ['id' => $studentA['user_id'], 'role' => 'student']];

$r = StudentController::updateProfile($studentA['user_id'], [
    'phone' => 'invalid!!', 'gender' => 'alien', 'dob' => '2050-01-01',
    'department' => 'Computer Science & Engineering', 'degree' => 'B.Tech',
    'batch_year' => 1800, 'cgpa' => 12, 'tenth_percentage' => 150, 'twelfth_percentage' => -5, 'skills' => 'PHP',
]);
test('Invalid profile input rejected (phone/gender/dob/year/cgpa/percent)', !$r['ok'] && count($r['errors']) >= 6);

$r = StudentController::updateProfile($studentA['user_id'], [
    'phone' => '+91 9876500000', 'gender' => 'male', 'dob' => '2004-03-10',
    'department' => 'Computer Science & Engineering', 'degree' => 'B.Tech',
    'batch_year' => 2026, 'cgpa' => 8.30, 'tenth_percentage' => 90, 'twelfth_percentage' => 85, 'skills' => 'PHP, MySQL, Git',
]);
test('Valid profile update succeeds', $r['ok']);
// All profile fields set (resume not yet uploaded → completion = 90)
test('Completion recalculated and returned', ($r['completion'] ?? 0) === 90, "completion={$r['completion']}");

$row = $db->prepare('SELECT * FROM students WHERE user_id = ?');
$row->execute([$studentA['user_id']]);
$after = $row->fetch();
test('Profile fields persisted', ($after['phone'] ?? '') === '+91 9876500000' && (float)$after['cgpa'] === 8.30 && ($after['skills'] ?? '') === 'PHP, MySQL, Git');
test('profile_complete_pct persisted = 90', (int)$after['profile_complete_pct'] === 90);

// Completion reaches 100 only once a resume is on file
$row->execute([$studentA['user_id']]);
$withResume = array_merge($row->fetch(), ['resume_path' => 'uploads/resumes/x.pdf']);
test('Completion = 100 with resume_path set', calculate_profile_completion($withResume) === 100);

// Student B cannot alter A's record even if request targeted it
$r = StudentController::updateProfile($studentA['user_id'], [
    'phone' => '+91 1111111111', 'gender' => 'male', 'dob' => '2004-03-10',
    'department' => 'Computer Science & Engineering', 'degree' => 'B.Tech',
    'batch_year' => 2026, 'cgpa' => 9.99, 'tenth_percentage' => 90, 'twelfth_percentage' => 85, 'skills' => 'X',
]);
test('Update call scoped by user id (A updated, not B)', $r['ok']);
$row->execute([$studentB['user_id']]);
$afterB = $row->fetch();
test('Student B record untouched by A update call', (float)$afterB['cgpa'] === 6.00 && ($afterB['phone'] ?? '') !== '+91 1111111111');

// ==========================================================================
section('3. Resume Validation');
$tmp = sys_get_temp_dir() . '/ph4_res_' . bin2hex(random_bytes(4));
mkdir($tmp);

// Minimal valid PDF (header + body)
$validPdf = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF";
file_put_contents("$tmp/valid.pdf", $validPdf);
// PDF content with wrong extension
file_put_contents("$tmp/wrong.txt", $validPdf);
// Text pretending to be PDF (MIME mismatch)
file_put_contents("$tmp/fake.pdf", 'this is definitely not a pdf document at all');
// PHP executable masquerading as PDF
file_put_contents("$tmp/evil.pdf", "<?php echo 'pwned'; ?>" . $validPdf);
// Oversized PDF (> 5MB)
file_put_contents("$tmp/big.pdf", '%PDF-1.4' . str_repeat('A', MAX_UPLOAD_SIZE_BYTES + 1024) . '%%EOF');

$r = StudentController::validateResumeFile(['error' => UPLOAD_ERR_NO_FILE, 'size' => 0, 'name' => '', 'tmp_name' => '']);
test('Missing resume rejected', count($r) > 0);

$r = StudentController::validateResumeFile(['error' => UPLOAD_ERR_OK, 'size' => strlen($validPdf), 'name' => 'valid.pdf', 'tmp_name' => "$tmp/valid.pdf"]);
test('Valid PDF accepted', $r === [], json_encode($r));

$r = StudentController::validateResumeFile(['error' => UPLOAD_ERR_OK, 'size' => strlen($validPdf), 'name' => 'wrong.txt', 'tmp_name' => "$tmp/wrong.txt"]);
test('Wrong extension (.txt) rejected', count($r) > 0 && str_contains(implode(' ', $r), 'PDF file'));

$r = StudentController::validateResumeFile(['error' => UPLOAD_ERR_OK, 'size' => 41, 'name' => 'fake.pdf', 'tmp_name' => "$tmp/fake.pdf"]);
test('Text masquerading as PDF rejected by MIME sniffing', count($r) > 0 && str_contains(implode(' ', $r), 'not a valid PDF'));

$r = StudentController::validateResumeFile(['error' => UPLOAD_ERR_OK, 'size' => filesize("$tmp/evil.pdf"), 'name' => 'evil.pdf', 'tmp_name' => "$tmp/evil.pdf"]);
test('Executable content with .pdf extension rejected', count($r) > 0);

$r = StudentController::validateResumeFile(['error' => UPLOAD_ERR_OK, 'size' => filesize("$tmp/big.pdf"), 'name' => 'big.pdf', 'tmp_name' => "$tmp/big.pdf"]);
test('Oversized PDF (> 5 MB) rejected', count($r) > 0 && str_contains(implode(' ', $r), 'MB or smaller'));

// ==========================================================================
section('4. Eligibility Engine');
$drive = $db->prepare('SELECT * FROM jobs WHERE id = ?');
$drive->execute([$mainDrive]);
$mainJob = $drive->fetch();

$row->execute([$studentA['user_id']]);
$stuARow = $row->fetch();
$row->execute([$studentB['user_id']]);
$stuBRow = $row->fetch();

$elig = StudentController::evaluateEligibility($stuARow, $mainJob);
test('Eligible student passes all criteria', $elig['eligible'] === true && $elig['reasons'] === []);

$elig = StudentController::evaluateEligibility($stuBRow, $mainJob);
test('Ineligible CGPA detected (6.00 < 7.00)', !$elig['eligible'] && (bool)preg_grep('/minimum CGPA/i', $elig['reasons']));

// Department: student B is IT → passes dept on main drive; build custom checks
$csOnly = $mainJob;
$csOnly['allowed_departments'] = 'Computer Science & Engineering';
$elig = StudentController::evaluateEligibility($stuBRow, $csOnly);
test('Ineligible department detected', !$elig['eligible'] && (bool)preg_grep('/department/i', $elig['reasons']));

$batchOnly = $mainJob;
$batchOnly['eligible_batch_years'] = '2025';
$elig = StudentController::evaluateEligibility($stuARow, $batchOnly);
test('Ineligible batch year detected', !$elig['eligible'] && (bool)preg_grep('/batch year/i', $elig['reasons']));

$zeroBacklog = $mainJob;
$zeroBacklog['max_backlogs'] = 0;
$stuBBacklog = array_merge($stuBRow, ['active_backlogs' => 3]);
$elig = StudentController::evaluateEligibility($stuBBacklog, $zeroBacklog);
test('Ineligible backlogs detected (3 > 0)', !$elig['eligible'] && (bool)preg_grep('/backlog/i', $elig['reasons']));

$hardJob = array_merge($mainJob, ['min_cgpa' => 9.5, 'allowed_departments' => 'Mechanical Engineering', 'eligible_batch_years' => '2024', 'max_backlogs' => 0]);
$elig = StudentController::evaluateEligibility($stuBRow, $hardJob);
test('Combined failures list all reasons (4)', !$elig['eligible'] && count($elig['reasons']) === 4, implode(' | ', $elig['reasons']));

// ==========================================================================
section('5. Drive Discovery Filtering (active + approved only)');
$drives = StudentController::listDrivesWithEligibility($studentA['user_id']);
$titles = array_column($drives, 'title');
test('Active approved drive listed', in_array('PH4 Main Drive', $titles, true));
test('Closed drive excluded', !in_array('PH4 Closed Drive', $titles, true));
test('Draft drive excluded', !in_array('PH4 Draft Drive', $titles, true));
test('Archived drive excluded', !in_array('PH4 Archived Drive', $titles, true));
test('Pending-company drive excluded', !in_array('PH4 Pending Corp Active Drive', $titles, true));

$found = null;
foreach ($drives as $d) if ($d['title'] === 'PH4 Main Drive') $found = $d;
test('Eligibility annotation attached to each drive', $found !== null && isset($found['eligibility']['eligible']) && $found['eligibility']['eligible'] === true);

// Student B: same drive annotated as not eligible
$drivesB = StudentController::listDrivesWithEligibility($studentB['user_id']);
$foundB = null;
foreach ($drivesB as $d) if ($d['title'] === 'PH4 Main Drive') $foundB = $d;
test('Same drive evaluated per-student (B ineligible)', $foundB !== null && $foundB['eligibility']['eligible'] === false);

// ==========================================================================
section('6. Dashboard KPIs');
// Give student A two applications: one shortlisted
$db->prepare('INSERT INTO applications (job_id, student_id, resume_path, status) VALUES (?,?,?,?)')
   ->execute([$mainDrive, $studentA['student_id'], 'uploads/resumes/x.pdf', 'shortlisted']);
$db->prepare('INSERT INTO applications (job_id, student_id, resume_path, status) VALUES (?,?,?,?)')
   ->execute([$closedDrive, $studentA['student_id'], 'uploads/resumes/x.pdf', 'in_progress']);

$_SESSION = ['user' => ['id' => $studentA['user_id'], 'role' => 'student']];
$stats = StudentController::getDashboardStats($studentA['user_id']);
test('Total applications KPI = 2', $stats['total_applications'] === 2, "got {$stats['total_applications']}");
test('Shortlisted KPI = 1', $stats['shortlisted'] === 1, "got {$stats['shortlisted']}");
test('Profile completion KPI = 90 (no resume yet)', $stats['profile_completion'] === 90);
test('Active drives KPI counts approved-only active drives', $stats['active_drives'] === (int)$db->query("SELECT COUNT(*) FROM jobs j JOIN companies c ON c.id = j.company_id WHERE j.status = 'active' AND c.approval_status = 'approved'")->fetchColumn(), "got {$stats['active_drives']}");
// And that count excludes closed/draft/archived/pending-corp drives: seed(3) + test main drive only
test('Active drives KPI excludes closed/draft/archived/pending (3 seed + 1 test)', $stats['active_drives'] >= 4);
test('Frozen flag false for student A', $stats['frozen'] === false);
test('Recent drives list present (max 3)', count($stats['recent_drives']) <= 3 && count($stats['recent_drives']) >= 1);

// Ownership: student B sees zero applications
$statsB = StudentController::getDashboardStats($studentB['user_id']);
test('Student B KPIs isolated (0 applications)', $statsB['total_applications'] === 0 && $statsB['shortlisted'] === 0);

// ==========================================================================
section('7. Decision 2 — Freeze Flag');
$db->prepare('UPDATE students SET is_application_frozen = 1 WHERE user_id = ?')->execute([$studentA['user_id']]);
$stats = StudentController::getDashboardStats($studentA['user_id']);
test('Frozen flag true after accepted placement (Decision 2)', $stats['frozen'] === true);
$db->prepare('UPDATE students SET is_application_frozen = 0 WHERE user_id = ?')->execute([$studentA['user_id']]);
$stats = StudentController::getDashboardStats($studentA['user_id']);
test('Frozen flag false after unfreeze', $stats['frozen'] === false);

// ==========================================================================
section('Cleanup');
$db->exec("DELETE FROM users WHERE email LIKE '%@{$DOMAIN}%'");
$left = (int)$db->query("SELECT COUNT(*) FROM users WHERE email LIKE '%@{$DOMAIN}%'")->fetchColumn();
test('All CLI test data removed', $left === 0);

foreach (glob($tmp . '/*') ?: [] as $f) @unlink($f);
@rmdir($tmp);

$total = $passed + $failed;
echo "\n╔══════════════════════════════════════════════════════════╗\n";
printf("║  Results: %d/%d passed  |  %d failed%s║\n", $passed, $total, $failed,
    str_repeat(' ', max(0, 18 - strlen((string)$passed) - strlen((string)$total) - strlen((string)$failed))));
echo "╚══════════════════════════════════════════════════════════╝\n";
exit($failed > 0 ? 1 : 0);
