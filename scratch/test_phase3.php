<?php
/**
 * CampusHire — Phase 3 CLI Test Suite
 * Tests ContactController, CompanyController (profile + logo validation),
 * and DriveController (CRUD, ownership, Decision 1 approval guard) directly
 * against the live MySQL database.
 *
 * Usage: D:\xampp\php\php.exe scratch/test_phase3.php
 */

define('ROOT', dirname(__DIR__));
require_once ROOT . '/config/config.php';
require_once ROOT . '/config/database.php';
require_once ROOT . '/config/helpers.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/controllers/ContactController.php';
require_once ROOT . '/controllers/CompanyController.php';
require_once ROOT . '/controllers/DriveController.php';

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
echo "║   CampusHire — Phase 3 Landing & Company Workspace Suite ║\n";
echo "╚══════════════════════════════════════════════════════════╝\n";

$db = get_db();
$DOMAIN = 'ph3-cli-test.dev';

// ── Cleanup previous runs ──
$db->exec("DELETE FROM users WHERE email LIKE '%@{$DOMAIN}%'");
$db->exec("DELETE FROM contact_messages WHERE email LIKE '%@{$DOMAIN}%'");

// ── Seed two test companies: A (approved), B (pending) ──
$roles = $db->query('SELECT name, id FROM roles')->fetchAll(PDO::FETCH_KEY_PAIR);
$companyRoleId = (int)$roles['company'];

function make_test_company(PDO $db, int $companyRoleId, string $email, string $name, string $approval): array {
    $db->prepare('INSERT INTO users (role_id, email, password_hash, status) VALUES (?,?,?,?)')
       ->execute([$companyRoleId, $email, password_hash('Test@12345', PASSWORD_BCRYPT), 'active']);
    $userId = (int)$db->lastInsertId();
    $db->prepare('INSERT INTO companies (user_id, name, contact_person, approval_status) VALUES (?,?,?,?)')
       ->execute([$userId, $name, 'Test Contact', $approval]);
    return ['user_id' => $userId, 'company_id' => (int)$db->lastInsertId(), 'email' => $email];
}

$companyA = make_test_company($db, $companyRoleId, "corp-a@{$DOMAIN}", 'CLI Corp A', 'approved');
$companyB = make_test_company($db, $companyRoleId, "corp-b@{$DOMAIN}", 'CLI Corp B', 'pending');

// ==========================================================================
section('1. ContactController — Validation');
$r = ContactController::submit([]);
test('Empty submission rejected', !$r['ok'] && count($r['errors']) >= 3);

$r = ContactController::submit(['name' => 'X', 'email' => 'not-an-email', 'subject' => 'S', 'message' => 'short']);
test('Invalid email rejected', !$r['ok'] && (bool)preg_grep('/valid email/', $r['errors']));

$r = ContactController::submit(['name' => 'X', 'email' => "x@{$DOMAIN}", 'subject' => 'S', 'message' => 'short']);
test('Too-short message rejected', !$r['ok'] && (bool)preg_grep('/at least 10/', $r['errors']));

// ==========================================================================
section('2. ContactController — Persistence');
$r = ContactController::submit([
    'name'    => 'Landing Visitor',
    'email'   => "visitor@{$DOMAIN}",
    'subject' => 'Phase 3 CLI inquiry',
    'message' => 'This is a valid test message for the contact form.',
]);
test('Valid contact submission succeeds', $r['ok']);

$row = $db->query("SELECT * FROM contact_messages WHERE email = 'visitor@{$DOMAIN}'")->fetch();
test('Contact row persisted in contact_messages', (bool)$row);
test('Contact status defaults to unread', ($row['status'] ?? '') === 'unread');
test('Contact subject stored correctly', ($row['subject'] ?? '') === 'Phase 3 CLI inquiry');

// ==========================================================================
section('3. CompanyController — Profile Update & Ownership');
$_SESSION = ['user' => ['id' => $companyA['user_id'], 'role' => 'company', 'name' => 'CLI Corp A']];

$r = CompanyController::updateProfile($companyA['user_id'], [
    'name' => '', 'industry' => 'IT', 'website' => 'https://corp-a.test', 'location' => 'Pune',
    'contact_person' => 'CP', 'contact_phone' => '+91 9000000000', 'description' => 'Desc',
]);
test('Empty company name rejected', !$r['ok'] && (bool)preg_grep('/name is required/', $r['errors']));

