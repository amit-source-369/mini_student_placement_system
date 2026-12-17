<?php
/**
 * CampusHire — Hardening HTTP End-to-End Test Suite
 * Drives every new hardening feature over Apache: interview views,
 * settings/change-password, Decision 5 reset flow, notifications,
 * discovery search/filters + job details, applicant search/details,
 * admin mutations, avatar upload, privacy/terms, dashboards.
 * Isolated accounts; seeded rows snapshot-verified; full cleanup.
 *
 * Usage: D:\xampp\php\php.exe scratch/test_hardening_http.php
 */

define('ROOT', dirname(__DIR__));
define('BASE', 'http://localhost/student-placement-system');

require_once ROOT . '/config/config.php';
require_once ROOT . '/config/database.php';
require_once ROOT . '/config/helpers.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/includes/mail.php';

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
    $p = sys_get_temp_dir() . '/hdnh_' . bin2hex(random_bytes(4)) . '.txt';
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
/** Resolve the raw reset token for the newest unused row via outbox-hash matching. */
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

echo "\n╔══════════════════════════════════════════════════════════════╗\n";
echo "║  CampusHire — Hardening HTTP End-to-End Test Suite          ║\n";
echo "╚══════════════════════════════════════════════════════════════╝\n";

$db = get_db();
$maxAppId = (int)$db->query('SELECT COALESCE(MAX(id),0) FROM applications')->fetchColumn();
$maxIvId  = (int)$db->query('SELECT COALESCE(MAX(id),0) FROM interviews')->fetchColumn();
$DOMAIN   = 'hdn-http-test.dev';
$PASS     = 'Password@123';

$TECH = 'recruiter@techcorp.com';
$JOB1 = 1; // TechCorp SDE-1 — CSE/IT, 2026, CGPA 7.50, 0 backlogs (active)

$db->exec("DELETE FROM users WHERE email LIKE '%@{$DOMAIN}%'");
$db->exec("DELETE FROM password_resets WHERE email LIKE '%@{$DOMAIN}%'");
foreach (glob(ROOT . '/storage/mail/*.txt') ?: [] as $f) @unlink($f);

// Register isolated student S1 (CSE, eligible for JOB1) via HTTP
$hJar = new_jar();
$page = fetch_csrf(BASE . '/register-student.php', $hJar);
http_request('POST', BASE . '/register-student.php', [
    'csrf_token' => $page['token'], 'first_name' => 'Hard', 'last_name' => 'En',
    'email' => "s1@{$DOMAIN}", 'roll_number' => 'HDNH01', 'department' => 'Computer Science & Engineering',
    'degree' => 'B.Tech', 'batch_year' => '2026', 'cgpa' => '8.5',
    'password' => 'Hard@12345', 'confirm_password' => 'Hard@12345',
], $hJar);
$s1UserId = (int)$db->query("SELECT id FROM users WHERE email = 's1@{$DOMAIN}'")->fetchColumn();
file_put_contents(ROOT . '/uploads/resumes/hdnh_s1.pdf', '%PDF-1.4 hdn s1 resume');
$db->prepare("UPDATE students SET resume_path = 'uploads/resumes/hdnh_s1.pdf' WHERE user_id = ?")->execute([$s1UserId]);
$s1StudentId = (int)$db->query("SELECT id FROM students WHERE user_id = {$s1UserId}")->fetchColumn();

// S1 applies to JOB1 (TechCorp shortlists + schedules an interview so the
// student interview view has data)
$h = new_jar();
login("s1@{$DOMAIN}", 'Hard@12345', $h);
http_request('POST', BASE . '/student/jobs.php', [
    'csrf_token' => fetch_csrf(BASE . '/student/jobs.php', $h)['token'],
    'form' => 'apply', 'job_id' => $JOB1,
], $h);
$appId = (int)$db->query("SELECT id FROM applications WHERE job_id = {$JOB1} AND student_id = {$s1StudentId}")->fetchColumn();

$t = new_jar();
login($TECH, $PASS, $t);
http_request('POST', BASE . '/company/applicants.php', ['csrf_token' => fetch_csrf(BASE . '/company/applicants.php', $t)['token'], 'form' => 'shortlist', 'application_id' => $appId], $t);
http_request('POST', BASE . '/company/applicants.php', [
    'csrf_token' => fetch_csrf(BASE . '/company/applicants.php', $t)['token'],
    'form' => 'schedule', 'application_id' => $appId,
    'round_name' => 'Technical Round 1', 'round_order' => '1',
    'scheduled_at' => date('Y-m-d\TH:i', strtotime('+2 days')),
    'mode' => 'online', 'venue_or_link' => 'https://meet.example.com/hdn', 'duration_minutes' => '45',
], $t);

