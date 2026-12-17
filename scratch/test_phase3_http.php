<?php
/**
 * CampusHire — Phase 3 HTTP End-to-End Test Suite
 * Drives the live Apache app: landing page, contact form, company profile
 * & logo upload, drive CRUD with Decision 1 guard, ownership protection,
 * and access control. Phase 2 auth regression is verified by re-running
 * scratch/test_auth_http.php separately.
 *
 * Usage: D:\xampp\php\php.exe scratch/test_phase3_http.php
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

function http_request(string $method, string $url, array $post = [], string &$cookieJar = null, $files = []): array {
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT        => 30,
    ];
    if ($cookieJar !== null) {
        $opts[CURLOPT_COOKIEFILE] = $cookieJar;
        $opts[CURLOPT_COOKIEJAR]  = $cookieJar;
    } else {
        $opts[CURLOPT_COOKIEFILE] = '';
    }
    if ($method === 'POST') {
        $opts[CURLOPT_POST] = true;
        if (!empty($files)) {
            // Multipart: $post values + CURLFile entries
            foreach ($files as $k => $f) $post[$k] = $f;
            $opts[CURLOPT_POSTFIELDS] = $post;
        } else {
            $opts[CURLOPT_POSTFIELDS] = http_build_query($post);
        }
    }
    curl_setopt_array($ch, $opts);
    $raw     = curl_exec($ch);
    $code    = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $hdrSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $err     = curl_error($ch);
    curl_close($ch);
    if ($raw === false) return ['code' => 0, 'headers' => '', 'body' => "CURL ERROR: {$err}"];
    return ['code' => $code, 'headers' => substr($raw, 0, $hdrSize), 'body' => substr($raw, $hdrSize)];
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
    return http_request('POST', BASE . '/login.php', [
        'csrf_token' => $page['token'], 'email' => $email, 'password' => $password,
    ], $jar);
}

function logout(string &$jar): void {
    http_request('GET', BASE . '/logout.php', [], $jar);
}

function new_jar(): string {
    $p = sys_get_temp_dir() . '/ph3_http_' . bin2hex(random_bytes(4)) . '.txt';
    file_put_contents($p, '');
    return $p;
}

echo "\n╔══════════════════════════════════════════════════════════════╗\n";
echo "║  CampusHire — Phase 3 HTTP End-to-End Test Suite            ║\n";
echo "╚══════════════════════════════════════════════════════════════╝\n";

$db = get_db();
$DOMAIN = 'ph3-http-test.dev';

// ── Pre-test cleanup ──
$db->exec("DELETE FROM users WHERE email LIKE '%@{$DOMAIN}%'");
$db->exec("DELETE FROM contact_messages WHERE email LIKE '%@{$DOMAIN}%'");
foreach (glob(ROOT . '/uploads/logos/logo_*') ?: [] as $f) @unlink($f);

// Seeded accounts (password Password@123)
$APPROVED_EMAIL = 'recruiter@techcorp.com';   // TechCorp — approved
$STUDENT_EMAIL  = 'aarav.sharma@college.edu';
$PASS = 'Password@123';

$driveFields = [
    'title' => 'HTTP Phase3 Drive Engineer',
    'job_type' => 'full_time',
    'description' => 'Drive created by the Phase 3 HTTP end-to-end suite.',
    'location' => 'Remote / Bengaluru',
    'salary_package' => 'INR 8.0 LPA',
    'vacancies' => '4',
    'min_cgpa' => '6.50',
    'max_backlogs' => '0',
    'deadline' => date('Y-m-d\TH:i', strtotime('+10 days')),
    'drive_date' => date('Y-m-d', strtotime('+16 days')),
];

// ==========================================================================
section('1. Landing Page');
$resp = http_request('GET', BASE . '/index.php');
test('index.php returns HTTP 200', $resp['code'] === 200, "code={$resp['code']}");
test('Hero headline present', strpos($resp['body'], 'Connecting talent with') !== false);
test('Placement statistics band present', strpos($resp['body'], 'lp-stats-band') !== false && strpos($resp['body'], 'Registered Students') !== false);
test('Featured drives section present', strpos($resp['body'], 'Latest placement drives') !== false);
test('Featured drives show seeded active drive (Associate SDE-1)', strpos($resp['body'], 'Associate Software Development Engineer') !== false);
test('Student CTA present', strpos($resp['body'], 'Create Student Account') !== false);
test('Company CTA present', strpos($resp['body'], 'Register Your Company') !== false);
test('Contact form present with CSRF', strpos($resp['body'], 'id="c_message"') !== false && strpos($resp['body'], 'csrf_token') !== false);

// ==========================================================================
section('2. Contact Form — Success & Validation');
$jar = new_jar();
$page = fetch_csrf(BASE . '/index.php', $jar);

// Invalid: missing fields / bad email / short message
$resp = http_request('POST', BASE . '/index.php', array_merge($page ? ['csrf_token' => $page['token']] : [], [
    'form' => 'contact', 'name' => '', 'email' => 'bad', 'subject' => '', 'message' => 'x',
]), $jar);
test('Invalid contact submission shows validation errors', strpos($resp['body'], 'required') !== false || strpos($resp['body'], 'valid email') !== false);

// Valid submission (follows redirect)
$resp = http_request('POST', BASE . '/index.php', [
    'csrf_token' => $page['token'], 'form' => 'contact',
    'name' => 'HTTP Tester', 'email' => "tester@{$DOMAIN}",
    'subject' => 'Phase 3 HTTP inquiry', 'message' => 'Valid end-to-end contact message body.',
], $jar);
test('Valid contact POST → 302 redirect', $resp['code'] === 302);
$resp = http_request('GET', BASE . '/index.php', [], $jar);
test('Success flash shown after contact submit', strpos($resp['body'], 'message has been sent') !== false);

$row = $db->query("SELECT * FROM contact_messages WHERE email = 'tester@{$DOMAIN}'")->fetch();
test('Contact message persisted to contact_messages', (bool)$row);
test('Contact message status = unread', ($row['status'] ?? '') === 'unread');

// ==========================================================================
section('3. Access Control — Guests & Wrong Roles');
$guestJar = new_jar();
foreach (['company/profile.php', 'company/drives.php', 'company/drive-create.php'] as $p) {
    $resp = http_request('GET', BASE . '/' . $p, [], $guestJar);
    test("Guest blocked from {$p} (redirect to login)", $resp['code'] === 302 && strpos(location_of($resp), 'login.php') !== false);
}

// Student must not reach company workspace
$sJar = new_jar();
login($STUDENT_EMAIL, $PASS, $sJar);
$resp = http_request('GET', BASE . '/company/drives.php', [], $sJar);
test('Student blocked from company/drives.php (bounced to own dashboard)', $resp['code'] === 302 && strpos(location_of($resp), 'student/dashboard.php') !== false);
$resp = http_request('GET', BASE . '/company/drive-create.php', [], $sJar);
test('Student blocked from company/drive-create.php', $resp['code'] === 302 && strpos(location_of($resp), 'student/dashboard.php') !== false);
logout($sJar);

// ==========================================================================
section('4. Company Profile — View & Update (Approved Company)');
$aJar = new_jar();
$resp = login($APPROVED_EMAIL, $PASS, $aJar);
test('Approved company (TechCorp) logs in', $resp['code'] === 302 && strpos(location_of($resp), 'company/dashboard.php') !== false);

$resp = http_request('GET', BASE . '/company/profile.php', [], $aJar);
test('Profile page renders 200', $resp['code'] === 200);
test('Profile shows current company name', strpos($resp['body'], 'TechCorp Solutions') !== false);
test('Approved company sees NO pending banner on profile', strpos($resp['body'], 'Account Pending Approval') === false);

// Update profile
$page = fetch_csrf(BASE . '/company/profile.php', $aJar);
$resp = http_request('POST', BASE . '/company/profile.php', [
    'csrf_token' => $page['token'], 'form' => 'profile',
    'name' => 'TechCorp Solutions Updated', 'industry' => 'IT & Software',
    'website' => 'https://techcorp-demo.com', 'location' => 'Bengaluru, Karnataka',
    'contact_person' => 'Vikram Malhotra', 'contact_phone' => '+91 9876543210',
    'description' => 'Updated by Phase 3 HTTP suite.',
], $aJar);
test('Profile update → 302 redirect', $resp['code'] === 302, location_of($resp));
$resp = http_request('GET', BASE . '/company/profile.php', [], $aJar);
test('Success flash after profile update', strpos($resp['body'], 'updated successfully') !== false);
test('Updated name rendered on page', strpos($resp['body'], 'TechCorp Solutions Updated') !== false);

$row = $db->query("SELECT name, description FROM companies WHERE user_id = 2")->fetch();
test('Profile update persisted in DB', ($row['name'] ?? '') === 'TechCorp Solutions Updated');

// Restore seeded name
$db->exec("UPDATE companies SET name = 'TechCorp Solutions', description = 'Global enterprise software company specializing in distributed systems, fintech services, and cloud engineering solutions.' WHERE user_id = 2");

// Invalid profile update (empty name)
$page = fetch_csrf(BASE . '/company/profile.php', $aJar);
$resp = http_request('POST', BASE . '/company/profile.php', [
    'csrf_token' => $page['token'], 'form' => 'profile',
    'name' => '', 'industry' => '', 'website' => '', 'location' => '',
    'contact_person' => '', 'contact_phone' => '', 'description' => '',
], $aJar);
test('Profile update with empty name rejected', strpos($resp['body'], 'Company name is required') !== false);

// ==========================================================================
section('5. Logo Upload — Valid & Invalid');
$pngFile = sys_get_temp_dir() . '/ph3_real_logo.png';
file_put_contents($pngFile, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
$txtFile = sys_get_temp_dir() . '/ph3_fake_logo.png';
file_put_contents($txtFile, 'plain text pretending to be an image');

// Invalid: text content with .png extension → MIME rejection
$page = fetch_csrf(BASE . '/company/profile.php', $aJar);
$resp = http_request('POST', BASE . '/company/profile.php', [
    'csrf_token' => $page['token'], 'form' => 'logo',
], $aJar, ['logo' => new CURLFile($txtFile, 'image/png', 'fake.png')]);
test('Fake image (text bytes) rejected', strpos($resp['body'], 'not a valid image') !== false);
$row = $db->query('SELECT logo_path FROM companies WHERE user_id = 2')->fetch();
test('No logo_path stored after rejected upload', empty($row['logo_path']));

// Valid PNG upload
$page = fetch_csrf(BASE . '/company/profile.php', $aJar);
$resp = http_request('POST', BASE . '/company/profile.php', [
    'csrf_token' => $page['token'], 'form' => 'logo',
], $aJar, ['logo' => new CURLFile($pngFile, 'image/png', 'logo.png')]);
$resp = http_request('GET', BASE . '/company/profile.php', [], $aJar);
test('Valid PNG logo upload succeeds (flash)', strpos($resp['body'], 'logo updated successfully') !== false);

$row = $db->query('SELECT logo_path FROM companies WHERE user_id = 2')->fetch();
test('logo_path stored in DB', (bool)($row['logo_path'] ?? '') && strpos($row['logo_path'], 'uploads/logos/') === 0, $row['logo_path'] ?? '');
test('Logo file exists on disk', is_file(ROOT . '/' . ($row['logo_path'] ?? 'x')));
test('Logo file is served with HTTP 200', http_request('GET', BASE . '/' . $row['logo_path'])['code'] === 200);

// ==========================================================================
section('6. Approved Company — Drive Create / Publish / Edit');
$page = fetch_csrf(BASE . '/company/drive-create.php', $aJar);
test('drive-create.php renders 200', $page['resp']['code'] === 200);
test('Approved company sees Publish button', strpos($page['resp']['body'], 'Publish Drive') !== false);

$resp = http_request('POST', BASE . '/company/drive-create.php', array_merge(
    ['csrf_token' => $page['token'], 'action' => 'publish'],
    $driveFields,
    [
        'allowed_departments' => ['Computer Science & Engineering', 'Information Technology'],
        'eligible_batch_years' => ['2026', '2027'],
    ]
), $aJar);
test('Approved company publish POST → 302 to drives list', $resp['code'] === 302 && strpos(location_of($resp), 'company/drives.php') !== false);
$resp = http_request('GET', BASE . '/company/drives.php', [], $aJar);
test('Publish success flash shown', strpos($resp['body'], 'published successfully') !== false);
test('New drive listed', strpos($resp['body'], 'HTTP Phase3 Drive Engineer') !== false);

$jobRow = $db->query("SELECT * FROM jobs WHERE title = 'HTTP Phase3 Drive Engineer' ORDER BY id DESC LIMIT 1")->fetch();
test('Drive persisted with status active', ($jobRow['status'] ?? '') === 'active');
test('Drive departments stored comma-separated', ($jobRow['allowed_departments'] ?? '') === 'Computer Science & Engineering,Information Technology');
$testJobId = (int)$jobRow['id'];

// Edit the drive
$page = fetch_csrf(BASE . "/company/drive-edit.php?id={$testJobId}", $aJar);
test('drive-edit.php renders 200 for own drive', $page['resp']['code'] === 200);
test('Edit form pre-filled with current title', strpos($page['resp']['body'], 'HTTP Phase3 Drive Engineer') !== false);

$resp = http_request('POST', BASE . "/company/drive-edit.php?id={$testJobId}", array_merge(
    ['csrf_token' => $page['token'], 'action' => 'publish'],
    $driveFields, ['title' => 'HTTP Phase3 Drive Engineer v2'],
    ['allowed_departments' => ['Computer Science & Engineering'], 'eligible_batch_years' => ['2026']]
), $aJar);
test('Drive edit POST → 302', $resp['code'] === 302);
$row = $db->prepare('SELECT title FROM jobs WHERE id = ?');
$row->execute([$testJobId]);
test('Edit persisted in DB', $row->fetchColumn() === 'HTTP Phase3 Drive Engineer v2');

// ==========================================================================
section('7. Pending Company — Registration, Draft, Publish Rejection');
// Register a brand-new company via HTTP (starts pending per Decision 1)
$pJar = new_jar();
$page = fetch_csrf(BASE . '/register-company.php', $pJar);
$resp = http_request('POST', BASE . '/register-company.php', [
    'csrf_token' => $page['token'],
    'company_name' => 'Phase3 HTTP Pending Corp',
    'contact_person' => 'Pending Recruiter',
    'email' => "pending.corp@{$DOMAIN}",
    'industry' => 'Information Technology', 'location' => 'Noida',
    'website' => '', 'password' => 'Pending@12345', 'confirm_password' => 'Pending@12345',
], $pJar);
test('New company registration → auto-login to dashboard', $resp['code'] === 302 && strpos(location_of($resp), 'company/dashboard.php') !== false);

$resp = http_request('GET', BASE . '/company/dashboard.php', [], $pJar);
test('Pending banner visible on dashboard', strpos($resp['body'], 'Account Pending Approval') !== false);
$resp = http_request('GET', BASE . '/company/profile.php', [], $pJar);
test('Pending banner visible on profile page', strpos($resp['body'], 'Account Pending Approval') !== false);
$resp = http_request('GET', BASE . '/company/drives.php', [], $pJar);
test('Pending banner visible on drives page', strpos($resp['body'], 'Account Pending Approval') !== false);

$page = fetch_csrf(BASE . '/company/drive-create.php', $pJar);
test('Pending company sees draft-only notice on create form', strpos($page['resp']['body'], 'Save as Draft') !== false);
test('Pending company does NOT see Publish button', strpos($page['resp']['body'], 'Publish Drive') === false);

// Attempt publish anyway (server-side Decision 1 guard)
$resp = http_request('POST', BASE . '/company/drive-create.php', array_merge(
    ['csrf_token' => $page['token'], 'action' => 'publish'],
    $driveFields,
    ['allowed_departments' => ['Information Technology'], 'eligible_batch_years' => ['2027']]
), $pJar);
test('Decision 1: pending company publish rejected server-side', strpos($resp['body'], 'pending approval') !== false);

$pendJobs = $db->query("SELECT COUNT(*) FROM jobs j JOIN companies c ON c.id = j.company_id WHERE c.name = 'Phase3 HTTP Pending Corp'")->fetchColumn();
test('No drive created from rejected publish', (int)$pendJobs === 0);

// Draft creation succeeds
$page = fetch_csrf(BASE . '/company/drive-create.php', $pJar);
$resp = http_request('POST', BASE . '/company/drive-create.php', array_merge(
    ['csrf_token' => $page['token'], 'action' => 'draft'],
    $driveFields, ['title' => 'Pending Corp Draft Drive'],
    ['allowed_departments' => ['Information Technology'], 'eligible_batch_years' => ['2027']]
), $pJar);
test('Pending company draft POST → 302', $resp['code'] === 302);
$row = $db->query("SELECT j.* FROM jobs j JOIN companies c ON c.id = j.company_id WHERE c.name = 'Phase3 HTTP Pending Corp'")->fetch();
test('Draft persisted with status draft', ($row['status'] ?? '') === 'draft');
$pendingJobId = (int)($row['id'] ?? 0);

// Landing page must NOT show the pending company's draft
$resp = http_request('GET', BASE . '/index.php');
test('Landing featured drives exclude draft', strpos($resp['body'], 'Pending Corp Draft Drive') === false);

// Ownership: pending company cannot edit TechCorp's published drive
$page = fetch_csrf(BASE . '/company/drives.php', $pJar);
$resp = http_request('GET', BASE . "/company/drive-edit.php?id={$testJobId}", [], $pJar);
test('Ownership: foreign drive edit page redirects away', $resp['code'] === 302 && strpos(location_of($resp), 'company/drives.php') !== false);
$resp = http_request('POST', BASE . "/company/drive-edit.php?id={$testJobId}", [
    'csrf_token' => $page['token'], 'action' => 'draft', 'title' => 'HIJACK',
], $pJar);
$row = $db->prepare('SELECT title FROM jobs WHERE id = ?');
$row->execute([$testJobId]);
test('Ownership: foreign drive POST cannot modify drive', $row->fetchColumn() !== 'HIJACK');

// Pending company close/delete attempts on foreign drive
$resp = http_request('POST', BASE . '/company/drives.php', [
    'csrf_token' => $page['token'], 'job_id' => $testJobId, 'row_action' => 'delete',
], $pJar);
$row->execute([$testJobId]);
test('Ownership: foreign delete leaves drive intact', (bool)$row->fetchColumn());

// ==========================================================================
section('8. Drive Close, Delete & Validation');
// Invalid drive input
$aPage = fetch_csrf(BASE . '/company/drive-create.php', $aJar);
$resp = http_request('POST', BASE . '/company/drive-create.php', array_merge(
    ['csrf_token' => $aPage['token'], 'action' => 'draft'],
    $driveFields, ['title' => '', 'vacancies' => '0'],
    ['allowed_departments' => [], 'eligible_batch_years' => []]
), $aJar);
test('Invalid drive input shows validation errors', strpos($resp['body'], 'Please fix the following') !== false);

// Close the v2 drive
$aPage = fetch_csrf(BASE . '/company/drives.php', $aJar);
$resp = http_request('POST', BASE . '/company/drives.php', [
    'csrf_token' => $aPage['token'], 'job_id' => $testJobId, 'row_action' => 'close',
], $aJar);
$row = $db->prepare('SELECT status FROM jobs WHERE id = ?');
$row->execute([$testJobId]);
test('Close action → status closed', $row->fetchColumn() === 'closed');
test('Closed drive no longer on landing page', strpos(http_request('GET', BASE . '/index.php')['body'], 'HTTP Phase3 Drive Engineer') === false);

// Delete the closed drive (has no applications)
$aPage = fetch_csrf(BASE . '/company/drives.php', $aJar);
$resp = http_request('POST', BASE . '/company/drives.php', [
    'csrf_token' => $aPage['token'], 'job_id' => $testJobId, 'row_action' => 'delete',
], $aJar);
$row->execute([$testJobId]);
test('Delete action removes drive', $row->fetchColumn() === false);

// ==========================================================================
section('9. Phase 2 Auth Regression (spot checks)');
$resp = http_request('GET', BASE . '/login.php');
test('login.php still 200', $resp['code'] === 200);
logout($aJar);
$resp = http_request('GET', BASE . '/company/dashboard.php', [], $aJar);
test('Logout still kills company session', $resp['code'] === 302 && strpos(location_of($resp), 'login.php') !== false);

$adminJar = new_jar();
$resp = login('admin@campushire.edu', $PASS, $adminJar);
test('Admin login still works', $resp['code'] === 302 && strpos(location_of($resp), 'admin/dashboard.php') !== false);
logout($adminJar);

// ==========================================================================
section('Cleanup');
$db->exec("DELETE FROM users WHERE email LIKE '%@{$DOMAIN}%'");
$db->exec("DELETE FROM contact_messages WHERE email LIKE '%@{$DOMAIN}%'");
$db->exec("DELETE FROM companies WHERE name = 'Phase3 HTTP Pending Corp'");
$db->exec("UPDATE companies SET logo_path = NULL WHERE user_id = 2");
foreach (glob(ROOT . '/uploads/logos/logo_*') ?: [] as $f) @unlink($f);

$users = (int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
$jobs  = (int)$db->query('SELECT COUNT(*) FROM jobs')->fetchColumn();
test('users restored to 7 rows', $users === 7, "count={$users}");
test('jobs restored to 3 rows', $jobs === 3, "count={$jobs}");

@unlink($pngFile); @unlink($txtFile);
foreach (glob(sys_get_temp_dir() . '/ph3_http_*.txt') ?: [] as $f) @unlink($f);

$total = $passed + $failed;
echo "\n╔══════════════════════════════════════════════════════════════╗\n";
printf("║  Results: %d/%d passed  |  %d failed%s║\n", $passed, $total, $failed,
    str_repeat(' ', max(0, 22 - strlen((string)$passed) - strlen((string)$total) - strlen((string)$failed))));
echo "╚══════════════════════════════════════════════════════════════╝\n";
exit($failed > 0 ? 1 : 0);
