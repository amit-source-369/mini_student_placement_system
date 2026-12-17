<?php
/**
 * CampusHire — Phase 2 HTTP End-to-End Authentication Test Suite
 * Drives the real Apache-served application over HTTP (curl), exercising
 * complete browser flows: GET → extract CSRF token → POST → follow redirects.
 *
 * Covers: admin/student/company login, invalid credentials, student &
 * company registration, pending approval state, duplicate email, duplicate
 * roll number, role-based redirection, logout/session termination, and
 * seeded admin account integrity.
 *
 * Usage: D:\xampp\php\php.exe scratch/test_auth_http.php
 * Requires: Apache running on port 80, MySQL running on port 3306.
 */

define('ROOT', dirname(__DIR__));
define('BASE', 'http://localhost/student-placement-system');

require_once ROOT . '/config/config.php';
require_once ROOT . '/config/database.php';
require_once ROOT . '/config/helpers.php';
require_once ROOT . '/includes/auth.php';

// ── Test Harness ───────────────────────────────────────────────────────────
$passed = 0;
$failed = 0;

function test(string $label, bool $condition, string $detail = ''): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "\033[32m[PASS]\033[0m {$label}" . ($detail ? " — {$detail}" : '') . "\n";
    } else {
        $failed++;
        echo "\033[31m[FAIL]\033[0m {$label}" . ($detail ? " — {$detail}" : '') . "\n";
    }
}

function section(string $title): void {
    echo "\n\033[1;34m── {$title} ──\033[0m\n";
}

/**
 * Perform an HTTP request. Returns ['code' => int, 'headers' => string, 'body' => string].
 * Does NOT auto-follow redirects (we assert Location headers ourselves).
 */
function http_request(string $method, string $url, array $post = [], string &$cookieJar = null): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_COOKIEFILE     => $cookieJar ?? '',
    ]);
    if ($cookieJar !== null) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieJar);
    }
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $raw     = curl_exec($ch);
    $code    = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $hdrSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $err     = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        return ['code' => 0, 'headers' => '', 'body' => "CURL ERROR: {$err}"];
    }

    return [
        'code'    => $code,
        'headers' => substr($raw, 0, $hdrSize),
        'body'    => substr($raw, $hdrSize),
    ];
}

function location_of(array $resp): string {
    if (preg_match('/^Location:\s*(\S+)/mi', $resp['headers'], $m)) {
        return trim($m[1]);
    }
    return '';
}

/** GET a page and extract the CSRF token embedded in its form. */
function fetch_csrf(string $url, string &$cookieJar): array {
    $resp = http_request('GET', $url, [], $cookieJar);
    $token = '';
    if (preg_match('/name="csrf_token"\s+value="([a-f0-9]{64})"/', $resp['body'], $m)) {
        $token = $m[1];
    }
    return ['resp' => $resp, 'token' => $token];
}

function new_jar(): string {
    $path = sys_get_temp_dir() . '/campushire_httptest_' . bin2hex(random_bytes(4)) . '.txt';
    file_put_contents($path, '');
    return $path;
}

function cleanup_jars(): void {
    foreach (glob(sys_get_temp_dir() . '/campushire_httptest_*.txt') ?: [] as $f) {
        @unlink($f);
    }
}

echo "\n";
echo "╔══════════════════════════════════════════════════════════════╗\n";
echo "║  CampusHire — Phase 2 HTTP End-to-End Auth Test Suite       ║\n";
echo "╚══════════════════════════════════════════════════════════════╝\n";

$db = get_db();

// ── Pre-test: clean any residue from previous HTTP test runs ──────────────
$db->exec("DELETE FROM users WHERE email LIKE '%@httptest-phase2.dev%'");

$ADMIN_EMAIL    = 'admin@campushire.edu';
$ADMIN_PASS     = 'Password@123';
$STUDENT_EMAIL  = 'aarav.sharma@college.edu';
$COMPANY_EMAIL  = 'recruiter@techcorp.com';
$TEST_DOMAIN    = 'httptest-phase2.dev';