// ==========================================================================
section('1. Interview Views & Dead-Link Fix');
$resp = http_request('GET', BASE . '/student/interviews.php', [], $h);
test('student/interviews.php renders 200 (dead link fixed)', $resp['code'] === 200);
test('Student sees own interview (round, company, link)', strpos($resp['body'], 'Technical Round 1') !== false && strpos($resp['body'], 'TechCorp') !== false && strpos($resp['body'], 'meet.example.com/hdn') !== false);

$a = new_jar();
login('admin@campushire.edu', $PASS, $a);
$resp = http_request('GET', BASE . '/admin/interviews.php', [], $a);
test('admin/interviews.php renders 200 (dead link fixed)', $resp['code'] === 200);
test('Admin monitor shows student + company + drive', strpos($resp['body'], 'Hard En') !== false && strpos($resp['body'], 'TechCorp') !== false);

$g = new_jar();
$resp = http_request('GET', BASE . '/student/interviews.php', [], $g);
test('Guest blocked from student interviews', $resp['code'] === 302 && strpos(location_of($resp), 'login.php') !== false);
$resp = http_request('GET', BASE . '/admin/interviews.php', [], $g);
test('Guest blocked from admin interviews', $resp['code'] === 302 && strpos(location_of($resp), 'login.php') !== false);
$c = new_jar();
login($TECH, $PASS, $c);
$resp = http_request('GET', BASE . '/student/interviews.php', [], $c);
test('Company blocked from student interviews (role bounce)', $resp['code'] === 302 && strpos(location_of($resp), 'company/dashboard.php') !== false);
logout($c);

// ==========================================================================
section('2. Settings — Change Password (student, over HTTP)');
$resp = http_request('POST', BASE . '/student/settings.php', [
    'csrf_token' => fetch_csrf(BASE . '/student/settings.php', $h)['token'],
    'form' => 'change_password',
    'current_password' => 'WrongOld@1', 'new_password' => 'Changed@456', 'confirm_password' => 'Changed@456',
], $h);
test('Wrong current password rejected (error rendered)', strpos($resp['body'], 'incorrect') !== false);

$resp = http_request('POST', BASE . '/student/settings.php', [
    'csrf_token' => fetch_csrf(BASE . '/student/settings.php', $h)['token'],
    'form' => 'change_password',
    'current_password' => 'Hard@12345', 'new_password' => 'Changed@456', 'confirm_password' => 'Diff@45678',
], $h);
test('Mismatched confirmation rejected (error rendered)', strpos($resp['body'], 'do not match') !== false);

$resp = http_request('POST', BASE . '/student/settings.php', [
    'csrf_token' => str_repeat('b', 64), 'form' => 'change_password',
    'current_password' => 'Hard@12345', 'new_password' => 'Changed@456', 'confirm_password' => 'Changed@456',
], $h);
$landed = follow(BASE . '/student/settings.php', $h);
test('Change password with invalid CSRF rejected', strpos($landed['body'], 'Security token mismatch') !== false);

$resp = http_request('POST', BASE . '/student/settings.php', [
    'csrf_token' => fetch_csrf(BASE . '/student/settings.php', $h)['token'],
    'form' => 'change_password',
    'current_password' => 'Hard@12345', 'new_password' => 'Changed@456', 'confirm_password' => 'Changed@456',
], $h);
$landed = follow(BASE . '/student/settings.php', $h);
test('Change password succeeds (flash)', strpos($landed['body'], 'Password updated successfully') !== false);

$old = new_jar();
$resp = login("s1@{$DOMAIN}", 'Hard@12345', $old);
test('Old password login rejected (flash)', $resp['code'] === 302 && strpos(location_of($resp), 'login.php') !== false);
$landed = follow(BASE . '/login.php', $old);
test('Old password error flash shown', strpos($landed['body'], 'Invalid email address or password') !== false);
$n = new_jar();
$resp = login("s1@{$DOMAIN}", 'Changed@456', $n);
test('New password login works', $resp['code'] === 302 && strpos(location_of($resp), 'student/dashboard.php') !== false);
logout($n);

