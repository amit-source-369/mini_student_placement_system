<?php
/**
 * CampusHire — Phase 6 CLI Test Suite
 * PlacementController (offer lifecycle + Decision 2 freeze) and
 * AdminController (approval queue, message inbox, report queries).
 *
 * Usage: D:\xampp\php\php.exe scratch/test_phase6.php
 */

define('ROOT', dirname(__DIR__));
require_once ROOT . '/config/config.php';
require_once ROOT . '/config/database.php';
require_once ROOT . '/config/helpers.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/controllers/StudentController.php';
require_once ROOT . '/controllers/ApplicationController.php';
require_once ROOT . '/controllers/PlacementController.php';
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
echo "║  CampusHire — Phase 6 Freeze, Admin Console & Reports Suite  ║\n";
echo "╚══════════════════════════════════════════════════════════════╝\n";

$db = get_db();
$DOMAIN = 'ph6-cli-test.dev';
$db->exec("DELETE FROM users WHERE email LIKE '%@{$DOMAIN}%'");
$roles = $db->query('SELECT name, id FROM roles')->fetchAll(PDO::FETCH_KEY_PAIR);

function seed_user(PDO $db, int $roleId, string $email): int {
    $db->prepare('INSERT INTO users (role_id, email, password_hash, status) VALUES (?,?,?,?)')
       ->execute([$roleId, $email, password_hash('Test@12345', PASSWORD_BCRYPT), 'active']);
    return (int)$db->lastInsertId();
}

// Companies: A approved (offers), B approved (foreign), P pending
$coA = seed_user($db, (int)$roles['company'], "co-a@{$DOMAIN}");
$db->prepare("INSERT INTO companies (user_id, name, approval_status) VALUES (?,?,'approved')")->execute([$coA, 'PH6 Corp A']);
$coAId = (int)$db->lastInsertId();
$coB = seed_user($db, (int)$roles['company'], "co-b@{$DOMAIN}");
$db->prepare("INSERT INTO companies (user_id, name, approval_status) VALUES (?,?,'approved')")->execute([$coB, 'PH6 Corp B']);
$coBId = (int)$db->lastInsertId();
$coP = seed_user($db, (int)$roles['company'], "co-p@{$DOMAIN}");
$db->prepare("INSERT INTO companies (user_id, name, approval_status) VALUES (?,?,'pending')")->execute([$coP, 'PH6 Pending Corp']);
$coPId = (int)$db->lastInsertId();

// Drive on Corp A
$db->prepare("INSERT INTO jobs (company_id,title,job_type,description,location,salary_package,vacancies,min_cgpa,max_backlogs,allowed_departments,eligible_batch_years,deadline,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)")
   ->execute([$coAId,'PH6 Drive','full_time','d','X','5 LPA',2,0,0,'Computer Science & Engineering','2026',date('Y-m-d H:i:s', strtotime('+10 days')),'active']);
$driveId = (int)$db->lastInsertId();

// Students: S1 (applicant, gets offer), S2 (foreign student)
$seedResumeFile = ROOT . '/uploads/resumes/ph6_seed.pdf';
file_put_contents($seedResumeFile, '%PDF-1.4 phase6 cli seed resume');
function seed_student6(PDO $db, int $roleId, string $email, string $roll): array {
    $uid = seed_user($db, $roleId, $email);
    $db->prepare("INSERT INTO students (user_id, roll_number, first_name, last_name, department, degree, batch_year, cgpa, resume_path, profile_complete_pct) VALUES (?,?,?,?,?,?,?,?,?,?)")
       ->execute([$uid, $roll, 'S', substr($roll, -3), 'Computer Science & Engineering', 'B.Tech', 2026, 8.0, 'uploads/resumes/ph6_seed.pdf', 80]);
    return ['user_id' => $uid, 'student_id' => (int)$db->lastInsertId()];
}
$s1 = seed_student6($db, (int)$roles['student'], "s1@{$DOMAIN}", 'PH6S1');
$s2 = seed_student6($db, (int)$roles['student'], "s2@{$DOMAIN}", 'PH6S2');

// S1 applies to the drive
$r = ApplicationController::apply($s1['user_id'], $driveId);
test('Setup: S1 application created', $r['ok'], json_encode($r['errors']));
$appRow = $db->prepare('SELECT id FROM applications WHERE job_id = ? AND student_id = ?');
$appRow->execute([$driveId, $s1['student_id']]);
$appId = (int)$appRow->fetch()['id'];

// ==========================================================================
section('1. Offer Lifecycle Guards');
$r = PlacementController::createOffer($coB, $appId, ['package_offered' => '5 LPA', 'designation' => 'SWE', 'selection_date' => '+1 day']);
test('Cross-company offer creation rejected (ownership)', !$r['ok'] && str_contains($r['errors'][0], 'not found'));

$r = PlacementController::createOffer($coA, $appId, ['package_offered' => 'INR 9 LPA', 'designation' => 'Engineer I', 'selection_date' => date('Y-m-d', strtotime('+2 days'))]);
test('Offer creation blocked for in_progress applicant (must shortlist/select first)', !$r['ok'] && str_contains($r['errors'][0], 'shortlisted or selected'));