// ==========================================================================
// 0. Server Reachability
// ==========================================================================
section('0. Server Reachability');
$resp = http_request('GET', BASE . '/login.php');
test('Apache serves login.php (HTTP 200)', $resp['code'] === 200, "code={$resp['code']}");
test('Login page contains CSRF field', strpos($resp['body'], 'csrf_token') !== false);
test('Login page links to student registration', strpos($resp['body'], 'register-student.php') !== false);
test('Login page links to company registration', strpos($resp['body'], 'register-company.php') !== false);
test('forgot-password.php exists (HTTP 200)', http_request('GET', BASE . '/forgot-password.php')['code'] === 200);

// ==========================================================================
// 1. Admin Login
// ==========================================================================
section('1. Admin Login (admin@campushire.edu)');
$jar = new_jar();
$page = fetch_csrf(BASE . '/login.php', $jar);
test('Login page renders with CSRF token', $page['resp']['code'] === 200 && $page['token'] !== '');

$resp = http_request('POST', BASE . '/login.php', [
    'csrf_token' => $page['token'],
    'email'      => $ADMIN_EMAIL,
    'password'   => $ADMIN_PASS,
], $jar);
$loc = location_of($resp);
test('Admin login POST → 302 redirect', $resp['code'] === 302, "code={$resp['code']}");
test('Admin redirected to admin/dashboard.php', strpos($loc, 'admin/dashboard.php') !== false, $loc);

$resp = http_request('GET', $loc, [], $jar);
test('Admin dashboard renders (HTTP 200)', $resp['code'] === 200);
test('Admin dashboard shows Placement Cell header', strpos($resp['body'], 'Placement Cell Dashboard') !== false);
test('Admin dashboard greets admin account', strpos($resp['body'], e($ADMIN_EMAIL)) !== false);

// Logged-in user hitting login.php must bounce back to dashboard
$resp = http_request('GET', BASE . '/login.php', [], $jar);
$loc  = location_of($resp);
test('Authenticated admin hitting login.php is redirected away', $resp['code'] === 302 && strpos($loc, 'admin/dashboard.php') !== false, $loc);

// Logout admin for next scenario
$resp = http_request('GET', BASE . '/logout.php', [], $jar);
$loc  = location_of($resp);
test('Admin logout redirects to login.php?logged_out=1', $resp['code'] === 302 && strpos($loc, 'login.php?logged_out=1') !== false, $loc);

// ==========================================================================
// 2. Student Login
// ==========================================================================
section('2. Student Login (aarav.sharma@college.edu)');
$jar = new_jar();
$page = fetch_csrf(BASE . '/login.php', $jar);
$resp = http_request('POST', BASE . '/login.php', [
    'csrf_token' => $page['token'],
    'email'      => $STUDENT_EMAIL,
    'password'   => $ADMIN_PASS,
], $jar);
$loc = location_of($resp);
test('Student login POST → 302 redirect', $resp['code'] === 302);
test('Student redirected to student/dashboard.php', strpos($loc, 'student/dashboard.php') !== false, $loc);

$resp = http_request('GET', $loc, [], $jar);
test('Student dashboard renders (HTTP 200)', $resp['code'] === 200);
test('Student dashboard shows roll number', strpos($resp['body'], 'Roll Number') !== false);

// ==========================================================================
// 3. Role-Based Redirection (student must not reach admin area)
// ==========================================================================
section('3. Role-Based Redirection');
$resp = http_request('GET', BASE . '/admin/dashboard.php', [], $jar);
$loc  = location_of($resp);
test('Student blocked from admin/dashboard.php (302)', $resp['code'] === 302);
test('Student bounced to own dashboard', strpos($loc, 'student/dashboard.php') !== false, $loc);

$resp = http_request('GET', BASE . '/company/dashboard.php', [], $jar);
$loc  = location_of($resp);
test('Student blocked from company/dashboard.php (302)', $resp['code'] === 302 && strpos($loc, 'student/dashboard.php') !== false, $loc);