// Company + admin settings render & function
$c = new_jar();
login($TECH, $PASS, $c);
$resp = http_request('GET', BASE . '/company/settings.php', [], $c);
test('company/settings.php renders 200', $resp['code'] === 200);
logout($c);
$resp = http_request('GET', BASE . '/admin/settings.php', [], $a);
test('admin/settings.php renders 200', $resp['code'] === 200);

// ==========================================================================
section('3. Decision 5 — Password Reset over HTTP');
logout($h);
$g = new_jar();
$page = fetch_csrf(BASE . '/forgot-password.php', $g);
$resp = http_request('POST', BASE . '/forgot-password.php', [
    'csrf_token' => $page['token'], 'form' => 'forgot', 'email' => "ghost@{$DOMAIN}",
], $g);
$landed = follow(BASE . '/forgot-password.php', $g);
test('Unknown email: neutral success flash (no enumeration)', strpos($landed['body'], 'If an account exists') !== false);

$resp = http_request('POST', BASE . '/forgot-password.php', [
    'csrf_token' => fetch_csrf(BASE . '/forgot-password.php', $g)['token'],
    'form' => 'forgot', 'email' => "s1@{$DOMAIN}",
], $g);
$rawToken = h_latest_raw_token($db, "s1@{$DOMAIN}");
test('Reset link delivered to local outbox', $rawToken !== '');

$resp = http_request('GET', BASE . "/reset-password.php?token={$rawToken}&email=" . urlencode("s1@{$DOMAIN}"), [], $g);
test('reset-password.php renders form for valid token', $resp['code'] === 200 && strpos($resp['body'], 'name="new_password"') !== false);

$resp = http_request('POST', BASE . '/reset-password.php', [
    'csrf_token' => fetch_csrf(BASE . "/reset-password.php?token={$rawToken}&email=" . urlencode("s1@{$DOMAIN}"), $g)['token'],
    'form' => 'reset', 'token' => $rawToken, 'email' => "s1@{$DOMAIN}",
    'new_password' => 'Reset@789', 'confirm_password' => 'Reset@789',
], $g);
$landed = follow(BASE . '/login.php', $g);
test('Reset success flash on login page', strpos($landed['body'], 'Password reset successfully') !== false);

$n = new_jar();
$resp = login("s1@{$DOMAIN}", 'Reset@789', $n);
test('Login with reset password works', $resp['code'] === 302 && strpos(location_of($resp), 'student/dashboard.php') !== false);
logout($n);

// Single-use: reusing the link shows invalid/used
$g2 = new_jar();
$resp = http_request('GET', BASE . "/reset-password.php?token={$rawToken}&email=" . urlencode("s1@{$DOMAIN}"), [], $g2);
test('Used token link shows not-usable state', strpos($resp['body'], 'already been used') !== false || strpos($resp['body'], 'not usable') !== false);

// Invalid token
$resp = http_request('GET', BASE . '/reset-password.php?token=' . str_repeat('e', 64) . '&email=' . urlencode("s1@{$DOMAIN}"), [], $g2);
test('Invalid token rejected on reset page', strpos($resp['body'], 'invalid') !== false);

// ==========================================================================
section('4. Notifications over HTTP');
// Re-login S1 (jar was logged out for the reset flow) with the reset password
$h = new_jar();
login("s1@{$DOMAIN}", 'Reset@789', $h);
// S1 has notifications from apply + shortlist + interview (real events)
$resp = http_request('GET', BASE . '/student/notifications.php', [], $h);
test('student/notifications.php renders 200 with events', $resp['code'] === 200 && strpos($resp['body'], 'Application submitted') !== false && strpos($resp['body'], 'Interview scheduled') !== false);

$notif = $db->query("SELECT n.id, n.is_read FROM notifications n WHERE n.user_id = {$s1UserId} AND n.title = 'Application submitted' LIMIT 1")->fetch();
$notifId = (int)$notif['id'];

// Foreign user cannot mark S1's notification (owner check) — use admin jar
$resp = http_request('POST', BASE . '/admin/notifications.php', [
    'csrf_token' => fetch_csrf(BASE . '/admin/notifications.php', $a)['token'],
    'form' => 'mark_read', 'notification_id' => $notifId,
], $a);
$row = $db->query("SELECT is_read FROM notifications WHERE id = {$notifId}")->fetch();
test('Cross-user mark-read has no effect', (int)$row['is_read'] === 0);

