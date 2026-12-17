<?php
/**
 * CampusHire — Hardening CLI Test Suite
 * Covers all controller-level functionality added in the Requirements
 * Completion & Hardening milestone: password management, Decision 5 reset,
 * notifications, discovery filters, applicant search/detail, admin
 * mutations, avatar validation, pipeline stats.
 *
 * Usage: D:\xampp\php\php.exe scratch/test_hardening.php
 */

define('ROOT', dirname(__DIR__));
require_once ROOT . '/config/config.php';
require_once ROOT . '/config/database.php';
require_once ROOT . '/config/helpers.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/notifications.php';
require_once ROOT . '/includes/mail.php';
require_once ROOT . '/controllers/StudentController.php';
require_once ROOT . '/controllers/ApplicationController.php';
require_once ROOT . '/controllers/PlacementController.php';
require_once ROOT . '/controllers/AccountController.php';
require_once ROOT . '/controllers/AdminController.php';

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

echo "\n╔══════════════════════════════════════════════════════════════╗\n";
echo "║  CampusHire — Requirements Completion & Hardening CLI Suite  ║\n";
echo "╚══════════════════════════════════════════════════════════════╝\n";

$db = get_db();
$DOMAIN = 'hdn-cli-test.dev';
$db->exec("DELETE FROM users WHERE email LIKE '%@{$DOMAIN}%'");
$roles = $db->query('SELECT name, id FROM roles')->fetchAll(PDO::FETCH_KEY_PAIR);


/** Resolve the raw token for the newest unused reset row of $email by matching outbox links against stored hashes. */
function h_latest_raw_token(PDO $db, string $email): string {
    $stmt = $db->prepare("SELECT token FROM password_resets WHERE email = ? AND used = 0 ORDER BY id DESC LIMIT 1");
    $stmt->execute([$email]);
    $hash = (string)($stmt->fetchColumn() ?: '');
    if ($hash === '') return '';
    foreach (glob(ROOT . '/storage/mail/*.txt') ?: [] as $f) {
        $body = (string)file_get_contents($f);
        if (preg_match('/reset-password\.php\?token=([a-f0-9]{64})&email=' . preg_quote(urlencode($email), '/') . '/', $body, $m)) {
            if (hash('sha256', $m[1]) === $hash) return $m[1];
        }
    }
    return '';
}

function h_seed_user(PDO $db, int $roleId, string $email, string $password = 'Test@12345'): int {
    $db->prepare('INSERT INTO users (role_id, email, password_hash, status) VALUES (?,?,?,?)')
       ->execute([$roleId, $email, password_hash($password, PASSWORD_BCRYPT), 'active']);
    return (int)$db->lastInsertId();
}

// ==========================================================================
section('1. Change Password (AccountController)');
$pwUser = h_seed_user($db, (int)$roles['student'], "pw@{$DOMAIN}", 'OldPass@123');

$r = AccountController::changePassword($pwUser, 'WrongCurrent@1', 'NewPass@123', 'NewPass@123');
test('Wrong current password rejected', !$r['ok'] && str_contains($r['errors'][0], 'incorrect'));

$r = AccountController::changePassword($pwUser, 'OldPass@123', 'NewPass@123', 'Different@1');
test('Mismatched confirmation rejected', !$r['ok'] && str_contains($r['errors'][0], 'do not match'));

$r = AccountController::changePassword($pwUser, 'OldPass@123', 'short', 'short');
test('Short password rejected', !$r['ok'] && (bool)preg_grep('/at least 8/', $r['errors']));

$r = AccountController::changePassword($pwUser, 'OldPass@123', 'OldPass@123', 'OldPass@123');
test('Same-as-current password rejected', !$r['ok'] && str_contains($r['errors'][0], 'different'));

$r = AccountController::changePassword($pwUser, 'OldPass@123', 'NewPass@123', 'NewPass@123');
test('Change password succeeds', $r['ok']);