// Guest (no session) hitting a dashboard must go to login
$guestJar = new_jar();
$resp = http_request('GET', BASE . '/student/dashboard.php', [], $guestJar);
$loc  = location_of($resp);
test('Guest hitting student dashboard redirected to login.php', $resp['code'] === 302 && strpos($loc, 'login.php') !== false, $loc);

$resp = http_request('GET', BASE . '/logout.php', [], $jar);
test('Student logout terminates session', $resp['code'] === 302 && strpos(location_of($resp), 'login.php') !== false);

// ==========================================================================
// 4. Company Login (approved company)
// ==========================================================================
section('4. Company Login (recruiter@techcorp.com — approved)');
$jar = new_jar();
$page = fetch_csrf(BASE . '/login.php', $jar);
$resp = http_request('POST', BASE . '/login.php', [
    'csrf_token' => $page['token'],
    'email'      => $COMPANY_EMAIL,
    'password'   => $ADMIN_PASS,
], $jar);
$loc = location_of($resp);
test('Company login POST → 302 redirect', $resp['code'] === 302);
test('Company redirected to company/dashboard.php', strpos($loc, 'company/dashboard.php') !== false, $loc);

$resp = http_request('GET', $loc, [], $jar);
test('Company dashboard renders (HTTP 200)', $resp['code'] === 200);
test('Approved company does NOT see pending-approval banner', strpos($resp['body'], 'Account Pending Approval') === false);

$resp = http_request('GET', BASE . '/logout.php', [], $jar);
test('Company logout terminates session', $resp['code'] === 302);

// ==========================================================================
// 5. Invalid Credentials
// ==========================================================================
section('5. Invalid Credentials');
$jar = new_jar();
$page = fetch_csrf(BASE . '/login.php', $jar);

$resp = http_request('POST', BASE . '/login.php', [
    'csrf_token' => $page['token'],
    'email'      => $STUDENT_EMAIL,
    'password'   => 'WrongPassword@999',
], $jar);
$loc = location_of($resp);
test('Wrong password → 302 back to login.php', $resp['code'] === 302 && strpos($loc, 'login.php') !== false, $loc);

$resp = http_request('GET', BASE . '/login.php', [], $jar);
test('Error flash shown for wrong password', strpos($resp['body'], 'Invalid email address or password') !== false);

$resp = http_request('POST', BASE . '/login.php', [
    'csrf_token' => $page['token'],
    'email'      => 'ghost.user@nowhere.dev',
    'password'   => 'Whatever@123',
], $jar);
$loc = location_of($resp);
test('Non-existent email → 302 back to login.php', $resp['code'] === 302 && strpos($loc, 'login.php') !== false);

// CSRF attack simulation: missing/mismatched token
$resp = http_request('POST', BASE . '/login.php', [
    'csrf_token' => str_repeat('a', 64),
    'email'      => $STUDENT_EMAIL,
    'password'   => $ADMIN_PASS,
], $jar);
test('Login with invalid CSRF token rejected', strpos($resp['body'], 'Security token mismatch') !== false || strpos(location_of($resp), 'login.php') !== false);

// ==========================================================================
// 6. Student Registration (valid) — full HTTP flow
// ==========================================================================
section('6. Student Registration (HTTP)');
$jar  = new_jar();
$page = fetch_csrf(BASE . '/register-student.php', $jar);
test('register-student.php renders (HTTP 200)', $page['resp']['code'] === 200);
test('Registration form contains all required fields', 
    strpos($page['resp']['body'], 'name="roll_number"') !== false &&
    strpos($page['resp']['body'], 'name="department"') !== false &&
    strpos($page['resp']['body'], 'name="cgpa"') !== false);

$newStudentEmail = 'new.student@' . $TEST_DOMAIN;
$resp = http_request('POST', BASE . '/register-student.php', [
    'csrf_token'       => $page['token'],
    'first_name'       => 'HTTP',
    'last_name'        => 'Tester',
    'email'            => $newStudentEmail,
    'roll_number'      => 'HTT101',
    'department'       => 'Information Technology',
    'degree'           => 'B.Tech',
    'batch_year'       => '2027',
    'cgpa'             => '8.75',
    'password'         => 'HTTPTest@123',
    'confirm_password' => 'HTTPTest@123',
], $jar);
$loc = location_of($resp);
test('Valid student registration → 302 redirect', $resp['code'] === 302);
test('Registered student auto-logged-in to student/dashboard.php', strpos($loc, 'student/dashboard.php') !== false, $loc);