// Owner marks read
$resp = http_request('POST', BASE . '/student/notifications.php', [
    'csrf_token' => fetch_csrf(BASE . '/student/profile.php', $h)['token'],
    'form' => 'mark_read', 'notification_id' => $notifId,
], $h);
$row = $db->query("SELECT is_read FROM notifications WHERE id = {$notifId}")->fetch();
test('Owner marks notification read', (int)$row['is_read'] === 1);

// Company approval event → company notification
$page = fetch_csrf(BASE . '/register-company.php', new_jar());
$pJar = $page ? new_jar() : new_jar();
$page = fetch_csrf(BASE . '/register-company.php', $pJar);
http_request('POST', BASE . '/register-company.php', [
    'csrf_token' => $page['token'], 'company_name' => 'HDN HTTP Corp', 'contact_person' => 'R',
    'email' => "co@{$DOMAIN}", 'industry' => 'IT', 'location' => '', 'website' => '',
    'password' => 'Co@123456', 'confirm_password' => 'Co@123456',
], $pJar);
$coUserId = (int)$db->query("SELECT u.id FROM companies c JOIN users u ON u.id = c.user_id WHERE c.name = 'HDN HTTP Corp'")->fetchColumn();
$coId2 = (int)$db->query("SELECT id FROM companies WHERE name = 'HDN HTTP Corp'")->fetchColumn();

http_request('POST', BASE . '/admin/companies.php', [
    'csrf_token' => fetch_csrf(BASE . '/admin/companies.php', $a)['token'],
    'form' => 'approve', 'company_id' => $coId2,
], $a);
$notif = $db->query("SELECT COUNT(*) FROM notifications WHERE user_id = {$coUserId} AND title = 'Company account approved'")->fetchColumn();
test('Company approval event notified the company', (int)$notif === 1);
$resp = http_request('GET', BASE . '/company/notifications.php', [], $pJar);
test('company/notifications.php renders 200 with approval notice', $resp['code'] === 200 && strpos($resp['body'], 'Company account approved') !== false);

// ==========================================================================
section('5. Discovery Search / Filters / Details');
logout($pJar); logout($a);
$h2 = new_jar();
login("s1@{$DOMAIN}", 'Reset@789', $h2);

$resp = http_request('GET', BASE . '/student/jobs.php?q=Associate', [], $h2);
test('Search q=Associate finds seeded SDE drive', $resp['code'] === 200 && strpos($resp['body'], 'Associate Software Development Engineer') !== false);
$resp = http_request('GET', BASE . '/student/jobs.php?q=zzznomatchzzz', [], $h2);
test('Search no-match shows empty state', strpos($resp['body'], 'No active placement drives') !== false);
$resp = http_request('GET', BASE . '/student/jobs.php?job_type=internship', [], $h2);
test('Job-type filter excludes full_time drives', $resp['code'] === 200 && strpos($resp['body'], 'Associate Software Development Engineer') === false);
$resp = http_request('GET', BASE . '/student/jobs.php?min_lpa=10', [], $h2);
test('Salary filter keeps ≥10 LPA drives (12 LPA seeded)', strpos($resp['body'], 'Associate Software Development Engineer') !== false);
$resp = http_request('GET', BASE . '/student/jobs.php?eligibility=eligible', [], $h2);
test('Eligible-only filter works (S1 eligible for seeded drives)', strpos($resp['body'], '>Eligible</span>') !== false);
$resp = http_request('GET', BASE . '/student/jobs.php?company_id=1', [], $h2);
test('Company filter shows TechCorp drives only (no Apex drive cards)', strpos($resp['body'], 'Cloud Operations & DevOps Intern') === false);

// Job details page
$resp = http_request('GET', BASE . '/student/job-details.php?id=' . $JOB1, [], $h2);
test('job-details renders 200 with full description', $resp['code'] === 200 && strpos($resp['body'], 'resilient microservices') !== false);
test('Details show eligibility criteria + applied state', strpos($resp['body'], 'CGPA ≥ 7.50') !== false && strpos($resp['body'], 'Track Application') !== false);
$resp = http_request('GET', BASE . '/student/job-details.php?id=999999', [], $h2);
test('Unknown drive id → friendly not-found card', strpos($resp['body'], 'Drive not found') !== false);