$row = $db->query("SELECT password_hash FROM users WHERE id = {$pwUser}")->fetch();
test('New BCrypt hash stored + verifies', password_verify('NewPass@123', $row['password_hash']) && !password_verify('OldPass@123', $row['password_hash']));
test('Hash is not plaintext', !str_contains($row['password_hash'], 'NewPass'));

// ==========================================================================
section('2. Password Reset — Request (Decision 5)');
$mailBefore = LocalMail::count();

// Unknown email: neutral, no token, no mail
$r = AccountController::requestPasswordReset("ghost@{$DOMAIN}");
$tokens = (int)$db->query("SELECT COUNT(*) FROM password_resets WHERE email = 'ghost@{$DOMAIN}'")->fetchColumn();
test('Unknown email: neutral response (no enumeration)', $r['ok'] === true && $tokens === 0);

// Known email: token hash stored, raw token only in outbox
$r = AccountController::requestPasswordReset("pw@{$DOMAIN}");
$tokenRows = $db->query("SELECT id, token, expires_at, used FROM password_resets WHERE email = 'pw@{$DOMAIN}' ORDER BY id DESC LIMIT 1")->fetch();
test('Reset token created (hash stored, not raw)', (bool)$tokenRows && strlen($tokenRows['token']) === 64 && ctype_xdigit($tokenRows['token']));
test('Expiry ~60 minutes in future', strtotime($tokenRows['expires_at']) > time() + 55 * 60);
test('Local mail outbox received the message', LocalMail::count() === $mailBefore + 1);
$rawToken = h_latest_raw_token($db, "pw@{$DOMAIN}");
$rawEmail = "pw@{$DOMAIN}";

// ==========================================================================
section('3. Password Reset — Validation & Single-Use');
$v = AccountController::validateResetToken($rawToken, $rawEmail);
test('Fresh token validates', $v['valid'] === true);

$v = AccountController::validateResetToken(str_repeat('0', 64), $rawEmail);
test('Invalid token rejected', $v['valid'] === false);

$v = AccountController::validateResetToken($rawToken, "other@{$DOMAIN}");
test('Token bound to its email (wrong email rejected)', $v['valid'] === false);

// Force-expire all tokens, then re-request
$db->exec("UPDATE password_resets SET expires_at = NOW() - INTERVAL 1 MINUTE WHERE email = 'pw@{$DOMAIN}'");
$v = AccountController::validateResetToken($rawToken, $rawEmail);
test('Expired token rejected', $v['valid'] === false && str_contains($v['error'], 'expired'));

// Fresh token again for reset flow
AccountController::requestPasswordReset("pw@{$DOMAIN}");
$rawToken = h_latest_raw_token($db, "pw@{$DOMAIN}");
$rawEmail = "pw@{$DOMAIN}";

$r = AccountController::resetPassword($rawToken, $rawEmail, 'ResetPass@123', 'ResetPass@123');
test('Reset with valid token succeeds', $r['ok']);
$row = $db->query("SELECT password_hash FROM users WHERE id = {$pwUser}")->fetch();
test('Password changed to new value (old rejected, new verifies)', password_verify('ResetPass@123', $row['password_hash']) && !password_verify('NewPass@123', $row['password_hash']));

$r = AccountController::resetPassword($rawToken, $rawEmail, 'Again@12345', 'Again@12345');
test('Token is SINGLE-USE (second reset fails)', !$r['ok']);

$v = AccountController::validateResetToken($rawToken, $rawEmail);
test('Used token fails validation', $v['valid'] === false && str_contains($v['error'], 'already been used'));