$resp = http_request('GET', $loc, [], $jar);
test('New student dashboard renders after registration', $resp['code'] === 200);
test('Welcome flash displayed after registration', strpos($resp['body'], 'Welcome to CampusHire') !== false);

// Verify DB persistence
$stmt = $db->prepare('SELECT s.*, u.email FROM students s JOIN users u ON u.id = s.user_id WHERE u.email = ?');
$stmt->execute([$newStudentEmail]);
$row = $stmt->fetch();
test('Student row persisted in DB', (bool)$row);
test('Stored roll_number matches submission', ($row['roll_number'] ?? '') === 'HTT101');
test('Stored CGPA matches submission', (float)($row['cgpa'] ?? 0) === 8.75);
test('Stored password is BCrypt & verifies', $row ? password_verify('HTTPTest@123', $db->query("SELECT password_hash FROM users WHERE email = " . $db->quote($newStudentEmail))->fetchColumn()) : false);

$resp = http_request('GET', BASE . '/logout.php', [], $jar);
test('New student logout works', $resp['code'] === 302);

// ==========================================================================
// 7. Duplicate Email & Duplicate Roll Number on Registration
// ==========================================================================
section('7. Duplicate Email & Duplicate Roll Number');

// Duplicate email (existing seeded student)
$jar  = new_jar();
$page = fetch_csrf(BASE . '/register-student.php', $jar);
$resp = http_request('POST', BASE . '/register-student.php', [
    'csrf_token'       => $page['token'],
    'first_name'       => 'Dupe',
    'last_name'        => 'Email',
    'email'            => $STUDENT_EMAIL,
    'roll_number'      => 'HTT102',
    'department'       => 'Information Technology',
    'degree'           => 'B.Tech',
    'batch_year'       => '2027',
    'cgpa'             => '7.00',
    'password'         => 'HTTPTest@123',
    'confirm_password' => 'HTTPTest@123',
], $jar);
$loc = location_of($resp);
test('Duplicate email → 302 back to register-student.php', $resp['code'] === 302 && strpos($loc, 'register-student.php') !== false, $loc);
$resp = http_request('GET', BASE . '/register-student.php', [], $jar);
test('Duplicate email error flash shown', strpos($resp['body'], 'already exists') !== false);

// Duplicate roll number (existing HTT101 from section 6)
$page = fetch_csrf(BASE . '/register-student.php', $jar);
$resp = http_request('POST', BASE . '/register-student.php', [
    'csrf_token'       => $page['token'],
    'first_name'       => 'Dupe',
    'last_name'        => 'Roll',
    'email'            => 'dupe.roll@' . $TEST_DOMAIN,
    'roll_number'      => 'HTT101',
    'department'       => 'Information Technology',
    'degree'           => 'B.Tech',
    'batch_year'       => '2027',
    'cgpa'             => '7.00',
    'password'         => 'HTTPTest@123',
    'confirm_password' => 'HTTPTest@123',
], $jar);
$loc = location_of($resp);
test('Duplicate roll number → 302 back to register-student.php', $resp['code'] === 302 && strpos($loc, 'register-student.php') !== false, $loc);
$resp = http_request('GET', BASE . '/register-student.php', [], $jar);
test('Duplicate roll number error flash shown', strpos($resp['body'], 'roll number is already registered') !== false);