// Shortlist → mark selected → offer
ApplicationController::shortlist($coA, $appId);

// Input validation happens once the applicant is eligible for an offer
$r = PlacementController::createOffer($coA, $appId, ['package_offered' => '', 'designation' => '', 'selection_date' => '']);
test('Invalid offer input rejected (3 errors)', !$r['ok'] && count($r['errors']) === 3);
$r = PlacementController::markSelected($coB, $appId);
test('Cross-company markSelected rejected (ownership)', !$r['ok']);

$r = PlacementController::markSelected($coA, $appId);
test('Mark selected succeeds (shortlisted → selected)', $r['ok']);
$st = $db->query("SELECT status, current_stage FROM applications WHERE id = {$appId}")->fetch();
test('Application now selected + stage selected', ($st['status'] ?? '') === 'selected' && ($st['current_stage'] ?? '') === 'selected');

// Freeze must NOT be triggered by selection
$fz = (int)$db->query("SELECT is_application_frozen FROM students WHERE id = {$s1['student_id']}")->fetchColumn();
test('Decision 2: selection does NOT freeze student', $fz === 0);

// Duplicate offer guard: create first offer
$r = PlacementController::createOffer($coA, $appId, ['package_offered' => 'INR 9 LPA', 'designation' => 'Engineer I', 'selection_date' => date('Y-m-d', strtotime('+2 days'))]);
test('Offer created for selected applicant', $r['ok']);
$placementId = $r['placement_id'];

$r = PlacementController::createOffer($coA, $appId, ['package_offered' => 'INR 9 LPA', 'designation' => 'Engineer I', 'selection_date' => date('Y-m-d')]);
test('Duplicate offer on same application rejected', !$r['ok'] && str_contains($r['errors'][0], 'already exists'));

$row = $db->query("SELECT * FROM placements WHERE id = {$placementId}")->fetch();
test('Offer persisted (offered, package/designation/date)', ($row['status'] ?? '') === 'offered' && ($row['package_offered'] ?? '') === 'INR 9 LPA');
$fz = (int)$db->query("SELECT is_application_frozen FROM students WHERE id = {$s1['student_id']}")->fetchColumn();
test('Decision 2: offer creation does NOT freeze student', $fz === 0);

// Listing isolation
test('Company A lists own placement', count(PlacementController::listOwnCompanyPlacements($coA)) === 1);
test('Company B lists zero placements', count(PlacementController::listOwnCompanyPlacements($coB)) === 0);
test('Student S1 lists own offer', count(PlacementController::listOwnStudentPlacements($s1['user_id'])) === 1);
test('Student S2 lists zero offers', count(PlacementController::listOwnStudentPlacements($s2['user_id'])) === 0);

// ==========================================================================
section('2. Student Respond — Ownership & Freeze Trigger');
$r = PlacementController::respond($s2['user_id'], $placementId, 'accept');
test('Foreign student cannot respond to S1 offer (ownership)', !$r['ok'] && str_contains($r['errors'][0], 'not found'));

$r = PlacementController::respond($s1['user_id'], $placementId, 'nonsense');
test('Invalid response action rejected', !$r['ok']);

$r = PlacementController::respond($s1['user_id'], $placementId, 'decline');
test('S1 declines offer', $r['ok']);
$row = $db->query("SELECT status FROM placements WHERE id = {$placementId}")->fetch();
test('Offer status = declined', ($row['status'] ?? '') === 'declined');
$fz = (int)$db->query("SELECT is_application_frozen FROM students WHERE id = {$s1['student_id']}")->fetchColumn();
test('Decision 2: declined offer does NOT freeze student', $fz === 0);

$r = PlacementController::respond($s1['user_id'], $placementId, 'accept');
test('Response on already-declined offer rejected', !$r['ok'] && str_contains($r['errors'][0], 'already'));

// New offer → accept → freeze
$r = PlacementController::createOffer($coA, $appId, ['package_offered' => 'INR 10 LPA', 'designation' => 'Engineer II', 'selection_date' => date('Y-m-d')]);
test('Re-offer after decline allowed (no open offer)', $r['ok']);
$placementId2 = $r['placement_id'];

$r = PlacementController::respond($s1['user_id'], $placementId2, 'accept');
test('S1 accepts offer', $r['ok']);
$row = $db->query("SELECT status, accepted_at FROM placements WHERE id = {$placementId2}")->fetch();
test('Offer accepted with accepted_at timestamp', ($row['status'] ?? '') === 'accepted' && !empty($row['accepted_at']));
$fz = (int)$db->query("SELECT is_application_frozen FROM students WHERE id = {$s1['student_id']}")->fetchColumn();
test('FREEZE TRIGGERED: is_application_frozen = 1 ONLY after acceptance', $fz === 1);