$r = CompanyController::updateProfile($companyA['user_id'], [
    'name' => 'CLI Corp A Renamed', 'industry' => 'IT', 'website' => 'not-a-url', 'location' => 'Pune',
    'contact_person' => 'CP', 'contact_phone' => 'abc', 'description' => 'Desc',
]);
test('Invalid website + phone rejected', !$r['ok'] && count($r['errors']) === 2);

$r = CompanyController::updateProfile($companyA['user_id'], [
    'name' => 'CLI Corp A Renamed', 'industry' => 'IT', 'website' => 'https://corp-a.test', 'location' => 'Pune',
    'contact_person' => 'CP', 'contact_phone' => '+91 9000000000', 'description' => 'Updated desc',
]);
test('Valid profile update succeeds', $r['ok']);

$row = $db->prepare('SELECT * FROM companies WHERE id = ?');
$row->execute([$companyA['company_id']]);
$compA = $row->fetch();
test('Profile changes persisted', ($compA['name'] ?? '') === 'CLI Corp A Renamed' && ($compA['description'] ?? '') === 'Updated desc');
test('Session display name synced', ($_SESSION['user']['name'] ?? '') === 'CLI Corp A Renamed');

// Company B updates with same fields — only B's row may change
$r = CompanyController::updateProfile($companyB['user_id'], [
    'name' => 'CLI Corp B Own Update', 'industry' => '', 'website' => '', 'location' => '',
    'contact_person' => '', 'contact_phone' => '', 'description' => '',
]);
$row->execute([$companyA['company_id']]);
$compAAfter = $row->fetch();
$row->execute([$companyB['company_id']]);
$compBAfter = $row->fetch();
test('Ownership: B update does NOT touch A record', ($compAAfter['name'] ?? '') === 'CLI Corp A Renamed');
test('Ownership: B update applies to B record', ($compBAfter['name'] ?? '') === 'CLI Corp B Own Update');

// ==========================================================================
section('4. CompanyController — Logo Validation');
$tmpDir = sys_get_temp_dir() . '/ph3_logo_' . bin2hex(random_bytes(4));
mkdir($tmpDir);

// A real 1x1 PNG
$pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
file_put_contents("$tmpDir/real.png", $pngBytes);
// PNG bytes with .txt extension (extension check)
file_put_contents("$tmpDir/fake.txt", $pngBytes);
// Pure text with .png extension (MIME check)
file_put_contents("$tmpDir/text.png", 'this is definitely not an image');
// Oversized valid-extension text file (> 5 MB)
file_put_contents("$tmpDir/big.png", str_repeat('A', (int)(MAX_UPLOAD_SIZE_BYTES + 1024)));

$r = CompanyController::validateLogoFile(['error' => UPLOAD_ERR_NO_FILE, 'size' => 0, 'name' => '', 'tmp_name' => '']);
test('Missing file rejected', !$r === false && count($r) > 0 && str_contains($r[0] ?? '', 'choose'));

$r = CompanyController::validateLogoFile(['error' => UPLOAD_ERR_OK, 'size' => strlen($pngBytes), 'name' => 'real.png', 'tmp_name' => "$tmpDir/real.png"]);
test('Valid PNG passes validation', $r === [], json_encode($r));

$r = CompanyController::validateLogoFile(['error' => UPLOAD_ERR_OK, 'size' => strlen($pngBytes), 'name' => 'fake.txt', 'tmp_name' => "$tmpDir/fake.txt"]);
test('Image bytes with .txt extension rejected', count($r) > 0 && str_contains($r[0], 'JPG, PNG'));

$r = CompanyController::validateLogoFile(['error' => UPLOAD_ERR_OK, 'size' => 31, 'name' => 'text.png', 'tmp_name' => "$tmpDir/text.png"]);
test('Text content with .png extension rejected (MIME sniffing)', count($r) > 0 && str_contains($r[0] ?? '' . implode(' ', $r), 'not a valid image'));

$r = CompanyController::validateLogoFile(['error' => UPLOAD_ERR_OK, 'size' => MAX_UPLOAD_SIZE_BYTES + 1024, 'name' => 'big.png', 'tmp_name' => "$tmpDir/big.png"]);
test('Oversized file (> 5 MB) rejected', count($r) > 0 && str_contains(implode(' ', $r), 'MB or smaller'));