// Validation: password mismatch
$page = fetch_csrf(BASE . '/register-student.php', $jar);
$resp = http_request('POST', BASE . '/register-student.php', [
    'csrf_token'       => $page['token'],
    'first_name'       => 'Bad',
    'last_name'        => 'Pw',
    'email'            => 'bad.pw@' . $TEST_DOMAIN,
    'roll_number'      => 'HTT103',
    'department'       => 'Information Technology',
    'degree'           => 'B.Tech',
    'batch_year'       => '2027',
    'cgpa'             => '7.00',
    'password'         => 'HTTPTest@123',
    'confirm_password' => 'Different@456',
], $jar);
$resp = http_request('GET', BASE . '/register-student.php', [], $jar);
test('Password mismatch rejected with error flash', strpos($resp['body'], 'Passwords do not match') !== false);

// ==========================================================================
// 8. Company Registration (HTTP) + Pending Approval State
// ==========================================================================
section('8. Company Registration & Pending Approval State');
$jar  = new_jar();
$page = fetch_csrf(BASE . '/register-company.php', $jar);
test('register-company.php renders (HTTP 200)', $page['resp']['code'] === 200);

$newCompanyEmail = 'new.recruiter@' . $TEST_DOMAIN;
$resp = http_request('POST', BASE . '/register-company.php', [
    'csrf_token'       => $page['token'],
    'company_name'     => 'HTTP Test Solutions Pvt Ltd',
    'contact_person'   => 'Test Recruiter',
    'email'            => $newCompanyEmail,
    'industry'         => 'Information Technology',
    'location'         => 'Pune, India',
    'website'          => 'https://httptest-solutions.example.com',
    'password'         => 'HTTPTest@123',
    'confirm_password' => 'HTTPTest@123',
], $jar);
$loc = location_of($resp);
test('Valid company registration → 302 redirect', $resp['code'] === 302);
test('Registered company auto-logged-in to company/dashboard.php', strpos($loc, 'company/dashboard.php') !== false, $loc);

$resp = http_request('GET', $loc, [], $jar);
test('Company dashboard renders after registration', $resp['code'] === 200);
test('Pending-approval warning banner displayed', strpos($resp['body'], 'Account Pending Approval') !== false);
test('Pending status badge displayed', strpos($resp['body'], 'Pending Approval') !== false);

// DB verification: Decision 1 — approval_status must be 'pending'
$stmt = $db->prepare('SELECT c.*, u.email FROM companies c JOIN users u ON u.id = c.user_id WHERE u.email = ?');
$stmt->execute([$newCompanyEmail]);
$comp = $stmt->fetch();
test('Company row persisted in DB', (bool)$comp);
test('Decision 1: approval_status = pending in DB', ($comp['approval_status'] ?? '') === 'pending');

$resp = http_request('GET', BASE . '/logout.php', [], $jar);
test('New company logout works', $resp['code'] === 302);

// ==========================================================================
// 9. New Pending Company Can Log In (but sees pending state)
// ==========================================================================
section('9. Pending Company Re-Login');
$jar  = new_jar();
$page = fetch_csrf(BASE . '/login.php', $jar);
$resp = http_request('POST', BASE . '/login.php', [
    'csrf_token' => $page['token'],
    'email'      => $newCompanyEmail,
    'password'   => 'HTTPTest@123',
], $jar);
$loc = location_of($resp);
test('Pending company can log in (Decision 1)', $resp['code'] === 302 && strpos($loc, 'company/dashboard.php') !== false, $loc);
$resp = http_request('GET', $loc, [], $jar);
test('Pending company dashboard shows approval banner on re-login', strpos($resp['body'], 'Account Pending Approval') !== false);
$resp = http_request('GET', BASE . '/logout.php', [], $jar);
test('Pending company logout works', $resp['code'] === 302);

// ==========================================================================
// 10. Duplicate Company Email
// ==========================================================================
section('10. Duplicate Company Email');
$jar  = new_jar();
$page = fetch_csrf(BASE . '/register-company.php', $jar);
$resp = http_request('POST', BASE . '/register-company.php', [
    'csrf_token'       => $page['token'],
    'company_name'     => 'Duplicate Corp',
    'contact_person'   => 'Dup Person',
    'email'            => $newCompanyEmail,
    'industry'         => 'Information Technology',
    'location'         => 'Mumbai, India',
    'website'          => '',
    'password'         => 'HTTPTest@123',
    'confirm_password' => 'HTTPTest@123',
], $jar);
$loc = location_of($resp);
test('Duplicate company email → 302 back to register-company.php', $resp['code'] === 302 && strpos($loc, 'register-company.php') !== false, $loc);
$resp = http_request('GET', BASE . '/register-company.php', [], $jar);
test('Duplicate company email error flash shown', strpos($resp['body'], 'already exists') !== false);

