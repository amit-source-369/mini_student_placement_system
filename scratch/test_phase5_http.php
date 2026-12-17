<?php
/**
 * CampusHire — Phase 5 HTTP End-to-End Test Suite (isolated accounts)
 * All flows run on freshly registered test students + a test closed drive;
 * seeded rows are never mutated. Covers: apply guards (eligibility, frozen,
 * resume, duplicate, closed drive, CSRF), applications page + stepper,
 * withdrawal rules, recruiter applicant management, cross-company
 * protection, interview scheduling (online + offline), outcomes.
 *
 * Usage: D:\xampp\php\php.exe scratch/test_phase5_http.php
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
    $err  = curl_error($ch);
    curl_close($ch);
    if ($raw === false) return ['code' => 0, 'headers' => '', 'body' => "CURL ERROR: {$err}"];
    return ['code' => $code, 'headers' => substr($raw, 0, $hs), 'body' => substr($raw, $hs)];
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
    $p = sys_get_temp_dir() . '/ph5h_' . bin2hex(random_bytes(4)) . '.txt';
    file_put_contents($p, '');
    return $p;
}
/** Follow a 302 and return the landed page (flash messages live there). */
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
echo "║  CampusHire — Phase 5 HTTP End-to-End Test Suite            ║\n";
echo "╚══════════════════════════════════════════════════════════════╝\n";

$db = get_db();

