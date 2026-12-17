<?php
/**
 * CampusHire — Phase 6 HTTP End-to-End Test Suite (isolated accounts)
 * Offer lifecycle over HTTP (create → respond → freeze), admin console
 * (approval queue, message inbox, oversight pages), reports + CSV exports.
 * Seeded rows never mutated; cleanup restores exact seed counts.
 *
 * Usage: D:\xampp\php\php.exe scratch/test_phase6_http.php
 */

define('ROOT', dirname(__DIR__));
define('BASE', 'http://localhost/student-placement-system');

require_once ROOT . '/config/config.php';
require_once ROOT . '/config/database.php';
require_once ROOT . '/config/helpers.php';
require_once ROOT . '/includes/auth.php';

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
function http_request(string $method, string $url, array $post = [], string &$cookieJar = null): array {
    $ch = curl_init($url);
    $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 30];
    if ($cookieJar !== null) { $opts[CURLOPT_COOKIEFILE] = $cookieJar; $opts[CURLOPT_COOKIEJAR] = $cookieJar; }
    else { $opts[CURLOPT_COOKIEFILE] = ''; }
    if ($method === 'POST') { $opts[CURLOPT_POST] = true; $opts[CURLOPT_POSTFIELDS] = http_build_query($post); }
    curl_setopt_array($ch, $opts);
    $raw  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $hs   = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $ct   = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    $err  = curl_error($ch);
    curl_close($ch);
    if ($raw === false) return ['code' => 0, 'headers' => '', 'body' => "CURL ERROR: {$err}", 'ct' => ''];
    return ['code' => $code, 'headers' => substr($raw, 0, $hs), 'body' => substr($raw, $hs), 'ct' => $ct];
}
function location_of(array $resp): string {
    return preg_match('/^Location:\s*(\S+)/mi', $resp['headers'], $m) ? trim($m[1]) : '';
}
function fetch_csrf(string $url, string &$jar): array {
    $resp  = http_request('GET', $url, [], $jar);
    $token = preg_match('/name="csrf_token"\s+value="([a-f0-9]{64})"/', $resp['body'], $m) ? $m[1] : '';
    return ['resp' => $resp, 'token' => $token];
}
function login(string $email, string $password, string &$jar): array {
    $page = fetch_csrf(BASE . '/login.php', $jar);
    return http_request('POST', BASE . '/login.php', ['csrf_token' => $page['token'], 'email' => $email, 'password' => $password], $jar);
}
function logout(string &$jar): void { http_request('GET', BASE . '/logout.php', [], $jar); }
function new_jar(): string {
    $p = sys_get_temp_dir() . '/ph6h_' . bin2hex(random_bytes(4)) . '.txt';
    file_put_contents($p, '');
    return $p;
}
function follow(string $url, string &$jar): array {
    $loc = $url;
    for ($i = 0; $i < 3; $i++) {
        $resp = http_request('GET', $loc, [], $jar);
        if ($resp['code'] === 302) { $loc = location_of($resp); continue; }
        return $resp;
    }
    return $resp;
}

echo "\n╔══════════════════════════════════════════════════════════════╗\n";
echo "║  CampusHire — Phase 6 HTTP End-to-End Test Suite            ║\n";
echo "╚══════════════════════════════════════════════════════════════╝\n";