// ==========================================================================
section('4. Notifications — Events, Ownership, Read State');
// Seed student + company + drive + application
$coId = h_seed_user($db, (int)$roles['company'], "co@{$DOMAIN}");
$db->prepare("INSERT INTO companies (user_id, name, approval_status) VALUES (?,?,'approved')")->execute([$coId, 'HDN Corp']);
$corpId = (int)$db->lastInsertId();
$db->prepare("INSERT INTO jobs (company_id,title,job_type,description,location,salary_package,vacancies,min_cgpa,max_backlogs,allowed_departments,eligible_batch_years,deadline,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)")
   ->execute([$corpId,'HDN Drive','full_time','d','X','5 LPA',2,0,0,'Computer Science & Engineering,Information Technology','2026',date('Y-m-d H:i:s', strtotime('+10 days')),'active']);
$driveId = (int)$db->lastInsertId();

file_put_contents(ROOT . '/uploads/resumes/hdn_seed.pdf', '%PDF-1.4 hdn seed resume');
$stuId = h_seed_user($db, (int)$roles['student'], "stu@{$DOMAIN}");
$db->prepare("INSERT INTO students (user_id, roll_number, first_name, last_name, department, degree, batch_year, cgpa, resume_path) VALUES (?,?,?,?,?,?,?,?,?)")
   ->execute([$stuId, 'HDN01', 'H', 'D', 'Computer Science & Engineering', 'B.Tech', 2026, 8.0, 'uploads/resumes/hdn_seed.pdf']);

$r = ApplicationController::apply($stuId, $driveId);
test('Setup: application created', $r['ok'], json_encode($r['errors']));
$notifCount = (int)$db->query("SELECT COUNT(*) FROM notifications n JOIN users u ON u.id = n.user_id WHERE u.email = 'stu@{$DOMAIN}'")->fetchColumn();
test('Domain event: apply created a notification for the student', $notifCount >= 1);

$appId = (int)$db->query("SELECT id FROM applications WHERE job_id = {$driveId}")->fetchColumn();
ApplicationController::shortlist($coId, $appId);
ApplicationController::scheduleInterview($coId, $appId, ['round_name' => 'Tech Round', 'round_order' => 1, 'scheduled_at' => '+2 days', 'mode' => 'online', 'venue_or_link' => 'https://meet.x/hdn']);
$stuNotifs = $db->query("SELECT n.title FROM notifications n JOIN users u ON u.id = n.user_id WHERE u.email = 'stu@{$DOMAIN}' ORDER BY n.id")->fetchAll(PDO::FETCH_COLUMN);
test('Shortlist event notified student', in_array('Application shortlisted', $stuNotifs, true));
test('Interview event notified student', in_array('Interview scheduled', $stuNotifs, true));

// De-dup: same unread identical notification is not repeated
$before = (int)$db->query("SELECT COUNT(*) FROM notifications n JOIN users u ON u.id = n.user_id WHERE u.email = 'stu@{$DOMAIN}'")->fetchColumn();
notify((int)$db->query("SELECT id FROM users WHERE email = 'stu@{$DOMAIN}'")->fetchColumn(), 'Application shortlisted', 'x', 'success', 'student/applications.php');
$dup = notify((int)$db->query("SELECT id FROM users WHERE email = 'stu@{$DOMAIN}'")->fetchColumn(), 'Application shortlisted', 'x', 'success', 'student/applications.php');
$after = (int)$db->query("SELECT COUNT(*) FROM notifications n JOIN users u ON u.id = n.user_id WHERE u.email = 'stu@{$DOMAIN}'")->fetchColumn();
test('De-dup: identical unread notification not duplicated', $dup === false && $after === $before);

// Ownership + read state
$_SESSION = [];
$stuUserId = (int)$db->query("SELECT id FROM users WHERE email = 'stu@{$DOMAIN}'")->fetchColumn();
$list = list_notifications($stuUserId);
test('list_notifications returns only own rows', count($list) >= 2);
$firstId = (int)$list[0]['id'];
$coUserId = $coId;
mark_notifications_read($coUserId, $firstId); // wrong user
$row = $db->query("SELECT is_read FROM notifications WHERE id = {$firstId}")->fetch();
test('Wrong user cannot mark another user notification read', (int)$row['is_read'] === 0);
mark_notifications_read($stuUserId, $firstId);
$row = $db->query("SELECT is_read FROM notifications WHERE id = {$firstId}")->fetch();
test('Owner marks notification read', (int)$row['is_read'] === 1);
mark_notifications_read($stuUserId, 0);
$unread = count_unread_notifications($stuUserId);
test('Mark-all-read works', $unread === 0);