// Apply from details page
$resp = http_request('POST', BASE . '/student/job-details.php?id=' . $JOB1, [
    'csrf_token' => fetch_csrf(BASE . '/student/profile.php', $h2)['token'],
    'form' => 'apply',
], $h2);
$landed = follow(BASE . '/student/job-details.php?id=' . $JOB1, $h2);
test('Apply from details page rejected (already applied from §setup)', strpos($landed['body'], 'already applied') !== false);

// No eligibility bypass: rohan (ECE) POSTs apply directly to details page — engine refuses
$rJar = new_jar();
login('rohan.verma@college.edu', $PASS, $rJar);
$resp = http_request('POST', BASE . '/student/job-details.php?id=' . $JOB1, [
    'csrf_token' => fetch_csrf(BASE . '/student/profile.php', $rJar)['token'],
    'form' => 'apply',
], $rJar);
$landed = follow(BASE . '/student/job-details.php?id=' . $JOB1, $rJar);
test('No eligibility bypass via details POST (rohan ineligible)', strpos($landed['body'], 'not eligible') !== false || strpos($landed['body'], 'not accepting') !== false || strpos($landed['body'], 'upload your resume') !== false);
logout($rJar);

// ==========================================================================
section('6. Applicant Search / Filters / Details');
$resp = http_request('GET', BASE . '/company/applicants.php?q=HDNH01', [], $t);
test('Applicant search q over HTTP', $resp['code'] === 200 && strpos($resp['body'], 'HDNH01') !== false);
$resp = http_request('GET', BASE . '/company/applicants.php?status=shortlisted', [], $t);
test('Status filter over HTTP shows shortlisted applicant', strpos($resp['body'], 'HDNH01') !== false);
$resp = http_request('GET', BASE . '/company/applicants.php?status=withdrawn', [], $t);
test('Status filter excludes others', strpos($resp['body'], 'HDNH01') === false);

$resp = http_request('GET', BASE . '/company/applicant-details.php?id=' . $appId, [], $t);
test('Applicant details renders 200 with profile + interview history', $resp['code'] === 200 && strpos($resp['body'], 'HDNH01') !== false && strpos($resp['body'], 'Technical Round 1') !== false);

// Foreign company cannot view
$ap = new_jar();
login('careers@apexcloud.io', $PASS, $ap);
$resp = http_request('GET', BASE . '/company/applicant-details.php?id=' . $appId, [], $ap);
test('Foreign company applicant-details → not found', strpos($resp['body'], 'not found among your company drives') !== false);
logout($ap);

// ==========================================================================
section('7. Admin Mutations over HTTP');
$a = new_jar();
login('admin@campushire.edu', $PASS, $a);
// Student add
$resp = http_request('POST', BASE . '/admin/student-add.php', [
    'csrf_token' => fetch_csrf(BASE . '/admin/student-add.php', $a)['token'],
    'form' => 'add_student',
    'first_name' => 'Admin', 'last_name' => 'Made', 'email' => "adm@{$DOMAIN}",
    'roll_number' => 'HDNH02', 'department' => 'Mechanical Engineering', 'degree' => 'B.Tech',
    'batch_year' => '2027', 'cgpa' => '7.5', 'password' => 'Admin@12345',
], $a);
test('Admin student-add POST succeeds (redirect)', $resp['code'] === 302);
$admUid = (int)$db->query("SELECT id FROM users WHERE email = 'adm@{$DOMAIN}'")->fetchColumn();
$n = new_jar();
$resp = login("adm@{$DOMAIN}", 'Admin@12345', $n);
test('Admin-created student can log in', $resp['code'] === 302 && strpos(location_of($resp), 'student/dashboard.php') !== false);
logout($n);
$admStudentId = (int)$db->query("SELECT id FROM students WHERE user_id = {$admUid}")->fetchColumn();

// Student edit
$resp = http_request('POST', BASE . '/admin/student-details.php?id=' . $admStudentId, [
    'csrf_token' => fetch_csrf(BASE . '/admin/student-details.php?id=' . $admStudentId, $a)['token'],
    'form' => 'edit_student', 'phone' => '+91 9123400000', 'department' => 'Mechanical Engineering',
    'degree' => 'B.Tech', 'batch_year' => '2027', 'cgpa' => '8.0', 'active_backlogs' => '2', 'skills' => 'CAD',
], $a);
$row = $db->query("SELECT active_backlogs, skills FROM students WHERE id = {$admStudentId}")->fetch();
test('Admin student edit persisted', (int)$row['active_backlogs'] === 2 && ($row['skills'] ?? '') === 'CAD');