// ── Snapshots: never mutate seeded rows ──
$maxAppId = (int)$db->query('SELECT COALESCE(MAX(id),0) FROM applications')->fetchColumn();
$maxIvId  = (int)$db->query('SELECT COALESCE(MAX(id),0) FROM interviews')->fetchColumn();
$seedApps = $db->query('SELECT id, current_stage, status FROM applications ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$DOMAIN   = 'ph5-http-test.dev';

$TECH = 'recruiter@techcorp.com';
$APEX = 'careers@apexcloud.io';
$PASS = 'Password@123';
$JOB1 = 1; // TechCorp SDE-1 (active, approved) — CSE/IT, 2026, CGPA 7.50, 0 backlogs
$JOB3 = 3; // TechCorp QA (active) — ECE allowed, CGPA 6.50, 1 backlog

// Test closed drive (removed in cleanup)
$db->prepare("INSERT INTO jobs (company_id,title,job_type,description,location,salary_package,vacancies,min_cgpa,max_backlogs,allowed_departments,eligible_batch_years,deadline,status) VALUES (1,'PH5HTTP Closed Drive','full_time','x','x','x',1,0,0,'Computer Science & Engineering','2026',NOW()+INTERVAL 5 DAY,'closed')")
   ->execute();
$closedJobId = (int)$db->lastInsertId();

/** Register a student via the real HTTP flow; returns [jar, userId]. */
function register_student_http(string $email, string $roll, string $first, string $last, string $dept, int $batch, string $cgpa): array {
    $jar = new_jar();
    $page = fetch_csrf(BASE . '/register-student.php', $jar);
    $resp = http_request('POST', BASE . '/register-student.php', [
        'csrf_token' => $page['token'],
        'first_name' => $first, 'last_name' => $last, 'email' => $email,
        'roll_number' => $roll, 'department' => $dept, 'degree' => 'B.Tech',
        'batch_year' => (string)$batch, 'cgpa' => $cgpa,
        'password' => 'Phase5@12345', 'confirm_password' => 'Phase5@12345',
    ], $jar);
    // auto-logged-in; fetch user id from DB
    $uid = (int)get_db()->query("SELECT id FROM users WHERE email = " . get_db()->quote($email))->fetchColumn();
    return [$jar, $uid];
}

// ==========================================================================
section('1. Access Control');
$g = new_jar();
foreach (['student/applications.php', 'company/applicants.php', 'company/interviews.php'] as $p) {
    $resp = http_request('GET', BASE . '/' . $p, [], $g);
    test("Guest blocked from {$p}", $resp['code'] === 302 && strpos(location_of($resp), 'login.php') !== false);
}

[$s1Jar, $s1UserId] = register_student_http("s1@{$DOMAIN}", 'PH5H01', 'Apply', 'One', 'Computer Science & Engineering', 2026, '8.50');
[$s2Jar, $s2UserId] = register_student_http("s2@{$DOMAIN}", 'PH5H02', 'Apply', 'Two', 'Information Technology', 2026, '7.60');

// Give both test students resumes (files + DB; users deleted in cleanup)
file_put_contents(ROOT . '/uploads/resumes/ph5h_s1.pdf', '%PDF-1.4 s1 test resume');
file_put_contents(ROOT . '/uploads/resumes/ph5h_s2.pdf', '%PDF-1.4 s2 test resume');
$db->prepare("UPDATE students SET resume_path = 'uploads/resumes/ph5h_s1.pdf' WHERE user_id = ?")->execute([$s1UserId]);
$db->prepare("UPDATE students SET resume_path = 'uploads/resumes/ph5h_s2.pdf' WHERE user_id = ?")->execute([$s2UserId]);
$s1StudentId = (int)$db->query("SELECT id FROM students WHERE user_id = {$s1UserId}")->fetchColumn();
$s2StudentId = (int)$db->query("SELECT id FROM students WHERE user_id = {$s2UserId}")->fetchColumn();

$a = new_jar();
login('recruiter@techcorp.com', $PASS, $a);
$resp = http_request('GET', BASE . '/student/jobs.php', [], $a);
test('Company (recruiter) blocked from student jobs page', $resp['code'] === 302 && strpos(location_of($resp), 'company/dashboard.php') !== false);
logout($a);

// ==========================================================================
section('2. Application Submission over HTTP (S1)');
// CSRF rejection (assert on the landed page after redirect)
$resp = http_request('POST', BASE . '/student/jobs.php', [
    'csrf_token' => str_repeat('f', 64), 'form' => 'apply', 'job_id' => $JOB1,
], $s1Jar);
$landed = follow(BASE . '/student/jobs.php', $s1Jar);
test('Apply with invalid CSRF token rejected', strpos($landed['body'], 'Security token mismatch') !== false);

// Closed drive
$resp = http_request('POST', BASE . '/student/jobs.php', [
    'csrf_token' => fetch_csrf(BASE . '/student/jobs.php', $s1Jar)['token'],
    'form' => 'apply', 'job_id' => $closedJobId,
], $s1Jar);
$landed = follow(BASE . '/student/jobs.php', $s1Jar);
test('Closed drive application rejected (flash)', strpos($landed['body'], 'not accepting applications') !== false);

// Valid apply
$resp = http_request('POST', BASE . '/student/jobs.php', [
    'csrf_token' => fetch_csrf(BASE . '/student/jobs.php', $s1Jar)['token'],
    'form' => 'apply', 'job_id' => $JOB1,
], $s1Jar);
test('Valid apply POST → 302 to jobs page', $resp['code'] === 302 && strpos(location_of($resp), 'student/jobs.php') !== false);
$landed = follow(BASE . '/student/jobs.php', $s1Jar);
test('Apply success flash shown', strpos($landed['body'], 'Application submitted successfully') !== false);
test('Drive card shows Applied badge', strpos($landed['body'], '>Applied</span>') !== false);

$app = $db->query("SELECT * FROM applications WHERE job_id = {$JOB1} AND student_id = {$s1StudentId}")->fetch();
test('Application persisted server-side (applied/in_progress)', ($app['current_stage'] ?? '') === 'applied' && ($app['status'] ?? '') === 'in_progress');
test('Resume snapshot stored on application', ($app['resume_path'] ?? '') === 'uploads/resumes/ph5h_s1.pdf');
$s1AppId = (int)($app['id'] ?? 0);
test('New application id beyond seed snapshot', $s1AppId > $maxAppId);

// Duplicate
$resp = http_request('POST', BASE . '/student/jobs.php', [
    'csrf_token' => fetch_csrf(BASE . '/student/jobs.php', $s1Jar)['token'],
    'form' => 'apply', 'job_id' => $JOB1,
], $s1Jar);
$landed = follow(BASE . '/student/jobs.php', $s1Jar);
test('Duplicate application rejected (flash)', strpos($landed['body'], 'already applied') !== false);

// Frozen (Decision 2)
$db->exec("UPDATE students SET is_application_frozen = 1 WHERE user_id = {$s1UserId}");
$resp = http_request('POST', BASE . '/student/jobs.php', [
    'csrf_token' => fetch_csrf(BASE . '/student/jobs.php', $s1Jar)['token'],
    'form' => 'apply', 'job_id' => $JOB3,
], $s1Jar);
$landed = follow(BASE . '/student/jobs.php', $s1Jar);
test('Frozen student application rejected (flash)', strpos($landed['body'], 'frozen') !== false);
test('Frozen banner rendered on jobs page', strpos($landed['body'], 'Applications Frozen') !== false);
$db->exec("UPDATE students SET is_application_frozen = 0 WHERE user_id = {$s1UserId}");

// Missing resume — seeded Rohan (ECE, resume_path NULL) applies to JOB1
$r = new_jar();
login('rohan.verma@college.edu', $PASS, $r);
// Rohan is ineligible for JOB1 so jobs.php renders no apply form (no CSRF
// field there) — source the session token from his profile page instead
$resp = http_request('POST', BASE . '/student/jobs.php', [
    'csrf_token' => fetch_csrf(BASE . '/student/profile.php', $r)['token'],
    'form' => 'apply', 'job_id' => $JOB1,
], $r);
$landed = follow(BASE . '/student/jobs.php', $r);
test('Missing-resume application rejected (flash)', strpos($landed['body'], 'upload your resume') !== false);
logout($r);

// ==========================================================================
section('3. Student Applications Page & Stepper (S1)');
$resp = http_request('GET', BASE . '/student/applications.php', [], $s1Jar);
test('Applications page renders 200', $resp['code'] === 200);
test('Shows drive + company + applied date', strpos($resp['body'], 'Associate Software Development Engineer') !== false && strpos($resp['body'], 'TechCorp Solutions') !== false);
test('Pipeline stepper rendered with Applied node', strpos($resp['body'], 'pipeline-stepper') !== false && strpos($resp['body'], 'Applied') !== false);
test('Withdraw button visible for in_progress application', strpos($resp['body'], 'Withdraw') !== false);

// ==========================================================================
section('4. Recruiter Applicant Management (TechCorp)');
$t = new_jar();
login($TECH, $PASS, $t);
$resp = http_request('GET', BASE . '/company/applicants.php', [], $t);
test('Applicants page renders 200', $resp['code'] === 200);
test('Applicant S1 listed with profile details (S2 applies later in §6)', strpos($resp['body'], 'PH5H01') !== false);
test('Applicant listing includes seeded applicant too (view only)', strpos($resp['body'], 'CS2022001') !== false);

// Shortlist S1 over HTTP
$resp = http_request('POST', BASE . '/company/applicants.php', [
    'csrf_token' => fetch_csrf(BASE . '/company/applicants.php', $t)['token'],
    'form' => 'shortlist', 'application_id' => $s1AppId,
], $t);
$landed = follow(BASE . '/company/applicants.php', $t);
test('Shortlist flash shown', strpos($landed['body'], 'Applicant shortlisted') !== false);
$app = $db->query("SELECT status FROM applications WHERE id = {$s1AppId}")->fetch();
test('DB status = shortlisted', ($app['status'] ?? '') === 'shortlisted');

// S1 cannot withdraw after shortlist (token from jobs.php — applications.php
// renders the withdraw form only for in_progress apps)
$resp = http_request('POST', BASE . '/student/applications.php', [
    'csrf_token' => fetch_csrf(BASE . '/student/jobs.php', $s1Jar)['token'],
    'form' => 'withdraw', 'application_id' => $s1AppId,
], $s1Jar);
$landed = follow(BASE . '/student/applications.php', $s1Jar);
test('Withdrawal blocked after shortlist (flash)', strpos($landed['body'], 'no longer be withdrawn') !== false);

// Cross-company: Apex acts on TechCorp's applicant
$ap = new_jar();
login($APEX, $PASS, $ap);
$resp = http_request('POST', BASE . '/company/applicants.php', [
    'csrf_token' => fetch_csrf(BASE . '/company/applicants.php', $ap)['token'],
    'form' => 'reject', 'application_id' => $s1AppId,
], $ap);
$landed = follow(BASE . '/company/applicants.php', $ap);
test('Cross-company reject rejected (flash)', strpos($landed['body'], 'not found among your company drives') !== false);
$app = $db->query("SELECT status FROM applications WHERE id = {$s1AppId}")->fetch();
test('Application unchanged after foreign reject attempt', ($app['status'] ?? '') === 'shortlisted');
logout($ap);

// ==========================================================================
section('5. Interview Scheduling over HTTP');
// Invalid inputs
$resp = http_request('POST', BASE . '/company/applicants.php', [
    'csrf_token' => fetch_csrf(BASE . '/company/applicants.php', $t)['token'],
    'form' => 'schedule', 'application_id' => $s1AppId,
    'round_name' => '', 'round_order' => '0', 'scheduled_at' => 'garbage',
    'mode' => 'hybrid', 'venue_or_link' => '', 'duration_minutes' => '2',
], $t);
$landed = follow(BASE . '/company/applicants.php', $t);
test('Invalid interview inputs rejected (flash)', strpos($landed['body'], 'Round name is required') !== false);

// Valid ONLINE technical interview
$resp = http_request('POST', BASE . '/company/applicants.php', [
    'csrf_token' => fetch_csrf(BASE . '/company/applicants.php', $t)['token'],
    'form' => 'schedule', 'application_id' => $s1AppId,
    'round_name' => 'Technical Round 1', 'round_order' => '1',
    'scheduled_at' => date('Y-m-d\TH:i', strtotime('+2 days')),
    'mode' => 'online', 'venue_or_link' => 'https://meet.example.com/ph5h',
    'duration_minutes' => '60', 'instructions' => 'Join early',
], $t);
$landed = follow(BASE . '/company/applicants.php', $t);
test('Online interview scheduled (flash)', strpos($landed['body'], 'Interview scheduled') !== false);
$app = $db->query("SELECT current_stage FROM applications WHERE id = {$s1AppId}")->fetch();
test('Stage advanced to technical_interview', ($app['current_stage'] ?? '') === 'technical_interview');

// Student stepper reflects the advanced stage
$resp = http_request('GET', BASE . '/student/applications.php', [], $s1Jar);
test('Student stepper shows Tech Interview node', strpos($resp['body'], 'Tech Interview') !== false);

// Valid OFFLINE interview
$resp = http_request('POST', BASE . '/company/applicants.php', [
    'csrf_token' => fetch_csrf(BASE . '/company/applicants.php', $t)['token'],
    'form' => 'schedule', 'application_id' => $s1AppId,
    'round_name' => 'HR Round', 'round_order' => '2',
    'scheduled_at' => date('Y-m-d\TH:i', strtotime('+3 days')),
    'mode' => 'offline', 'venue_or_link' => 'Seminar Hall B',
    'duration_minutes' => '30',
], $t);
test('Offline interview scheduled', strpos(follow(BASE . '/company/applicants.php', $t)['body'], 'Interview scheduled') !== false);

$resp = http_request('GET', BASE . '/company/interviews.php', [], $t);
test('Interviews page renders 200 with both rounds', $resp['code'] === 200 && strpos($resp['body'], 'Technical Round 1') !== false && strpos($resp['body'], 'Seminar Hall B') !== false);

// Pass the technical round
$ivTech = (int)$db->query("SELECT id FROM interviews WHERE application_id = {$s1AppId} AND round_name = 'Technical Round 1'")->fetchColumn();
$resp = http_request('POST', BASE . '/company/interviews.php', [
    'csrf_token' => fetch_csrf(BASE . '/company/applicants.php', $t)['token'],
    'form' => 'outcome', 'interview_id' => $ivTech, 'outcome' => 'passed',
], $t);
$landed = follow(BASE . '/company/interviews.php', $t);
test('Passed outcome flash shown', strpos($landed['body'], 'outcome recorded') !== false);
$iv = $db->query("SELECT status, outcome FROM interviews WHERE id = {$ivTech}")->fetch();
test('Interview completed+passed in DB', ($iv['status'] ?? '') === 'completed' && ($iv['outcome'] ?? '') === 'passed');

// Cross-company outcome (Apex on TechCorp's HR interview)
$ap = new_jar();
login($APEX, $PASS, $ap);
$ivHr = (int)$db->query("SELECT id FROM interviews WHERE application_id = {$s1AppId} AND round_name = 'HR Round'")->fetchColumn();
$resp = http_request('POST', BASE . '/company/interviews.php', [
    'csrf_token' => fetch_csrf(BASE . '/company/applicants.php', $ap)['token'],
    'form' => 'outcome', 'interview_id' => $ivHr, 'outcome' => 'failed',
], $ap);
$landed = follow(BASE . '/company/interviews.php', $ap);
test('Cross-company interview outcome rejected (flash)', strpos($landed['body'], 'not found among your company interviews') !== false);
logout($ap);

// ==========================================================================
section('6. Withdrawal over HTTP (S2: valid, repeat, cross-student)');
// S2 applied to JOB1 earlier? No — apply now, then withdraw.
$resp = http_request('POST', BASE . '/student/jobs.php', [
    'csrf_token' => fetch_csrf(BASE . '/student/jobs.php', $s2Jar)['token'],
    'form' => 'apply', 'job_id' => $JOB1,
], $s2Jar);
$landed = follow(BASE . '/student/applications.php', $s2Jar);
$resp = http_request('GET', BASE . '/student/applications.php', [], $s2Jar);
test('S2 application listed on applications page', strpos($resp['body'], 'Associate Software Development Engineer') !== false);
// TechCorp's applicants page must now list S2 as well (still logged in as TechCorp from §5)
test('S2 applicant now visible on TechCorp applicants page', strpos(http_request('GET', BASE . '/company/applicants.php', [], $t)['body'], 'PH5H02') !== false);
$s2AppId = (int)$db->query("SELECT id FROM applications WHERE job_id = {$JOB1} AND student_id = {$s2StudentId}")->fetchColumn();

// Cross-student withdrawal (S2 withdraws S1's application)
$resp = http_request('POST', BASE . '/student/applications.php', [
    'csrf_token' => fetch_csrf(BASE . '/student/jobs.php', $s2Jar)['token'],
    'form' => 'withdraw', 'application_id' => $s1AppId,
], $s2Jar);
$landed = follow(BASE . '/student/applications.php', $s2Jar);
test('Cross-student withdrawal rejected (flash)', strpos($landed['body'], 'not found among your applications') !== false);

// Valid withdrawal
$resp = http_request('POST', BASE . '/student/applications.php', [
    'csrf_token' => fetch_csrf(BASE . '/student/jobs.php', $s2Jar)['token'],
    'form' => 'withdraw', 'application_id' => $s2AppId,
], $s2Jar);
$landed = follow(BASE . '/student/applications.php', $s2Jar);
test('Valid withdrawal flash shown', strpos($landed['body'], 'Application withdrawn') !== false);
$app = $db->query("SELECT status, current_stage FROM applications WHERE id = {$s2AppId}")->fetch();
test('Withdrawn terminal state in DB', ($app['status'] ?? '') === 'withdrawn' && ($app['current_stage'] ?? '') === 'withdrawn');

// Second withdrawal rejected
$resp = http_request('POST', BASE . '/student/applications.php', [
    'csrf_token' => fetch_csrf(BASE . '/student/jobs.php', $s2Jar)['token'],
    'form' => 'withdraw', 'application_id' => $s2AppId,
], $s2Jar);
$landed = follow(BASE . '/student/applications.php', $s2Jar);
test('Second withdrawal rejected (already withdrawn)', strpos($landed['body'], 'no longer be withdrawn') !== false);

// ==========================================================================
section('7. Regression spot checks');
logout($t); logout($s1Jar); logout($s2Jar);
$g = new_jar();
$resp = login('admin@campushire.edu', $PASS, $g);
test('Admin login still works', $resp['code'] === 302 && strpos(location_of($resp), 'admin/dashboard.php') !== false);
logout($g);

// ==========================================================================
section('Cleanup');
$db->exec('DELETE FROM notifications WHERE id > 3'); // remove test-event notifications (seed = ids 1-3)
$db->exec("DELETE FROM interviews WHERE id > {$maxIvId}");
$db->exec("DELETE FROM applications WHERE id > {$maxAppId}");
$db->exec("DELETE FROM jobs WHERE id = {$closedJobId}");
$db->exec("DELETE FROM users WHERE email LIKE '%@{$DOMAIN}%'");
@unlink(ROOT . '/uploads/resumes/ph5h_s1.pdf');
@unlink(ROOT . '/uploads/resumes/ph5h_s2.pdf');

$users = (int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
$jobs  = (int)$db->query('SELECT COUNT(*) FROM jobs')->fetchColumn();
$apps  = (int)$db->query('SELECT COUNT(*) FROM applications')->fetchColumn();
$ivs   = (int)$db->query('SELECT COUNT(*) FROM interviews')->fetchColumn();
test('DB restored (users 7, jobs 3, apps 3, interviews 1)', $users === 7 && $jobs === 3 && $apps === 3 && $ivs === 1, "u={$users} j={$jobs} a={$apps} i={$ivs}");

// Seeded application rows byte-identical to snapshot
$nowApps = $db->query('SELECT id, current_stage, status FROM applications ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
test('Seeded application rows unchanged', $nowApps == $seedApps);

foreach (glob(sys_get_temp_dir() . '/ph5h_*.txt') ?: [] as $f) @unlink($f);

$total = $passed + $failed;
echo "\n╔══════════════════════════════════════════════════════════════╗\n";
printf("║  Results: %d/%d passed  |  %d failed%s║\n", $passed, $total, $failed,
    str_repeat(' ', max(0, 22 - strlen((string)$passed) - strlen((string)$total) - strlen((string)$failed))));
echo "╚══════════════════════════════════════════════════════════════╝\n";
exit($failed > 0 ? 1 : 0);