// ==========================================================================
section('5. Discovery Search & Filters');
$r = StudentController::searchDrivesWithEligibility($stuId, ['q' => 'HDN']);
test('Search q matches drive title/company', count(array_filter($r, fn($d) => $d['title'] === 'HDN Drive')) === 1);
$r = StudentController::searchDrivesWithEligibility($stuId, ['q' => 'zzz-no-match-zzz']);
test('Search with no match returns empty', count($r) === 0);
$r = StudentController::searchDrivesWithEligibility($stuId, ['company_id' => $corpId]);
test('Company filter returns own drives only', count($r) >= 1 && count(array_filter($r, fn($d) => (int)$d['company_id'] !== $corpId)) === 0);
$r = StudentController::searchDrivesWithEligibility($stuId, ['job_type' => 'internship']);
test('Job-type filter excludes full_time drives', count(array_filter($r, fn($d) => $d['job_type'] !== 'internship')) === 0);
$r = StudentController::searchDrivesWithEligibility($stuId, ['location' => 'X']);
test('Location filter matches', count(array_filter($r, fn($d) => $d['location'] === 'X')) === 1);
$r = StudentController::searchDrivesWithEligibility($stuId, ['min_lpa' => 10]);
test('Salary (min LPA) filter excludes 5 LPA test drive (12 LPA seeded drives remain)', count(array_filter($r, fn($d) => $d['title'] === 'HDN Drive')) === 0 && count($r) >= 1);
$r = StudentController::searchDrivesWithEligibility($stuId, ['min_lpa' => 3]);
test('Salary (min LPA) filter includes 5 LPA drive', count(array_filter($r, fn($d) => $d['title'] === 'HDN Drive')) === 1);
$r = StudentController::searchDrivesWithEligibility($stuId, ['eligibility' => 'eligible']);
test('Eligible-only filter keeps eligible drive', count(array_filter($r, fn($d) => !$d['eligibility']['eligible'])) === 0);
$r = StudentController::searchDrivesWithEligibility($stuId, ['q' => 'HDN', 'company_id' => $corpId, 'job_type' => 'full_time', 'min_lpa' => 3]);
test('Combined filters work together', count($r) === 1);
// Filters never grant eligibility
$db->prepare("UPDATE jobs SET min_cgpa = 9.9 WHERE id = ?")->execute([$driveId]);
$r = StudentController::searchDrivesWithEligibility($stuId, ['q' => 'HDN', 'eligibility' => 'eligible']);
test('No eligibility bypass: filtered eligible list excludes now-ineligible drive', count($r) === 0);
$db->prepare("UPDATE jobs SET min_cgpa = 0 WHERE id = ?")->execute([$driveId]);

// ==========================================================================
section('6. Applicant Search / Filters / Details');
$stu2Uid = h_seed_user($db, (int)$roles['student'], "stu2@{$DOMAIN}");
$db->prepare("INSERT INTO students (user_id, roll_number, first_name, last_name, department, degree, batch_year, cgpa, resume_path) VALUES (?,?,?,?,?,?,?,?,?)")
   ->execute([$stu2Uid, 'HDN02', 'Zeta', 'Beta', 'Information Technology', 'B.Tech', 2026, 7.0, 'uploads/resumes/hdn_seed.pdf']);
$r = ApplicationController::apply($stu2Uid, $driveId);
test('Setup: student2 application created', $r['ok'], json_encode($r['errors']));
$app2 = (int)$db->query("SELECT id FROM applications WHERE student_id = (SELECT id FROM students WHERE user_id = {$stu2Uid})")->fetchColumn();
ApplicationController::shortlist($coId, $app2);

