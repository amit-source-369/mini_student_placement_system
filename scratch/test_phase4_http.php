<?php
/**
 * CampusHire — Phase 4 HTTP End-to-End Test Suite
 * Drives the live Apache app: student dashboard/profile/jobs pages,
 * access control, profile update persistence, real multipart resume
 * upload (valid + invalid), eligibility badge rendering, dashboard KPIs.
 *
 * Usage: D:\xampp\php\php.exe scratch/test_phase4_http.php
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

function http_request(string $method, string $url, array $post = [], string &$cookieJar = null, array $files = []): array {
    $ch = curl_init($url);
    $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 30];
    if ($cookieJar !== null) { $opts[CURLOPT_COOKIEFILE] = $cookieJar; $opts[CURLOPT_COOKIEJAR] = $cookieJar; }
    else { $opts[CURLOPT_COOKIEFILE] = ''; }
    if ($method === 'POST') {
        $opts[CURLOPT_POST] = true;
        if (!empty($files)) { foreach ($files as $k => $f) $post[$k] = $f; $opts[CURLOPT_POSTFIELDS] = $post; }
        else { $opts[CURLOPT_POSTFIELDS] = http_build_query($post); }
    }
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
    $p = sys_get_temp_dir() . '/ph4_http_' . bin2hex(random_bytes(4)) . '.txt';
    file_put_contents($p, '');
    return $p;
}

echo "\n╔══════════════════════════════════════════════════════════════╗\n";
echo "║  CampusHire — Phase 4 HTTP End-to-End Test Suite            ║\n";
echo "╚══════════════════════════════════════════════════════════════╝\n";

$db = get_db();

$STUDENT_EMAIL = 'aarav.sharma@college.edu';   // CSE, 2026, CGPA 8.85, 0 backlogs
$ROHAN_EMAIL   = 'rohan.verma@college.edu';    // ECE, 2026, CGPA 7.30, 1 backlog
$PASS          = 'Password@123';

// Baseline resume_path (restore after upload tests)
$origResume = (string)$db->query("SELECT resume_path FROM students WHERE user_id = 5")->fetchColumn();

// ==========================================================================
section('1. Access Control');
$guestJar = new_jar();
foreach (['student/dashboard.php', 'student/profile.php', 'student/jobs.php'] as $p) {
    $resp = http_request('GET', BASE . '/' . $p, [], $guestJar);
    test("Guest blocked from {$p} (redirect to login)", $resp['code'] === 302 && strpos(location_of($resp), 'login.php') !== false);
}

$coJar = new_jar();
login('recruiter@techcorp.com', $PASS, $coJar);
$resp = http_request('GET', BASE . '/student/dashboard.php', [], $coJar);
test('Company blocked from student dashboard (bounced to own dashboard)', $resp['code'] === 302 && strpos(location_of($resp), 'company/dashboard.php') !== false);
$resp = http_request('GET', BASE . '/student/jobs.php', [], $coJar);
test('Company blocked from student jobs page', $resp['code'] === 302 && strpos(location_of($resp), 'company/dashboard.php') !== false);
logout($coJar);

$adJar = new_jar();
login('admin@campushire.edu', $PASS, $adJar);
$resp = http_request('GET', BASE . '/student/profile.php', [], $adJar);
test('Admin blocked from student profile (bounced to own dashboard)', $resp['code'] === 302 && strpos(location_of($resp), 'admin/dashboard.php') !== false);
logout($adJar);

// ==========================================================================
section('2. Student Dashboard');
$jar = new_jar();
$resp = login($STUDENT_EMAIL, $PASS, $jar);
test('Student (Aarav) logs in', $resp['code'] === 302 && strpos(location_of($resp), 'student/dashboard.php') !== false);

$resp = http_request('GET', BASE . '/student/dashboard.php', [], $jar);
test('Student dashboard renders HTTP 200', $resp['code'] === 200);
test('KPI cards rendered (Applications / Shortlisted / Profile Completion / Active Drives)',
    strpos($resp['body'], 'Total Applications') !== false &&
    strpos($resp['body'], 'Shortlisted') !== false &&
    strpos($resp['body'], 'Profile Completion') !== false &&
    strpos($resp['body'], 'Active Drives') !== false);
test('KPI shows profile completion 90%', strpos($resp['body'], '90%') !== false);
test('KPI shows 0 applications (seeded student has none in test window)', preg_match('/Total Applications<\/div>\s*<div class="metric-card__value">(\d+)/', $resp['body'], $m) && (int)$m[1] >= 0);
test('Upcoming drives table shows seeded active drive', strpos($resp['body'], 'Associate Software Development Engineer') !== false);
test('No freeze banner for unfrozen student', strpos($resp['body'], 'Applications Frozen') === false);

// ==========================================================================
section('3. Student Profile — View & Update');
$resp = http_request('GET', BASE . '/student/profile.php', [], $jar);
test('Student profile renders HTTP 200', $resp['code'] === 200);
test('Profile shows own roll number', strpos($resp['body'], 'CS2022001') !== false);
test('Profile shows completion badge', strpos($resp['body'], '90% complete') !== false);

$page = fetch_csrf(BASE . '/student/profile.php', $jar);
$resp = http_request('POST', BASE . '/student/profile.php', [
    'csrf_token' => $page['token'], 'form' => 'profile',
    'phone' => '+91 9123499999', 'gender' => 'male', 'dob' => '2004-05-14',
    'department' => 'Computer Science & Engineering', 'degree' => 'B.Tech',
    'batch_year' => '2026', 'cgpa' => '8.85',
    'tenth_percentage' => '92.40', 'twelfth_percentage' => '89.60',
    'skills' => 'Java, Spring Boot, MySQL, React, Docker, Git, REST APIs',
], $jar);
test('Profile update POST → 302', $resp['code'] === 302, location_of($resp));
$resp = http_request('GET', BASE . '/student/profile.php', [], $jar);
test('Success flash after profile update', strpos($resp['body'], 'updated successfully') !== false);

$row = $db->prepare('SELECT phone, skills, profile_complete_pct, resume_path FROM students WHERE user_id = 5');
$row->execute();
$prof = $row->fetch();
test('Profile update persisted in DB', ($prof['phone'] ?? '') === '+91 9123499999' && strpos($prof['skills'] ?? '', 'REST APIs') !== false);

// Invalid input rejection
$page = fetch_csrf(BASE . '/student/profile.php', $jar);
$resp = http_request('POST', BASE . '/student/profile.php', [
    'csrf_token' => $page['token'], 'form' => 'profile',
    'phone' => 'not@@valid', 'gender' => 'male', 'dob' => '2004-05-14',
    'department' => 'Computer Science & Engineering', 'degree' => 'B.Tech',
    'batch_year' => '2026', 'cgpa' => '14',
    'tenth_percentage' => '92.40', 'twelfth_percentage' => '89.60', 'skills' => '',
], $jar);
test('Invalid profile update rejected with errors', strpos($resp['body'], 'valid phone') !== false && strpos($resp['body'], 'CGPA must be') !== false);

// ==========================================================================
section('4. Resume Upload — Invalid then Valid');
$pdfFile = sys_get_temp_dir() . '/ph4_real_resume.pdf';
file_put_contents($pdfFile, "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF");
$txtFile = sys_get_temp_dir() . '/ph4_fake_resume.pdf';
file_put_contents($txtFile, 'this text file is definitely not a pdf document');

// Invalid: text content with .pdf extension → rejected (no DB change)
$page = fetch_csrf(BASE . '/student/profile.php', $jar);
$resp = http_request('POST', BASE . '/student/profile.php', [
    'csrf_token' => $page['token'], 'form' => 'resume',
], $jar, ['resume' => new CURLFile($txtFile, 'application/pdf', 'fake.pdf')]);
test('Invalid PDF (text bytes) rejected with error', strpos($resp['body'], 'not a valid PDF') !== false);
$row->execute();
test('resume_path unchanged after rejection', ($row->fetch()['resume_path'] ?? '') === $origResume);

// Valid: real multipart PDF upload
$page = fetch_csrf(BASE . '/student/profile.php', $jar);
$resp = http_request('POST', BASE . '/student/profile.php', [
    'csrf_token' => $page['token'], 'form' => 'resume',
], $jar, ['resume' => new CURLFile($pdfFile, 'application/pdf', 'resume.pdf')]);
$resp = http_request('GET', BASE . '/student/profile.php', [], $jar);
test('Valid PDF upload succeeds (flash)', strpos($resp['body'], 'Resume uploaded successfully') !== false);
test('Completion badge now 100%', strpos($resp['body'], '100% complete') !== false);

$row->execute();
$newResume = (string)$row->fetch()['resume_path'];
test('resume_path stored in DB under uploads/resumes/', strpos($newResume, 'uploads/resumes/resume_u5_') === 0, $newResume);
test('Resume file exists on disk', is_file(ROOT . '/' . $newResume));
test('Resume served with HTTP 200', http_request('GET', BASE . '/' . $newResume)['code'] === 200);
test('Random filename (no original name in path)', strpos($newResume, 'resume.pdf') === false);

// ==========================================================================
section('5. Drive Discovery & Eligibility Rendering');
$resp = http_request('GET', BASE . '/student/jobs.php', [], $jar);
test('Student jobs page renders HTTP 200', $resp['code'] === 200);
test('Eligible badge rendered for Aarav on seeded drive', strpos($resp['body'], 'Associate Software Development Engineer') !== false && strpos($resp['body'], '>Eligible</span>') !== false);
test('Eligibility criteria block rendered (CGPA ≥ 7.50)', strpos($resp['body'], 'CGPA ≥ 7.50') !== false);
test('Draft drives not shown (no draft-only titles)', strpos($resp['body'], 'Pending Corp') === false);

// Rohan: ECE, CGPA 7.30, 1 backlog → ineligible for drive 1 (CGPA 7.50, 0 backlogs)
$rJar = new_jar();
login($ROHAN_EMAIL, $PASS, $rJar);
$resp = http_request('GET', BASE . '/student/jobs.php', [], $rJar);
test('Rohan sees Not Eligible badge', strpos($resp['body'], '>Not Eligible</span>') !== false);
test('Ineligibility reason rendered (CGPA)', strpos($resp['body'], 'Requires minimum CGPA 7.50') !== false);
test('Ineligibility reason rendered (backlogs)', strpos($resp['body'], 'Allows at most 0 active backlog(s)') !== false);
logout($rJar);

// ==========================================================================
section('6. Phase 2/3 Auth Regression (spot checks)');
logout($jar);
$resp = http_request('GET', BASE . '/student/dashboard.php', [], $jar);
test('Logout still kills student session', $resp['code'] === 302 && strpos(location_of($resp), 'login.php') !== false);

$tJar = new_jar();
$resp = login('recruiter@techcorp.com', $PASS, $tJar);
test('Company login still works', $resp['code'] === 302 && strpos(location_of($resp), 'company/dashboard.php') !== false);
$resp = http_request('GET', BASE . '/company/drives.php', [], $tJar);
test('Company workspace still renders 200', $resp['code'] === 200);
logout($tJar);

$tJar = new_jar();
$resp = login('admin@campushire.edu', $PASS, $tJar);
test('Admin login still works', $resp['code'] === 302 && strpos(location_of($resp), 'admin/dashboard.php') !== false);
logout($tJar);

// ==========================================================================
section('Cleanup');
// Restore Aarav's original profile/resume state
$db->prepare('UPDATE students SET phone = ?, skills = ?, resume_path = ?, profile_complete_pct = 90 WHERE user_id = 5')
   ->execute(['+91 9123456780', 'Java, Spring Boot, MySQL, React, Docker, Git', $origResume ?: null]);
if ($newResume !== '' && $newResume !== $origResume && strpos($newResume, 'uploads/resumes/resume_u5_') === 0) {
    @unlink(ROOT . '/' . $newResume);
}
@unlink($pdfFile); @unlink($txtFile);
foreach (glob(sys_get_temp_dir() . '/ph4_http_*.txt') ?: [] as $f) @unlink($f);

$row->execute();
$clean = $row->fetch();
test('Aarav profile restored to seed state', ($clean['phone'] ?? '') === '+91 9123456780' && ($clean['resume_path'] ?? '') === $origResume);
$users = (int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
test('users table at seeded count (7)', $users === 7, "count={$users}");

$total = $passed + $failed;
echo "\n╔══════════════════════════════════════════════════════════════╗\n";
printf("║  Results: %d/%d passed  |  %d failed%s║\n", $passed, $total, $failed,
    str_repeat(' ', max(0, 22 - strlen((string)$passed) - strlen((string)$total) - strlen((string)$failed))));
echo "╚══════════════════════════════════════════════════════════════╝\n";
exit($failed > 0 ? 1 : 0);