// Deactivate → login blocked; reactivate → login works
$resp = http_request('POST', BASE . '/admin/student-details.php?id=' . $admStudentId, [
    'csrf_token' => fetch_csrf(BASE . '/admin/student-details.php?id=' . $admStudentId, $a)['token'],
    'form' => 'set_status', 'status' => 'inactive',
], $a);
$n = new_jar();
$resp = login("adm@{$DOMAIN}", 'Admin@12345', $n);
test('Deactivated student login rejected', $resp['code'] === 302 && strpos(location_of($resp), 'login.php') !== false);
logout($n);
$resp = http_request('POST', BASE . '/admin/student-details.php?id=' . $admStudentId, [
    'csrf_token' => fetch_csrf(BASE . '/admin/student-details.php?id=' . $admStudentId, $a)['token'],
    'form' => 'set_status', 'status' => 'active',
], $a);
$n = new_jar();
$resp = login("adm@{$DOMAIN}", 'Admin@12345', $n);
test('Reactivated student login works', $resp['code'] === 302 && strpos(location_of($resp), 'student/dashboard.php') !== false);
logout($n);

// Student delete with applications blocked (S1 has one)
$s1AppStudentId = $s1StudentId;
$resp = http_request('POST', BASE . '/admin/student-details.php?id=' . $s1AppStudentId, [
    'csrf_token' => fetch_csrf(BASE . '/admin/student-details.php?id=' . $s1AppStudentId, $a)['token'],
    'form' => 'delete_student',
], $a);
$landed = follow(BASE . '/admin/student-details.php?id=' . $s1AppStudentId, $a);
test('Unsafe student delete blocked (has applications)', strpos($landed['body'], 'cannot be deleted') !== false);

// Delete admin-created student (no applications) works
$resp = http_request('POST', BASE . '/admin/student-details.php?id=' . $admStudentId, [
    'csrf_token' => fetch_csrf(BASE . '/admin/student-details.php?id=' . $admStudentId, $a)['token'],
    'form' => 'delete_student',
], $a);
test('Safe student delete succeeds', (int)$db->query("SELECT COUNT(*) FROM users WHERE id = {$admUid}")->fetchColumn() === 0);

// Company edit + deactivate
$resp = http_request('POST', BASE . '/admin/company-details.php?id=' . $coId2, [
    'csrf_token' => fetch_csrf(BASE . '/admin/company-details.php?id=' . $coId2, $a)['token'],
    'form' => 'edit_company', 'name' => 'HDN HTTP Corp Renamed', 'industry' => 'IT',
    'website' => 'https://hdn.test', 'location' => 'Pune', 'contact_person' => 'R', 'contact_phone' => '+91 9123456789',
], $a);
$row = $db->query("SELECT name FROM companies WHERE id = {$coId2}")->fetch();
test('Admin company edit persisted', ($row['name'] ?? '') === 'HDN HTTP Corp Renamed');

$resp = http_request('POST', BASE . '/admin/company-details.php?id=' . $coId2, [
    'csrf_token' => fetch_csrf(BASE . '/admin/company-details.php?id=' . $coId2, $a)['token'],
    'form' => 'set_status', 'status' => 'inactive',
], $a);
$n = new_jar();
$resp = login("co@{$DOMAIN}", 'Co@123456', $n);
test('Deactivated company login rejected', $resp['code'] === 302 && strpos(location_of($resp), 'login.php') !== false);
logout($n);
$resp = http_request('POST', BASE . '/admin/company-details.php?id=' . $coId2, [
    'csrf_token' => fetch_csrf(BASE . '/admin/company-details.php?id=' . $coId2, $a)['token'],
    'form' => 'set_status', 'status' => 'active',
], $a);
$n = new_jar();
$resp = login("co@{$DOMAIN}", 'Co@123456', $n);
test('Reactivated company login works', $resp['code'] === 302 && strpos(location_of($resp), 'company/dashboard.php') !== false);
logout($n);