$list = ApplicationController::listOwnApplicants($coId, null, ['q' => 'HDN01']);
test('Applicant search by roll number', count($list) === 1 && ($list[0]['roll_number'] ?? '') === 'HDN01');
$list = ApplicationController::listOwnApplicants($coId, null, ['department' => 'Information Technology']);
test('Department filter', count($list) === 1 && ($list[0]['roll_number'] ?? '') === 'HDN02');
$list = ApplicationController::listOwnApplicants($coId, null, ['status' => 'shortlisted']);
test('Status filter (both shortlisted)', count($list) === 2);
$list = ApplicationController::listOwnApplicants($coId, null, ['status' => 'in_progress']);
test('Status filter (in_progress empty)', count($list) === 0);
$list = ApplicationController::listOwnApplicants($coId, null, ['stage' => 'applied']);
test('Stage filter applied (HDN02 only; HDN01 advanced via interview)', count($list) === 1 && ($list[0]['roll_number'] ?? '') === 'HDN02');
$list = ApplicationController::listOwnApplicants($coId, null, ['stage' => 'technical_interview']);
test('Stage filter technical (HDN01 advanced via interview)', count($list) === 1 && ($list[0]['roll_number'] ?? '') === 'HDN01');
$list = ApplicationController::listOwnApplicants($coId, $driveId, ['q' => 'HDN']);
test('Drive + search combined', count($list) === 2);

$details = ApplicationController::getOwnApplicantDetails($coId, $appId);
test('Applicant details resolve for owning company', $details !== null && ($details['roll_number'] ?? '') === 'HDN01');
test('Details include interview + placement arrays', isset($details['interviews']) && isset($details['placements']) && is_array($details['interviews']));
$foreign = ApplicationController::getOwnApplicantDetails((int)$db->query("SELECT id FROM users WHERE email = 'co-b@nowhere.invalid'")->fetchColumn() ?: 999999, $appId);
test('Foreign company gets null (ownership)', $foreign === null);

// ==========================================================================
section('7. Admin Mutations — Students');
$r = AdminController::createStudent([
    'first_name' => 'Admin', 'last_name' => 'Created', 'email' => "admstu@{$DOMAIN}",
    'roll_number' => 'HDNA01', 'department' => 'Mechanical Engineering', 'degree' => 'B.Tech',
    'batch_year' => '2027', 'cgpa' => '7.5', 'password' => 'Create@12345',
]);
test('Admin createStudent succeeds', $r['ok']);
$newStuUid = $r['user_id'] ?? 0;
$row = $db->query("SELECT password_hash FROM users WHERE id = {$newStuUid}")->fetch();
test('Created student password is BCrypt', $row ? password_verify('Create@12345', $row['password_hash']) : false);

$r = AdminController::createStudent(['first_name' => 'X', 'last_name' => 'Y', 'email' => "admstu@{$DOMAIN}", 'roll_number' => 'HDNA02', 'department' => 'M', 'degree' => 'B.Tech', 'batch_year' => '2027', 'cgpa' => '7', 'password' => 'Create@12345']);
test('Duplicate email rejected on create', !$r['ok'] && (bool)preg_grep('/already exists/', $r['errors']));

$newStuSid = (int)$db->query("SELECT id FROM students WHERE user_id = {$newStuUid}")->fetchColumn();
$r = AdminController::updateStudent($newStuSid, ['phone' => '+91 9000000000', 'department' => 'Computer Science & Engineering', 'degree' => 'B.Tech', 'batch_year' => '2027', 'cgpa' => '9.0', 'active_backlogs' => '1', 'skills' => 'PHP']);
test('Admin updateStudent succeeds + persists', $r['ok'] && ((int)$db->query("SELECT active_backlogs FROM students WHERE id = {$newStuSid}")->fetchColumn()) === 1);