// ==========================================================================
section('5. DriveController — Decision 1 Guard (Pending Company)');
$driveInput = [
    'title' => 'CLI Test Drive', 'job_type' => 'full_time',
    'description' => 'A test drive description.', 'location' => 'Chennai',
    'salary_package' => 'INR 6.0 LPA', 'vacancies' => '3', 'min_cgpa' => '6.5',
    'max_backlogs' => '0',
    'allowed_departments' => ['Computer Science & Engineering', 'Information Technology'],
    'eligible_batch_years' => ['2026', '2027'],
    'deadline' => date('Y-m-d H:i:s', strtotime('+10 days')),
    'drive_date' => date('Y-m-d', strtotime('+15 days')),
];

// B is pending → publish attempt must be rejected
$pubInput = array_merge($driveInput, ['action' => 'publish']);
$r = DriveController::create($companyB['user_id'], $pubInput);
test('Decision 1: pending company publish attempt REJECTED', !$r['ok'] && (bool)preg_grep('/pending approval/', $r['errors']));
$noActive = $db->prepare("SELECT COUNT(*) FROM jobs WHERE company_id = ? AND status = 'active'");
$noActive->execute([$companyB['company_id']]);
test('Decision 1: no active drive exists for pending company', (int)$noActive->fetchColumn() === 0);

// B saves draft → allowed
$draftInput = array_merge($driveInput, ['action' => 'draft']);
$r = DriveController::create($companyB['user_id'], $draftInput);
test('Pending company draft creation SUCCEEDED', $r['ok'], "job_id={$r['job_id']}");
$draftJobId = $r['job_id'];
$row = $db->prepare('SELECT status FROM jobs WHERE id = ?');
$row->execute([$draftJobId]);
test('Draft stored with status = draft', $row->fetchColumn() === 'draft');

// Invalid drive input rejected
$badInput = array_merge($driveInput, ['title' => '', 'vacancies' => '0', 'min_cgpa' => '15', 'allowed_departments' => [], 'eligible_batch_years' => []]);
$r = DriveController::create($companyA['user_id'], $badInput);
test('Invalid drive input rejected with multiple errors', !$r['ok'] && count($r['errors']) >= 4);

// ==========================================================================
section('6. DriveController — Approved Company Publish & Update');
$r = DriveController::create($companyA['user_id'], $pubInput);
test('Approved company publish SUCCEEDED', $r['ok']);
$publishedJobId = $r['job_id'];
$row->execute([$publishedJobId]);
test('Published drive status = active', $row->fetchColumn() === 'active');

$r = DriveController::create($companyA['user_id'], $draftInput);
$approvedDraftId = $r['job_id'];
test('Approved company can also save drafts', $r['ok']);

$rowTS = $db->prepare('SELECT title, status FROM jobs WHERE id = ?');

// Update published drive
$r = DriveController::update($companyA['user_id'], $publishedJobId, array_merge($driveInput, ['title' => 'CLI Test Drive v2', 'action' => 'publish']));
test('Drive update succeeds', $r['ok']);
$rowTS->execute([$publishedJobId]);
$upd = $rowTS->fetch();
test('Update persisted (title + still active)', ($upd['title'] ?? '') === 'CLI Test Drive v2' && ($upd['status'] ?? '') === 'active');

// Pending company cannot publish via UPDATE either (draft stays draft)
$r = DriveController::update($companyB['user_id'], $draftJobId, array_merge($driveInput, ['action' => 'publish']));
test('Decision 1: pending company publish-via-update REJECTED', !$r['ok'] && (bool)preg_grep('/pending approval/', $r['errors']));
$row->execute([$draftJobId]);
test('Draft NOT promoted to active', $row->fetchColumn() !== 'active');

// Approved company publishing an existing draft works
$r = DriveController::update($companyA['user_id'], $approvedDraftId, array_merge($driveInput, ['action' => 'publish']));
$row->execute([$approvedDraftId]);
test('Approved company can publish existing draft', $r['ok'] && $row->fetchColumn() === 'active');