// Drive edit / close / delete
$resp = http_request('POST', BASE . '/admin/drive-edit.php?id=' . $JOB1, [
    'csrf_token' => fetch_csrf(BASE . '/admin/drive-edit.php?id=' . $JOB1, $a)['token'],
    'form' => 'edit_drive', 'title' => 'Associate SDE-1 (Admin Edited)', 'location' => 'Bengaluru / Hybrid',
    'salary_package' => 'INR 12.0 LPA', 'vacancies' => '8', 'deadline' => date('Y-m-d\TH:i', strtotime('+25 days')),
], $a);
$row = $db->query("SELECT title FROM jobs WHERE id = {$JOB1}")->fetch();
test('Admin drive edit persisted', ($row['title'] ?? '') === 'Associate SDE-1 (Admin Edited)');
// restore seeded title
$db->exec("UPDATE jobs SET title = 'Associate Software Development Engineer (SDE-1)' WHERE id = {$JOB1}");

// Create a temp drive for close/delete tests
$db->prepare("INSERT INTO jobs (company_id,title,job_type,description,location,salary_package,vacancies,min_cgpa,max_backlogs,allowed_departments,eligible_batch_years,deadline,status) VALUES (1,'HDNH Temp Drive','full_time','x','x','x',1,0,0,'Computer Science & Engineering','2026',NOW()+INTERVAL 5 DAY,'active')")
   ->execute();
$tmpDriveId = (int)$db->lastInsertId();

$resp = http_request('POST', BASE . '/admin/drives.php', [
    'csrf_token' => fetch_csrf(BASE . '/admin/drives.php', $a)['token'], 'job_id' => $tmpDriveId, 'row_action' => 'close',
], $a);
$row = $db->query("SELECT status FROM jobs WHERE id = {$tmpDriveId}")->fetch();
test('Admin close drive over HTTP', ($row['status'] ?? '') === 'closed');

// Unsafe delete on JOB1 (has applications) blocked
$resp = http_request('POST', BASE . '/admin/drives.php', [
    'csrf_token' => fetch_csrf(BASE . '/admin/drives.php', $a)['token'], 'job_id' => $JOB1, 'row_action' => 'delete',
], $a);
$landed = follow(BASE . '/admin/drives.php', $a);
test('Unsafe drive delete blocked (flash)', strpos($landed['body'], 'cannot be deleted') !== false);
test('JOB1 still exists after unsafe delete attempt', (int)$db->query("SELECT COUNT(*) FROM jobs WHERE id = {$JOB1}")->fetchColumn() === 1);

$resp = http_request('POST', BASE . '/admin/drives.php', [
    'csrf_token' => fetch_csrf(BASE . '/admin/drives.php', $a)['token'], 'job_id' => $tmpDriveId, 'row_action' => 'delete',
], $a);
test('Zero-application drive delete succeeds', (int)$db->query("SELECT COUNT(*) FROM jobs WHERE id = {$tmpDriveId}")->fetchColumn() === 0);

// Admin dashboard placement percentage
$resp = http_request('GET', BASE . '/admin/dashboard.php', [], $a);
test('Admin dashboard shows Placement Percentage card', strpos($resp['body'], 'Placement Percentage') !== false);

// ==========================================================================
section('8. Profile Photo over HTTP');
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
$pngFile = sys_get_temp_dir() . '/hdnh_avatar.png';
file_put_contents($pngFile, $png);
$txtFile = sys_get_temp_dir() . '/hdnh_fake.png';
file_put_contents($txtFile, 'text pretending to be an image');

// Invalid first
$resp = http_request('POST', BASE . '/student/profile.php', [
    'csrf_token' => fetch_csrf(BASE . '/student/profile.php', $h2)['token'], 'form' => 'avatar',
], $h2, ['avatar' => new CURLFile($txtFile, 'image/png', 'fake.png')]);
test('Fake avatar rejected (error rendered on POST response)', strpos($resp['body'], 'not a valid image') !== false);
$avAfterFake = $db->query("SELECT avatar_path FROM students WHERE id = {$s1StudentId}")->fetchColumn();
test('avatar_path unchanged after rejection', $avAfterFake === false || $avAfterFake === null || $avAfterFake === '');

// Valid upload
$resp = http_request('POST', BASE . '/student/profile.php', [
    'csrf_token' => fetch_csrf(BASE . '/student/profile.php', $h2)['token'], 'form' => 'avatar',
], $h2, ['avatar' => new CURLFile($pngFile, 'image/png', 'me.png')]);
$landed = follow(BASE . '/student/profile.php', $h2);
test('Valid avatar upload succeeds (flash)', strpos($landed['body'], 'Profile photo updated successfully') !== false);
$av = (string)$db->query("SELECT avatar_path FROM students WHERE id = {$s1StudentId}")->fetchColumn();
test('avatar_path stored under uploads/avatars/', strpos($av, 'uploads/avatars/avatar_u') === 0, $av);
test('Avatar file exists on disk', is_file(ROOT . '/' . $av));
test('Avatar served HTTP 200', http_request('GET', BASE . '/' . $av)['code'] === 200);