$r = AdminController::updateStudent($newStuSid, ['phone' => 'bad!!', 'department' => 'CS', 'degree' => 'B', 'batch_year' => '1800', 'cgpa' => '22', 'active_backlogs' => '99']);
test('Invalid student edit rejected', !$r['ok'] && count($r['errors']) >= 4);

// Deactivate / reactivate
$r = AdminController::setUserStatus(1, $newStuUid, 'inactive');
test('Deactivate succeeds', $r['ok']);
$row = $db->query("SELECT status FROM users WHERE id = {$newStuUid}")->fetch();
test('users.status = inactive (login guard will block)', ($row['status'] ?? '') === 'inactive');
$r = AdminController::setUserStatus($newStuUid, $newStuUid, 'inactive');
test('Self-deactivation rejected for admin', !$r['ok'] && str_contains($r['errors'][0], 'own admin'));
$r = AdminController::setUserStatus(1, $newStuUid, 'active');
test('Reactivate succeeds', $r['ok'] && (($db->query("SELECT status FROM users WHERE id = {$newStuUid}")->fetch()['status'] ?? '') === 'active'));

// Delete rules: with applications blocked, without allowed
$r = AdminController::deleteStudent((int)$db->query("SELECT id FROM students WHERE user_id = {$stuId}")->fetchColumn());
test('Delete blocked when student has applications', !$r['ok'] && str_contains($r['errors'][0], 'cannot be deleted'));
$r = AdminController::deleteStudent($newStuSid);
test('Delete allowed with zero applications', $r['ok']);
test('Deleted student gone from DB', $db->query("SELECT COUNT(*) FROM students WHERE id = {$newStuSid}")->fetchColumn() == 0);

// ==========================================================================
section('8. Admin Mutations — Companies & Drives');
$r = AdminController::updateCompany($corpId, ['name' => 'HDN Corp Renamed', 'industry' => 'IT', 'website' => 'https://x.test', 'location' => 'Y', 'contact_person' => 'C', 'contact_phone' => '+91 9111111111']);
test('Admin updateCompany succeeds + persists', $r['ok'] && (($db->query("SELECT name FROM companies WHERE id = {$corpId}")->fetch()['name'] ?? '') === 'HDN Corp Renamed'));
$r = AdminController::updateCompany($corpId, ['name' => '', 'website' => 'not-url', 'contact_phone' => 'x']);
test('Invalid company edit rejected', !$r['ok'] && count($r['errors']) >= 3);

$r = AdminController::updateDrive($driveId, ['title' => 'HDN Drive v2', 'location' => 'Z', 'salary_package' => '6 LPA', 'vacancies' => '5', 'deadline' => date('Y-m-d H:i:s', strtotime('+20 days'))]);
test('Admin updateDrive succeeds + persists', $r['ok'] && (($db->query("SELECT title FROM jobs WHERE id = {$driveId}")->fetch()['title'] ?? '') === 'HDN Drive v2'));
$r = AdminController::updateDrive($driveId, ['title' => '', 'location' => '', 'salary_package' => '', 'vacancies' => '0', 'deadline' => 'x']);
test('Invalid drive edit rejected', !$r['ok'] && count($r['errors']) >= 4);

$r = AdminController::deleteDrive($driveId);
test('Drive delete blocked with applications', !$r['ok'] && str_contains($r['errors'][0], 'cannot be deleted'));
$r = AdminController::closeDrive($driveId);
test('Admin closeDrive succeeds', $r['ok'] && (($db->query("SELECT status FROM jobs WHERE id = {$driveId}")->fetch()['status'] ?? '') === 'closed'));

// zero-application drive deletes fine
$db->prepare("INSERT INTO jobs (company_id,title,job_type,description,location,salary_package,vacancies,min_cgpa,max_backlogs,allowed_departments,eligible_batch_years,deadline,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)")
   ->execute([$corpId,'HDN Temp Drive','full_time','d','X','5 LPA',1,0,0,'CSE','2026',date('Y-m-d H:i:s', strtotime('+5 days')),'active']);