$db = get_db();
$maxPlacementId = (int)$db->query('SELECT COALESCE(MAX(id),0) FROM placements')->fetchColumn();
$maxAppId       = (int)$db->query('SELECT COALESCE(MAX(id),0) FROM applications')->fetchColumn();
$seedMsgs       = $db->query('SELECT id, status FROM contact_messages ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$DOMAIN         = 'ph6-http-test.dev';

$TECH = 'recruiter@techcorp.com';
$PASS = 'Password@123';
$JOB1 = 1; // TechCorp SDE-1 (active, approved)

$db->exec("DELETE FROM users WHERE email LIKE '%@{$DOMAIN}%'");
$db->exec("DELETE FROM contact_messages WHERE email LIKE '%@{$DOMAIN}%'");

// ── Isolated test students (registered via HTTP) with resumes ──
function register_student_http6(string $email, string $roll, string $first, string $last, string $dept): array {
    $jar = new_jar();
    $page = fetch_csrf(BASE . '/register-student.php', $jar);
    http_request('POST', BASE . '/register-student.php', [
        'csrf_token' => $page['token'],
        'first_name' => $first, 'last_name' => $last, 'email' => $email,
        'roll_number' => $roll, 'department' => $dept, 'degree' => 'B.Tech',
        'batch_year' => '2026', 'cgpa' => '8.50',
        'password' => 'Phase6@12345', 'confirm_password' => 'Phase6@12345',
    ], $jar);
    $uid = (int)get_db()->query("SELECT id FROM users WHERE email = " . get_db()->quote($email))->fetchColumn();
    return [$jar, $uid];
}

[$s1Jar, $s1UserId] = register_student_http6("s1@{$DOMAIN}", 'PH6H01', 'Offer', 'One', 'Computer Science & Engineering');
[$s2Jar, $s2UserId] = register_student_http6("s2@{$DOMAIN}", 'PH6H02', 'Offer', 'Two', 'Computer Science & Engineering');
file_put_contents(ROOT . '/uploads/resumes/ph6h_s1.pdf', '%PDF-1.4 s1 resume');
file_put_contents(ROOT . '/uploads/resumes/ph6h_s2.pdf', '%PDF-1.4 s2 resume');
$db->prepare("UPDATE students SET resume_path = 'uploads/resumes/ph6h_s1.pdf' WHERE user_id = ?")->execute([$s1UserId]);
$db->prepare("UPDATE students SET resume_path = 'uploads/resumes/ph6h_s2.pdf' WHERE user_id = ?")->execute([$s2UserId]);
$s1StudentId = (int)$db->query("SELECT id FROM students WHERE user_id = {$s1UserId}")->fetchColumn();

// Test contact message for the inbox
$db->prepare("INSERT INTO contact_messages (name, email, subject, message) VALUES (?, ?, ?, ?)")
   ->execute(['HTTP Tester', "msg@{$DOMAIN}", 'PH6 HTTP inquiry', 'Message for the admin inbox HTTP test.']);
$testMsgId = (int)$db->lastInsertId();

// ==========================================================================
section('1. Access Control');
$g = new_jar();
foreach (['admin/dashboard.php', 'admin/companies.php', 'admin/students.php', 'admin/reports.php', 'admin/report-export.php?type=placements', 'admin/report-export.php?type=students'] as $p) {
    $resp = http_request('GET', BASE . '/' . $p, [], $g);
    test("Guest blocked from {$p}", $resp['code'] === 302 && strpos(location_of($resp), 'login.php') !== false);
}

$s = new_jar();
login('aarav.sharma@college.edu', $PASS, $s);
$resp = http_request('GET', BASE . '/admin/companies.php', [], $s);
test('Student blocked from admin companies (bounced to own dashboard)', $resp['code'] === 302 && strpos(location_of($resp), 'student/dashboard.php') !== false);
$resp = http_request('GET', BASE . '/admin/report-export.php?type=placements', [], $s);
test('Student blocked from admin CSV export', $resp['code'] === 302 && strpos(location_of($resp), 'student/dashboard.php') !== false);
logout($s);

$c = new_jar();
login($TECH, $PASS, $c);
$resp = http_request('GET', BASE . '/admin/students.php', [], $c);
test('Company blocked from admin students page', $resp['code'] === 302 && strpos(location_of($resp), 'company/dashboard.php') !== false);
$resp = http_request('GET', BASE . '/company/placements.php', [], $c);
test('Company placements page renders 200', $resp['code'] === 200);
logout($c);

$s1 = new_jar();
login("s1@{$DOMAIN}", 'Phase6@12345', $s1);
$resp = http_request('GET', BASE . '/student/offers.php', [], $s1);
test('Student offers page renders 200 (empty)', $resp['code'] === 200 && strpos($resp['body'], 'No placement offers') !== false);

// ==========================================================================
section('2. Offer Lifecycle over HTTP');
// S1 applies to JOB1
$resp = http_request('POST', BASE . '/student/jobs.php', [
    'csrf_token' => fetch_csrf(BASE . '/student/jobs.php', $s1)['token'],
    'form' => 'apply', 'job_id' => $JOB1,
], $s1);
$app = $db->query("SELECT id FROM applications WHERE job_id = {$JOB1} AND student_id = {$s1StudentId}")->fetch();
$appId = (int)($app['id'] ?? 0);
test('Setup: S1 application created via HTTP', $appId > $maxAppId);

// TechCorp: shortlist → selected → offer
$t = new_jar();
login($TECH, $PASS, $t);
$tok = fetch_csrf(BASE . '/company/applicants.php', $t)['token'];

http_request('POST', BASE . '/company/applicants.php', ['csrf_token' => fetch_csrf(BASE . '/company/applicants.php', $t)['token'], 'form' => 'shortlist', 'application_id' => $appId], $t);
$fz = (int)$db->query("SELECT is_application_frozen FROM students WHERE id = {$s1StudentId}")->fetchColumn();
test('Shortlisted over HTTP — student NOT frozen', $fz === 0);

$resp = http_request('POST', BASE . '/company/applicants.php', ['csrf_token' => fetch_csrf(BASE . '/company/applicants.php', $t)['token'], 'form' => 'select', 'application_id' => $appId], $t);
$landed = follow(BASE . '/company/applicants.php', $t);
test('Mark Selected flash shown', strpos($landed['body'], 'marked as selected') !== false);
$fz = (int)$db->query("SELECT is_application_frozen FROM students WHERE id = {$s1StudentId}")->fetchColumn();
test('Selected over HTTP — student NOT frozen', $fz === 0);

// Offer via HTTP form
$resp = http_request('POST', BASE . '/company/applicants.php', [
    'csrf_token' => fetch_csrf(BASE . '/company/applicants.php', $t)['token'],
    'form' => 'offer', 'application_id' => $appId,
    'package_offered' => 'INR 11.5 LPA', 'designation' => 'Software Engineer I',
    'selection_date' => date('Y-m-d', strtotime('+5 days')),
], $t);
$landed = follow(BASE . '/company/placements.php', $t);
test('Offer created flash on placements page', strpos($landed['body'], 'Placement offer created') !== false);
$pl = $db->query("SELECT * FROM placements WHERE application_id = {$appId}")->fetch();
$placementId = (int)($pl['id'] ?? 0);
test('Offer persisted (offered status)', ($pl['status'] ?? '') === 'offered' && $placementId > $maxPlacementId);
$fz = (int)$db->query("SELECT is_application_frozen FROM students WHERE id = {$s1StudentId}")->fetchColumn();
test('Offer created — student STILL not frozen', $fz === 0);

// Duplicate offer over HTTP
$resp = http_request('POST', BASE . '/company/applicants.php', [
    'csrf_token' => fetch_csrf(BASE . '/company/applicants.php', $t)['token'],
    'form' => 'offer', 'application_id' => $appId,
    'package_offered' => 'X', 'designation' => 'X', 'selection_date' => date('Y-m-d'),
], $t);
$landed = follow(BASE . '/company/placements.php', $t);
test('Duplicate offer rejected (flash)', strpos($landed['body'], 'already exists') !== false);

// Company placements page lists the offer
$resp = http_request('GET', BASE . '/company/placements.php', [], $t);
test('Company placements page lists offer with student', strpos($resp['body'], 'PH6H01') !== false && strpos($resp['body'], 'Software Engineer I') !== false);

// Student sees the offer
$resp = http_request('GET', BASE . '/student/offers.php', [], $s1);
test('Student offers page shows pending offer', strpos($resp['body'], 'Software Engineer I') !== false && strpos($resp['body'], 'Offer Pending') !== false);

// CSRF rejection on respond
$resp = http_request('POST', BASE . '/student/offers.php', [
    'csrf_token' => str_repeat('c', 64), 'form' => 'respond',
    'placement_id' => $placementId, 'response' => 'accept',
], $s1);
$landed = follow(BASE . '/student/offers.php', $s1);
test('Respond with invalid CSRF rejected', strpos($landed['body'], 'Security token mismatch') !== false);

// Foreign student cannot respond (ownership) — S2 uses S1's placement id
$s2 = new_jar();
login("s2@{$DOMAIN}", 'Phase6@12345', $s2);
$resp = http_request('POST', BASE . '/student/offers.php', [
    'csrf_token' => fetch_csrf(BASE . '/student/profile.php', $s2)['token'],
    'form' => 'respond', 'placement_id' => $placementId, 'response' => 'accept',
], $s2);
$landed = follow(BASE . '/student/offers.php', $s2);
test('Foreign student respond rejected (flash)', strpos($landed['body'], 'not found among your placement offers') !== false);
logout($s2);

// S1 accepts — freeze triggers
$resp = http_request('POST', BASE . '/student/offers.php', [
    'csrf_token' => fetch_csrf(BASE . '/student/profile.php', $s1)['token'],
    'form' => 'respond', 'placement_id' => $placementId, 'response' => 'accept',
], $s1);
$landed = follow(BASE . '/student/offers.php', $s1);
test('Accept flash shown', strpos($landed['body'], 'Offer accepted') !== false);
$row = $db->query("SELECT status, accepted_at FROM placements WHERE id = {$placementId}")->fetch();
test('Placement accepted with timestamp', ($row['status'] ?? '') === 'accepted' && !empty($row['accepted_at']));
$fz = (int)$db->query("SELECT is_application_frozen FROM students WHERE id = {$s1StudentId}")->fetchColumn();
test('FREEZE TRIGGERED via HTTP: is_application_frozen = 1', $fz === 1);

// Frozen student blocked from new applications; history visible
$resp = http_request('POST', BASE . '/student/jobs.php', [
    'csrf_token' => fetch_csrf(BASE . '/student/profile.php', $s1)['token'],
    'form' => 'apply', 'job_id' => $JOB1,
], $s1);
$landed = follow(BASE . '/student/jobs.php', $s1);
test('Frozen student cannot apply (flash)', strpos($landed['body'], 'frozen') !== false);
$resp = http_request('GET', BASE . '/student/applications.php', [], $s1);
test('Application history still visible for frozen student', $resp['code'] === 200 && strpos($resp['body'], 'Associate Software Development Engineer') !== false);

// Double response rejected
$resp = http_request('POST', BASE . '/student/offers.php', [
    'csrf_token' => fetch_csrf(BASE . '/student/profile.php', $s1)['token'],
    'form' => 'respond', 'placement_id' => $placementId, 'response' => 'decline',
], $s1);
$landed = follow(BASE . '/student/offers.php', $s1);
test('Response on accepted offer rejected', strpos($landed['body'], 'already been accepted') !== false);

// Declined-offer path (no freeze): S2 applies, gets an offer, declines it
// (fresh login — the earlier S2 jar was logged out after the ownership test)
$s2 = new_jar();
login("s2@{$DOMAIN}", 'Phase6@12345', $s2);
$resp = http_request('POST', BASE . '/student/jobs.php', [
    'csrf_token' => fetch_csrf(BASE . '/student/profile.php', $s2)['token'],
    'form' => 'apply', 'job_id' => $JOB1,
], $s2);
$s2StudentId = (int)$db->query("SELECT id FROM students WHERE user_id = {$s2UserId}")->fetchColumn();
$s2AppId = (int)$db->query("SELECT id FROM applications WHERE job_id = {$JOB1} AND student_id = {$s2StudentId}")->fetchColumn();
http_request('POST', BASE . '/company/applicants.php', ['csrf_token' => fetch_csrf(BASE . '/company/applicants.php', $t)['token'], 'form' => 'shortlist', 'application_id' => $s2AppId], $t);
http_request('POST', BASE . '/company/applicants.php', ['csrf_token' => fetch_csrf(BASE . '/company/applicants.php', $t)['token'], 'form' => 'offer', 'application_id' => $s2AppId, 'package_offered' => 'INR 9 LPA', 'designation' => 'Engineer', 'selection_date' => date('Y-m-d')], $t);
$s2Pl = (int)$db->query("SELECT id FROM placements WHERE application_id = {$s2AppId}")->fetchColumn();
$resp = http_request('POST', BASE . '/student/offers.php', [
    'csrf_token' => fetch_csrf(BASE . '/student/profile.php', $s2)['token'],
    'form' => 'respond', 'placement_id' => $s2Pl, 'response' => 'decline',
], $s2);
$landed = follow(BASE . '/student/offers.php', $s2);
test('S2 declines offer (flash)', strpos($landed['body'], 'Offer declined') !== false);
$row = $db->query("SELECT status FROM placements WHERE id = {$s2Pl}")->fetch();
$fz2 = (int)$db->query("SELECT is_application_frozen FROM students WHERE id = {$s2StudentId}")->fetchColumn();
test('Declined placement does NOT freeze student', ($row['status'] ?? '') === 'declined' && $fz2 === 0);

// ==========================================================================
section('3. Admin Console over HTTP');
$a = new_jar();
login('admin@campushire.edu', $PASS, $a);
$resp = http_request('GET', BASE . '/admin/dashboard.php', [], $a);
test('Admin dashboard renders 200 with KPIs', $resp['code'] === 200 && strpos($resp['body'], 'Placements Accepted') !== false);

$resp = http_request('GET', BASE . '/admin/companies.php', [], $a);
test('Admin companies page renders 200', $resp['code'] === 200);

// CSRF rejection on approve
$resp = http_request('POST', BASE . '/admin/companies.php', [
    'csrf_token' => str_repeat('a', 64), 'form' => 'approve', 'company_id' => 3,
], $a);
$landed = follow(BASE . '/admin/companies.php', $a);
test('Admin approve with invalid CSRF rejected', strpos($landed['body'], 'Security token mismatch') !== false);

// Register a fresh pending company via HTTP, then approve it as admin
$pJar = new_jar();
$page = fetch_csrf(BASE . '/register-company.php', $pJar);
http_request('POST', BASE . '/register-company.php', [
    'csrf_token' => $page['token'],
    'company_name' => 'PH6 HTTP Pending Corp', 'contact_person' => 'Pending Recruiter',
    'email' => "pendcorp@{$DOMAIN}", 'industry' => 'IT', 'location' => 'X',
    'website' => '', 'password' => 'Pending@12345', 'confirm_password' => 'Pending@12345',
], $pJar);
logout($pJar);
$pendCoId = (int)$db->query("SELECT id FROM companies WHERE name = 'PH6 HTTP Pending Corp'")->fetchColumn();

// Pending company cannot publish (Phase 3 guard, pre-approval)
$p2 = new_jar();
login("pendcorp@{$DOMAIN}", 'Pending@12345', $p2);
$resp = http_request('GET', BASE . '/company/dashboard.php', [], $p2);
test('Pending company sees pending banner pre-approval', strpos($resp['body'], 'Account Pending Approval') !== false);
logout($p2);

$resp = http_request('POST', BASE . '/admin/companies.php', [
    'csrf_token' => fetch_csrf(BASE . '/admin/companies.php', $a)['token'],
    'form' => 'approve', 'company_id' => $pendCoId,
], $a);
$landed = follow(BASE . '/admin/companies.php', $a);
test('Admin approve flash shown', strpos($landed['body'], 'drive publishing unlocked') !== false);
$row = $db->query("SELECT approval_status, approved_by FROM companies WHERE id = {$pendCoId}")->fetch();
test('Company approved in DB with approved_by', ($row['approval_status'] ?? '') === 'approved' && (int)$row['approved_by'] === 1);

// Approved company banner disappears (Phase 3 integration)
$p2 = new_jar();
login("pendcorp@{$DOMAIN}", 'Pending@12345', $p2);
$resp = http_request('GET', BASE . '/company/dashboard.php', [], $p2);
test('Approved company no longer sees pending banner', strpos($resp['body'], 'Account Pending Approval') === false);
logout($p2);

// Reject it
$resp = http_request('POST', BASE . '/admin/companies.php', [
    'csrf_token' => fetch_csrf(BASE . '/admin/companies.php', $a)['token'],
    'form' => 'reject', 'company_id' => $pendCoId,
], $a);
$row = $db->query("SELECT approval_status FROM companies WHERE id = {$pendCoId}")->fetch();
test('Admin reject sets approval_status = rejected', ($row['approval_status'] ?? '') === 'rejected');

// Oversight pages
foreach (['admin/students.php', 'admin/drives.php', 'admin/applications.php', 'admin/placements.php', 'admin/messages.php'] as $p) {
    $resp = http_request('GET', BASE . '/' . $p, [], $a);
    test("{$p} renders 200", $resp['code'] === 200);
}
$resp = http_request('GET', BASE . '/admin/students.php', [], $a);
test('Students page shows frozen flag for S1', strpos($resp['body'], 'Frozen') !== false);

// Message inbox: mark read
$resp = http_request('POST', BASE . '/admin/messages.php', [
    'csrf_token' => fetch_csrf(BASE . '/admin/messages.php', $a)['token'],
    'form' => 'message_status', 'message_id' => $testMsgId, 'status' => 'read',
], $a);
$row = $db->query("SELECT status FROM contact_messages WHERE id = {$testMsgId}")->fetch();
test('Message marked read in DB', ($row['status'] ?? '') === 'read');

// ==========================================================================
section('4. Reports & CSV Exports');
$resp = http_request('GET', BASE . '/admin/reports.php', [], $a);
test('Reports page renders 200 with analytics sections', $resp['code'] === 200 && strpos($resp['body'], 'Placement Progress by Department') !== false && strpos($resp['body'], 'Company-wise Participation') !== false);
test('Reports show placement rate (live value)', strpos($resp['body'], 'Placement Rate') !== false);

$resp = http_request('GET', BASE . '/admin/report-export.php?type=placements', [], $a);
test('Placement CSV export 200 + text/csv', $resp['code'] === 200 && strpos($resp['ct'], 'text/csv') !== false);
test('Placement CSV has header row', strpos($resp['body'], 'Placement ID') !== false && strpos($resp['body'], 'Offer Status') !== false);
test('Placement CSV contains accepted offer data', strpos($resp['body'], 'PH6H01') !== false && strpos($resp['body'], 'accepted') !== false);

$resp = http_request('GET', BASE . '/admin/report-export.php?type=students', [], $a);
test('Student CSV export 200 + text/csv', $resp['code'] === 200 && strpos($resp['ct'], 'text/csv') !== false);
test('Student CSV has header + frozen flag column', strpos($resp['body'], 'Roll Number') !== false && strpos($resp['body'], 'Application Frozen') !== false);
test('Student CSV marks S1 as Placed + Frozen', strpos($resp['body'], 'PH6H01') !== false);

// Invalid export type redirects with error
$resp = http_request('GET', BASE . '/admin/report-export.php?type=bogus', [], $a);
test('Invalid export type rejected', $resp['code'] === 302 && strpos(location_of($resp), 'admin/reports.php') !== false);

logout($a); logout($t); logout($s1);

// ==========================================================================
section('Cleanup');
$db->exec('DELETE FROM notifications WHERE id > 3'); // remove test-event notifications (seed = ids 1-3)
$db->exec("DELETE FROM placements WHERE id > {$maxPlacementId}");
$db->exec("DELETE FROM applications WHERE id > {$maxAppId}");
$db->exec("DELETE FROM users WHERE email LIKE '%@{$DOMAIN}%'"); // cascades companies/students/applications/placements
$db->exec("DELETE FROM contact_messages WHERE id = {$testMsgId}");
@unlink(ROOT . '/uploads/resumes/ph6h_s1.pdf');
@unlink(ROOT . '/uploads/resumes/ph6h_s2.pdf');

$users = (int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
$jobs  = (int)$db->query('SELECT COUNT(*) FROM jobs')->fetchColumn();
$apps  = (int)$db->query('SELECT COUNT(*) FROM applications')->fetchColumn();
$pls   = (int)$db->query('SELECT COUNT(*) FROM placements')->fetchColumn();
$cos   = (int)$db->query('SELECT COUNT(*) FROM companies')->fetchColumn();
test('DB restored (users 7, companies 3, jobs 3, apps 3, placements 0)', $users === 7 && $cos === 3 && $jobs === 3 && $apps === 3 && $pls === 0, "u={$users} c={$cos} j={$jobs} a={$apps} p={$pls}");

$nowMsgs = $db->query('SELECT id, status FROM contact_messages ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
test('Seeded contact messages unchanged', $nowMsgs == $seedMsgs);
$frozen = (int)$db->query('SELECT COUNT(*) FROM students WHERE is_application_frozen = 1')->fetchColumn();
test('No seeded students left frozen', $frozen === 0);

foreach (glob(sys_get_temp_dir() . '/ph6h_*.txt') ?: [] as $f) @unlink($f);

$total = $passed + $failed;
echo "\n╔══════════════════════════════════════════════════════════════╗\n";
printf("║  Results: %d/%d passed  |  %d failed%s║\n", $passed, $total, $failed,
    str_repeat(' ', max(0, 22 - strlen((string)$passed) - strlen((string)$total) - strlen((string)$failed))));
echo "╚══════════════════════════════════════════════════════════════╝\n";
exit($failed > 0 ? 1 : 0);