// Frozen student blocked from new applications; history remains visible
$r = ApplicationController::apply($s1['user_id'], $driveId);
test('Frozen student cannot create new application', !$r['ok'] && str_contains($r['errors'][0], 'frozen'));
test('Application history still visible', count(ApplicationController::listOwnApplications($s1['user_id'])) >= 1);

// ==========================================================================
section('3. Admin Console — Approval Queue');
$r = AdminController::setCompanyApproval(1, 999999, 'approved');
test('Unknown company rejected', !$r['ok']);

$r = AdminController::setCompanyApproval(1, $coPId, 'bogus');
test('Invalid approval status rejected', !$r['ok']);

$r = AdminController::setCompanyApproval(1, $coPId, 'approved');
test('Pending company approved', $r['ok']);
$row = $db->query("SELECT approval_status, approved_by FROM companies WHERE id = {$coPId}")->fetch();
test('approval_status = approved with approved_by admin', ($row['approval_status'] ?? '') === 'approved' && (int)$row['approved_by'] === 1);

$r = AdminController::setCompanyApproval(1, $coPId, 'rejected');
test('Approved company can be revoked to rejected', $r['ok']);
$row = $db->query("SELECT approval_status FROM companies WHERE id = {$coPId}")->fetch();
test('approval_status = rejected', ($row['approval_status'] ?? '') === 'rejected');
test('Rejected company fails is_company_approved (Phase 3 guard)', !is_company_approved($coPId));

$r = AdminController::setCompanyApproval(1, $coPId, 'approved');
test('Rejected company can be re-approved', $r['ok']);

$r = AdminController::setCompanyApproval(1, $coPId, 'approved');
test('Double-approve rejected (idempotence guard)', !$r['ok'] && str_contains($r['errors'][0], 'already'));

// ==========================================================================
section('4. Admin Console — Messages & Reports');
$db->prepare("INSERT INTO contact_messages (name, email, subject, message) VALUES (?, ?, ?, ?)")
   ->execute(['Dbg Person', "dbg@{$DOMAIN}", 'PH6 CLI inquiry', 'A message for the admin inbox test.']);
$msgId = (int)$db->lastInsertId();

$r = AdminController::setMessageStatus($msgId, 'read');
test('Mark message read', $r['ok']);
$row = $db->query("SELECT status FROM contact_messages WHERE id = {$msgId}")->fetch();
test('Message status = read', ($row['status'] ?? '') === 'read');

$r = AdminController::setMessageStatus($msgId, 'replied');
test('Mark message replied', $r['ok']);

$r = AdminController::setMessageStatus($msgId, 'bogus');
test('Invalid message status rejected', !$r['ok']);

// Report queries return real aggregates
$byDept = AdminController::reportByDepartment();
$cseRow = null;
foreach ($byDept as $d) if ($d['department'] === 'Computer Science & Engineering') $cseRow = $d;
test('reportByDepartment includes CSE with placed=1', $cseRow !== null && (int)$cseRow['placed'] >= 1);

$byBatch = AdminController::reportByBatch();
test('reportByBatch includes batch 2026', (bool)array_filter($byBatch, fn($b) => (int)$b['batch_year'] === 2026));

$byCompany = AdminController::reportByCompany();
$cA = null;
foreach ($byCompany as $c) if ($c['company_name'] === 'PH6 Corp A') $cA = $c;
test('reportByCompany includes Corp A with 1 accepted placement', $cA !== null && (int)$cA['placements_accepted'] === 1);

$overall = AdminController::reportPlacedUnplaced();
test('reportPlacedUnplaced counts placed=1', (int)$overall['placed'] === 1, json_encode($overall));

$stats = AdminController::getStats();
test('getStats placements_accepted >= 1', $stats['placements_accepted'] >= 1);

// ==========================================================================
section('Cleanup');
@unlink($seedResumeFile);
$db->exec("DELETE FROM users WHERE email LIKE '%@{$DOMAIN}%'");
$db->exec("DELETE FROM contact_messages WHERE email LIKE '%@{$DOMAIN}%'");
$leftU = (int)$db->query("SELECT COUNT(*) FROM users WHERE email LIKE '%@{$DOMAIN}%'")->fetchColumn();
$leftM = (int)$db->query("SELECT COUNT(*) FROM contact_messages WHERE email LIKE '%@{$DOMAIN}%'")->fetchColumn();
$leftP = (int)$db->query("SELECT COUNT(*) FROM placements p JOIN companies c ON c.id = p.company_id WHERE c.name LIKE 'PH6 %'")->fetchColumn();
test('All CLI test data removed (cascade)', $leftU === 0 && $leftM === 0 && $leftP === 0);

$total = $passed + $failed;
echo "\n╔══════════════════════════════════════════════════════════════╗\n";
printf("║  Results: %d/%d passed  |  %d failed%s║\n", $passed, $total, $failed,
    str_repeat(' ', max(0, 22 - strlen((string)$passed) - strlen((string)$total) - strlen((string)$failed))));
echo "╚══════════════════════════════════════════════════════════════╝\n";
exit($failed > 0 ? 1 : 0);