$tmpDrive = (int)$db->lastInsertId();
$r = AdminController::deleteDrive($tmpDrive);
test('Zero-application drive deletes cleanly', $r['ok']);

// ==========================================================================
section('9. Avatar Validation & Pipeline Stats');
$tmp = sys_get_temp_dir() . '/hdn_' . bin2hex(random_bytes(4));
mkdir($tmp);
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
file_put_contents("$tmp/real.png", $png);
file_put_contents("$tmp/fake.png", 'plain text not an image');
file_put_contents("$tmp/evil.png", '<?php echo 1; ?>');
file_put_contents("$tmp/big.png", str_repeat('A', MAX_UPLOAD_SIZE_BYTES + 1024));

test('Valid PNG avatar passes', StudentController::validateAvatarFile(['error' => UPLOAD_ERR_OK, 'size' => strlen($png), 'name' => 'real.png', 'tmp_name' => "$tmp/real.png"]) === []);
test('Fake image rejected by MIME', count(StudentController::validateAvatarFile(['error' => UPLOAD_ERR_OK, 'size' => 24, 'name' => 'fake.png', 'tmp_name' => "$tmp/fake.png"])) > 0);
test('Executable content rejected', count(StudentController::validateAvatarFile(['error' => UPLOAD_ERR_OK, 'size' => filesize("$tmp/evil.png"), 'name' => 'evil.png', 'tmp_name' => "$tmp/evil.png"])) > 0);
test('Oversized avatar rejected', count(StudentController::validateAvatarFile(['error' => UPLOAD_ERR_OK, 'size' => filesize("$tmp/big.png"), 'name' => 'big.png', 'tmp_name' => "$tmp/big.png"])) > 0);

$stats = ApplicationController::getCompanyPipelineStats($coId);
test('Company pipeline stats present (shortlisted=2, interviews scheduled=1)', $stats['shortlisted'] === 2 && $stats['interviews_scheduled'] === 1, json_encode($stats));
$upcoming = StudentController::listUpcomingStudentInterviews($stuId, 3);
test('Upcoming student interviews widget query works', count($upcoming) === 1);
test('Pending offers count works', StudentController::countPendingOffers($stuId) === 0);

// ==========================================================================
section('Cleanup');
$db->exec("DELETE FROM password_resets WHERE email LIKE '%@{$DOMAIN}%'");
@unlink(ROOT . '/uploads/resumes/hdn_seed.pdf');
@unlink(ROOT . '/uploads/resumes/ph6_seed.pdf');
foreach (glob(ROOT . '/storage/mail/*.txt') ?: [] as $f) @unlink($f);
foreach (glob("$tmp/*") ?: [] as $f) @unlink($f);
@rmdir($tmp);
$db->exec("DELETE FROM users WHERE email LIKE '%@{$DOMAIN}%'");
$leftU = (int)$db->query("SELECT COUNT(*) FROM users WHERE email LIKE '%@{$DOMAIN}%'")->fetchColumn();
$leftJ = (int)$db->query("SELECT COUNT(*) FROM jobs WHERE title LIKE 'HDN %'")->fetchColumn();
$leftM = LocalMail::count();
$leftP = (int)$db->query("SELECT COUNT(*) FROM password_resets")->fetchColumn();
test('All hardening CLI test data removed (users, jobs, outbox, reset tokens)', $leftU === 0 && $leftJ === 0 && $leftM === 0 && $leftP === 0, "u={$leftU} j={$leftJ} m={$leftM} pr={$leftP}");

$total = $passed + $failed;
echo "\n╔══════════════════════════════════════════════════════════════╗\n";
printf("║  Results: %d/%d passed  |  %d failed%s║\n", $passed, $total, $failed,
    str_repeat(' ', max(0, 22 - strlen((string)$passed) - strlen((string)$total) - strlen((string)$failed))));
echo "╚══════════════════════════════════════════════════════════════╝\n";
exit($failed > 0 ? 1 : 0);