// Replacement removes old file
$oldAvFile = ROOT . '/' . $av;
$resp = http_request('POST', BASE . '/student/profile.php', [
    'csrf_token' => fetch_csrf(BASE . '/student/profile.php', $h2)['token'], 'form' => 'avatar',
], $h2, ['avatar' => new CURLFile($pngFile, 'image/png', 'me2.png')]);
clearstatcache(true);
test('Avatar replaced; old file removed', !is_file($oldAvFile));
$newAv = (string)$db->query("SELECT avatar_path FROM students WHERE id = {$s1StudentId}")->fetchColumn();
test('New avatar_path recorded', $newAv !== $av && strpos($newAv, 'uploads/avatars/') === 0);

// ==========================================================================
section('9. Privacy / Terms / Footer');
$resp = http_request('GET', BASE . '/privacy.php');
test('privacy.php renders 200', $resp['code'] === 200 && strpos($resp['body'], 'Privacy Notice') !== false);
$resp = http_request('GET', BASE . '/terms.php');
test('terms.php renders 200', $resp['code'] === 200 && strpos($resp['body'], 'Terms of Use') !== false);
$resp = http_request('GET', BASE . '/index.php');
test('Landing footer links Privacy + Terms', strpos($resp['body'], 'privacy.php') !== false && strpos($resp['body'], 'terms.php') !== false);

// ==========================================================================
section('10. Cleanup');
$db->exec("DELETE FROM jobs WHERE title LIKE 'HDNH Temp Drive'");
$db->exec("DELETE FROM interviews WHERE id > {$maxIvId}");
$db->exec("DELETE FROM applications WHERE id > {$maxAppId}");
$db->exec("DELETE FROM password_resets WHERE email LIKE '%@{$DOMAIN}%'");
$db->exec("DELETE FROM users WHERE email LIKE '%@{$DOMAIN}%'"); // cascades companies/students/apps/placements
@unlink(ROOT . '/uploads/resumes/hdnh_s1.pdf');
@unlink($pngFile); @unlink($txtFile);
foreach (glob(ROOT . '/uploads/avatars/avatar_u*') ?: [] as $f) @unlink($f);
foreach (glob(ROOT . '/storage/mail/*.txt') ?: [] as $f) @unlink($f);

$users = (int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
$cos   = (int)$db->query('SELECT COUNT(*) FROM companies')->fetchColumn();
$jobs  = (int)$db->query('SELECT COUNT(*) FROM jobs')->fetchColumn();
$apps  = (int)$db->query('SELECT COUNT(*) FROM applications')->fetchColumn();
$pls   = (int)$db->query('SELECT COUNT(*) FROM placements')->fetchColumn();
$ivs   = (int)$db->query('SELECT COUNT(*) FROM interviews')->fetchColumn();
$frozen = (int)$db->query('SELECT COUNT(*) FROM students WHERE is_application_frozen = 1')->fetchColumn();
test('DB restored (u7 c3 j3 a3 p0 i1, no frozen students)', $users === 7 && $cos === 3 && $jobs === 3 && $apps === 3 && $pls === 0 && $ivs === 1 && $frozen === 0,
    "u={$users} c={$cos} j={$jobs} a={$apps} p={$pls} i={$ivs} f={$frozen}");
test('No test notifications remain', (int)$db->query("SELECT COUNT(*) FROM notifications n JOIN users u ON u.id = n.user_id WHERE u.email LIKE '%@{$DOMAIN}%'")->fetchColumn() === 0);
$avLeft = glob(ROOT . '/uploads/avatars/*') ?: [];
test('uploads/avatars clean', count($avLeft) === 0);

foreach (glob(sys_get_temp_dir() . '/hdnh_*.txt') ?: [] as $f) @unlink($f);

$total = $passed + $failed;
echo "\n╔══════════════════════════════════════════════════════════════╗\n";
printf("║  Results: %d/%d passed  |  %d failed%s║\n", $passed, $total, $failed,
    str_repeat(' ', max(0, 22 - strlen((string)$passed) - strlen((string)$total) - strlen((string)$failed))));
echo "╚══════════════════════════════════════════════════════════════╝\n";
exit($failed > 0 ? 1 : 0);