// ==========================================================================
// 11. Logout / Session Termination Enforcement
// ==========================================================================
section('11. Session Termination Enforcement');
$jar  = new_jar();
$page = fetch_csrf(BASE . '/login.php', $jar);
http_request('POST', BASE . '/login.php', [
    'csrf_token' => $page['token'],
    'email'      => $STUDENT_EMAIL,
    'password'   => $ADMIN_PASS,
], $jar);
// Confirm logged in
$resp = http_request('GET', BASE . '/student/dashboard.php', [], $jar);
test('Session valid before logout (dashboard 200)', $resp['code'] === 200);
// Logout
$resp = http_request('GET', BASE . '/logout.php', [], $jar);
test('Logout returns 302 to login', $resp['code'] === 302);
// Old session must now be dead
$resp = http_request('GET', BASE . '/student/dashboard.php', [], $jar);
$loc  = location_of($resp);
test('Dashboard inaccessible after logout (redirected to login)', $resp['code'] === 302 && strpos($loc, 'login.php') !== false, $loc);
// Logout confirmation flash
$resp = http_request('GET', BASE . '/login.php?logged_out=1', [], $jar);
test('Sign-out confirmation flash shown', strpos($resp['body'], 'signed out successfully') !== false);

// ==========================================================================
// 12. Seeded Admin Account Integrity (post-suite)
// ==========================================================================
section('12. Seeded Admin Account Intact After All Tests');
$adminRow = $db->query("SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.email = '{$ADMIN_EMAIL}'")->fetch();
test('Admin account still exists', (bool)$adminRow);
test('Admin status still active', ($adminRow['status'] ?? '') === 'active');
test('Admin role unchanged', ($adminRow['role_name'] ?? '') === 'admin');
test('Admin password still verifies with seeded credential', $adminRow ? password_verify($ADMIN_PASS, $adminRow['password_hash']) : false);

// Fresh login round-trip to prove admin login still works end-to-end
$jar  = new_jar();
$page = fetch_csrf(BASE . '/login.php', $jar);
$resp = http_request('POST', BASE . '/login.php', [
    'csrf_token' => $page['token'],
    'email'      => $ADMIN_EMAIL,
    'password'   => $ADMIN_PASS,
], $jar);
test('Admin can still log in after full test suite', $resp['code'] === 302 && strpos(location_of($resp), 'admin/dashboard.php') !== false);
http_request('GET', BASE . '/logout.php', [], $jar);

// ==========================================================================
// CLEANUP — remove HTTP-test-created accounts
// ==========================================================================
section('Cleanup');
$db->exec("DELETE FROM users WHERE email LIKE '%@{$TEST_DOMAIN}%'");
$remaining = (int)$db->query("SELECT COUNT(*) FROM users WHERE email LIKE '%@{$TEST_DOMAIN}%'")->fetchColumn();
test('All HTTP test accounts removed from DB', $remaining === 0);
$userCount = (int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
test('User table restored to seeded count (7 rows)', $userCount === 7, "count={$userCount}");

cleanup_jars();

// ==========================================================================
// SUMMARY
// ==========================================================================
$total = $passed + $failed;
echo "\n";
echo "╔══════════════════════════════════════════════════════════════╗\n";
printf("║  Results: %d/%d passed  |  %d failed%s║\n",
    $passed, $total, $failed, str_repeat(' ', max(0, 22 - strlen((string)$passed) - strlen((string)$total) - strlen((string)$failed)))
);
echo "╚══════════════════════════════════════════════════════════════╝\n";
exit($failed > 0 ? 1 : 0);