// ==========================================================================
section('7. DriveController — Ownership Protection');
$r = DriveController::update($companyB['user_id'], $publishedJobId, array_merge($driveInput, ['title' => 'HACKED', 'action' => 'publish']));
test('Company B cannot update Company A drive (not_found)', $r['not_found'] ?? false);
$rowTS->execute([$publishedJobId]);
test('Company A drive unchanged after foreign update attempt', ($rowTS->fetch()['title'] ?? '') === 'CLI Test Drive v2');

$foreign = DriveController::getOwnDrive($companyB['user_id'], $publishedJobId);
test('getOwnDrive() returns null for foreign drive', $foreign === null);

$r = DriveController::delete($companyB['user_id'], $publishedJobId);
test('Company B cannot delete Company A drive', $r['not_found'] ?? false);

$list = DriveController::listOwnDrives($companyB['user_id']);
$ids = array_column($list, 'id');
test('listOwnDrives() returns only own drives', !in_array($publishedJobId, $ids, true) && in_array($draftJobId, $ids, true));

// ==========================================================================
section('8. DriveController — Close & Delete Rules');
// Give the approved draft (now active) an application so delete is blocked
$db->prepare('INSERT INTO users (role_id, email, password_hash, status) VALUES (?,?,?,?)')
   ->execute([(int)$roles['student'], "stu@{$DOMAIN}", password_hash('Test@12345', PASSWORD_BCRYPT), 'active']);
$stuUserId = (int)$db->lastInsertId();
$db->prepare('INSERT INTO students (user_id, roll_number, first_name, last_name, department, degree, batch_year, cgpa) VALUES (?,?,?,?,?,?,?,?)')
   ->execute([$stuUserId, 'CLITST01', 'Test', 'Student', 'Information Technology', 'B.Tech', 2026, 8.0]);
$stuId = (int)$db->lastInsertId();
$db->prepare('INSERT INTO applications (job_id, student_id, resume_path) VALUES (?,?,?)')
   ->execute([$publishedJobId, $stuId, 'uploads/resumes/test.pdf']);

$r = DriveController::delete($companyA['user_id'], $publishedJobId);
test('Delete blocked when drive has applications', !$r['ok'] && str_contains($r['errors'][0] ?? '', 'cannot be deleted'));

$r = DriveController::update($companyA['user_id'], $publishedJobId, ['action' => 'close']);
$row->execute([$publishedJobId]);
test('Close succeeds → status = closed', $r['ok'] && $row->fetchColumn() === 'closed');

// Zero-application drive deletes cleanly
$r = DriveController::delete($companyA['user_id'], $approvedDraftId);
test('Delete succeeds when no applications exist', $r['ok']);
$row->execute([$approvedDraftId]);
test('Deleted drive gone from DB', $row->fetchColumn() === false);

// Draft with deadline in the past is still savable (deadline strictness only matters for publish UX)
$oldDeadline = array_merge($driveInput, ['deadline' => date('Y-m-d H:i:s', strtotime('-2 days'))]);
$r = DriveController::create($companyA['user_id'], array_merge($oldDeadline, ['action' => 'draft']));
test('Draft with past deadline accepted (draft flexibility)', $r['ok']);
if ($r['ok']) { DriveController::delete($companyA['user_id'], $r['job_id']); }

// ==========================================================================
section('Cleanup');
$db->exec("DELETE FROM users WHERE email LIKE '%@{$DOMAIN}%'");
$db->exec("DELETE FROM contact_messages WHERE email LIKE '%@{$DOMAIN}%'");
$leftUsers  = (int)$db->query("SELECT COUNT(*) FROM users WHERE email LIKE '%@{$DOMAIN}%'")->fetchColumn();
$leftMsgs   = (int)$db->query("SELECT COUNT(*) FROM contact_messages WHERE email LIKE '%@{$DOMAIN}%'")->fetchColumn();
test('All CLI test data removed', $leftUsers === 0 && $leftMsgs === 0);

foreach (glob($tmpDir . '/*') ?: [] as $f) @unlink($f);
@rmdir($tmpDir);

$total = $passed + $failed;
echo "\n╔══════════════════════════════════════════════════════════╗\n";
printf("║  Results: %d/%d passed  |  %d failed%s║\n", $passed, $total, $failed,
    str_repeat(' ', max(0, 18 - strlen((string)$passed) - strlen((string)$total) - strlen((string)$failed))));
echo "╚══════════════════════════════════════════════════════════╝\n";
exit($failed > 0 ? 1 : 0);
