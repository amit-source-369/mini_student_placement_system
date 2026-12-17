<?php
/**
 * CampusHire — Phase 2 Authentication & Onboarding Test Suite
 * Runs via XAMPP PHP CLI. Tests login, registration, role routing,
 * approval guard, duplicate email/roll detection, and session lifecycle.
 *
 * Usage: D:\xampp\php\php.exe scratch/test_auth.php
 */

// ── Bootstrap ──────────────────────────────────────────────────────────────
define('ROOT', dirname(__DIR__));
require_once ROOT . '/config/config.php';
require_once ROOT . '/config/database.php';
require_once ROOT . '/config/helpers.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/controllers/AuthController.php';

// ── Test Harness ───────────────────────────────────────────────────────────
$passed  = 0;
$failed  = 0;
$results = [];

function test(string $label, bool $condition, string $detail = ''): void {
    global $passed, $failed, $results;
    if ($condition) {
        $passed++;
        $results[] = ['PASS', $label, $detail];
        echo "\033[32m[PASS]\033[0m {$label}" . ($detail ? " — {$detail}" : '') . "\n";
    } else {
        $failed++;
        $results[] = ['FAIL', $label, $detail];
        echo "\033[31m[FAIL]\033[0m {$label}" . ($detail ? " — {$detail}" : '') . "\n";
    }
}

function section(string $title): void {
    echo "\n\033[1;34m── {$title} ──\033[0m\n";
}

echo "\n";
echo "╔══════════════════════════════════════════════════════════╗\n";
echo "║   CampusHire — Phase 2 Auth & Onboarding Test Suite     ║\n";
echo "╚══════════════════════════════════════════════════════════╝\n";

$db = get_db();

// ── Cleanup test data from previous runs ─────────────────────────────────
$db->exec("DELETE FROM users WHERE email LIKE '%@test-phase2.dev%'");


// ==========================================================================
// SECTION 1: Database & Config Sanity
// ==========================================================================
section('1. Database & Config Sanity');

test('DB connection: PDO instance returned', $db instanceof PDO);
test('roles table has 3 rows', (int)$db->query('SELECT COUNT(*) FROM roles')->fetchColumn() === 3);

$adminRole   = $db->query("SELECT id FROM roles WHERE name = 'admin'")->fetchColumn();
$studentRole = $db->query("SELECT id FROM roles WHERE name = 'student'")->fetchColumn();
$companyRole = $db->query("SELECT id FROM roles WHERE name = 'company'")->fetchColumn();
test('Role admin exists in DB',   (bool)$adminRole);
test('Role student exists in DB', (bool)$studentRole);
test('Role company exists in DB', (bool)$companyRole);


// ==========================================================================
// SECTION 2: Seeded Admin Account Integrity
// ==========================================================================
section('2. Seeded Admin Account Integrity');

$stmt = $db->prepare("SELECT * FROM users WHERE email = 'admin@campushire.edu' LIMIT 1");
$stmt->execute();
$admin = $stmt->fetch();

test('Admin account exists', (bool)$admin);
test('Admin password_hash is BCrypt', $admin ? (str_starts_with($admin['password_hash'], '$2y$')) : false);
test('Admin status is active', $admin ? ($admin['status'] === 'active') : false);
test('Admin role_id is correct', $admin ? ((int)$admin['role_id'] === (int)$adminRole) : false);
test('Admin password verifies', $admin ? password_verify('Password@123', $admin['password_hash']) : false);


// ==========================================================================
// SECTION 3: Role Helper Functions
// ==========================================================================
section('3. Role Helper Functions');

// Simulate a session for role helpers
$_SESSION['user'] = [
    'id'      => 1,
    'role_id' => (int)$adminRole,
    'role'    => 'admin',
    'email'   => 'admin@campushire.edu',
    'status'  => 'active',
];
test('is_logged_in() true when session set', is_logged_in());
test('is_admin() true for admin session',   is_admin());
test('is_student() false for admin session', !is_student());
test('is_company() false for admin session', !is_company());
test('get_role_dashboard_url(admin) = admin/dashboard.php', get_role_dashboard_url('admin') === 'admin/dashboard.php');
test('get_role_dashboard_url(student) = student/dashboard.php', get_role_dashboard_url('student') === 'student/dashboard.php');
test('get_role_dashboard_url(company) = company/dashboard.php', get_role_dashboard_url('company') === 'company/dashboard.php');
test('get_role_dashboard_url(unknown) = login.php', get_role_dashboard_url('guest') === 'login.php');

// Simulate student session
$_SESSION['user'] = ['id' => 99, 'role_id' => (int)$studentRole, 'role' => 'student', 'email' => 'x@x.com', 'status' => 'active'];
test('is_student() true for student session', is_student());
test('is_admin() false for student session', !is_admin());

// Simulate company session
$_SESSION['user'] = ['id' => 99, 'role_id' => (int)$companyRole, 'role' => 'company', 'email' => 'x@x.com', 'status' => 'active'];
test('is_company() true for company session', is_company());

// Clear session
$_SESSION = [];
test('is_logged_in() false when session cleared', !is_logged_in());


// ==========================================================================
// SECTION 4: login_user() Session Building
// ==========================================================================
section('4. login_user() Session Building');

$fakeUser    = ['id' => 42, 'role_id' => (int)$studentRole, 'email' => 'fake@test.com', 'status' => 'active', 'password_hash' => ''];
$fakeProfile = ['id' => 10, 'first_name' => 'Arjun', 'last_name' => 'Sharma'];
login_user($fakeUser, 'student', $fakeProfile);

test('After login_user(), is_logged_in() is true', is_logged_in());
test('Session role = student', current_user_role() === 'student');
test('Session user ID = 42', current_user_id() === 42);
test('Session profile_id = 10', ($_SESSION['user']['profile_id'] ?? null) === 10);
test('Session name built from first+last name', ($_SESSION['user']['name'] ?? '') === 'Arjun Sharma');
test('Session email stored', ($_SESSION['user']['email'] ?? '') === 'fake@test.com');

$_SESSION = [];


// ==========================================================================
// SECTION 5: Password Validation
// ==========================================================================
section('5. Password Verification Logic');

$hash = password_hash('SecurePass@123', PASSWORD_BCRYPT, ['cost' => 12]);
test('BCrypt hash generated successfully', !empty($hash));
test('Correct password verifies', password_verify('SecurePass@123', $hash));
test('Wrong password rejected',   !password_verify('WrongPassword', $hash));
test('Empty password rejected',   !password_verify('', $hash));


// ==========================================================================
// SECTION 6: Student Registration (Live DB)
// ==========================================================================
section('6. Student Registration — Valid Case');

// Insert directly (mirrors AuthController::registerStudent logic)
$email      = 'arjun.test@test-phase2.dev';
$rollNumber = 'TEST001';
$hash       = password_hash('Test@12345', PASSWORD_BCRYPT, ['cost' => 12]);

$db->beginTransaction();
try {
    $db->prepare('INSERT INTO users (role_id, email, password_hash, status) VALUES (?,?,?,?)')
       ->execute([$studentRole, $email, $hash, 'active']);
    $userId = (int)$db->lastInsertId();
    $db->prepare('INSERT INTO students (user_id, roll_number, first_name, last_name, department, degree, batch_year, cgpa, profile_complete_pct) VALUES (?,?,?,?,?,?,?,?,?)')
       ->execute([$userId, $rollNumber, 'Arjun', 'Sharma', 'Computer Science & Engineering', 'B.Tech', 2025, 8.50, 55]);
    $studentId = (int)$db->lastInsertId();
    $db->commit();
    $studentCreated = true;
} catch (Exception $e) {
    $db->rollBack();
    $studentCreated = false;
    $userId = $studentId = 0;
}

test('Student user row created', $studentCreated && $userId > 0);
test('Student profile row created', $studentCreated && $studentId > 0);

// Verify by reading back
$stmtSt = $db->prepare('SELECT s.*, u.email, u.status FROM students s JOIN users u ON u.id = s.user_id WHERE s.roll_number = ? LIMIT 1');
$stmtSt->execute([$rollNumber]);
$savedStudent = $stmtSt->fetch();

test('Student roll_number stored correctly', ($savedStudent['roll_number'] ?? '') === $rollNumber);
test('Student department stored correctly', ($savedStudent['department'] ?? '') === 'Computer Science & Engineering');
test('Student CGPA stored correctly', (float)($savedStudent['cgpa'] ?? 0) === 8.50);
test('Student batch_year stored correctly', (int)($savedStudent['batch_year'] ?? 0) === 2025);
test('Student user email stored correctly', ($savedStudent['email'] ?? '') === $email);
test('Student user status = active', ($savedStudent['status'] ?? '') === 'active');
test('is_student_application_frozen() = false for new student', !is_student_application_frozen($studentId));


// ==========================================================================
// SECTION 7: Duplicate Email Detection
// ==========================================================================
section('7. Duplicate Email & Roll Number Detection');

// Try inserting duplicate email
$duplicateEmailOk = false;
try {
    $db->prepare('INSERT INTO users (role_id, email, password_hash, status) VALUES (?,?,?,?)')
       ->execute([$studentRole, $email, $hash, 'active']);
} catch (PDOException $e) {
    // Unique constraint violation expected
    $duplicateEmailOk = (str_contains($e->getMessage(), 'Duplicate entry') || str_contains($e->getMessage(), '1062'));
}
test('Duplicate email rejected by DB unique constraint', $duplicateEmailOk);

// Try inserting duplicate roll number
$duplicateRollOk = false;
try {
    $db->prepare('INSERT INTO users (role_id, email, password_hash, status) VALUES (?,?,?,?)')
       ->execute([$studentRole, 'other@test-phase2.dev', $hash, 'active']);
    $newUserId = (int)$db->lastInsertId();
    $db->prepare('INSERT INTO students (user_id, roll_number, first_name, last_name, department, degree, batch_year, cgpa) VALUES (?,?,?,?,?,?,?,?)')
       ->execute([$newUserId, $rollNumber, 'Priya', 'Patel', 'IT', 'B.Tech', 2025, 7.0]);
} catch (PDOException $e) {
    $duplicateRollOk = (str_contains($e->getMessage(), 'Duplicate entry') || str_contains($e->getMessage(), '1062'));
}
test('Duplicate roll_number rejected by DB unique constraint', $duplicateRollOk);
// Clean up the extra user if it got created
$db->exec("DELETE FROM users WHERE email = 'other@test-phase2.dev'");


// ==========================================================================
// SECTION 8: Company Registration (Live DB) + Approval Guard
// ==========================================================================
section('8. Company Registration & Approval Guard');

$companyEmail = 'recruiter@test-phase2.dev';
$companyHash  = password_hash('Recruiter@456', PASSWORD_BCRYPT, ['cost' => 12]);

$db->beginTransaction();
try {
    $db->prepare('INSERT INTO users (role_id, email, password_hash, status) VALUES (?,?,?,?)')
       ->execute([$companyRole, $companyEmail, $companyHash, 'active']);
    $companyUserId = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO companies (user_id, name, contact_person, industry, location, website, approval_status) VALUES (?,?,?,?,?,?,?)")
       ->execute([$companyUserId, 'Test Corp Pvt Ltd', 'Priya Mehta', 'Information Technology', 'Bengaluru', 'https://testcorp.dev', 'pending']);
    $companyId = (int)$db->lastInsertId();
    $db->commit();
    $companyCreated = true;
} catch (Exception $e) {
    $db->rollBack();
    $companyCreated = false;
    $companyId = $companyUserId = 0;
}

test('Company user row created', $companyCreated && $companyUserId > 0);
test('Company profile row created', $companyCreated && $companyId > 0);

// Verify approval state
$stmtComp = $db->prepare('SELECT * FROM companies WHERE id = ? LIMIT 1');
$stmtComp->execute([$companyId]);
$savedCompany = $stmtComp->fetch();

test('Company approval_status = pending by default', ($savedCompany['approval_status'] ?? '') === 'pending');
test('Decision 1: is_company_approved() returns false for pending company', !is_company_approved($companyId));
test('Company name stored correctly', ($savedCompany['name'] ?? '') === 'Test Corp Pvt Ltd');
test('Company contact_person stored correctly', ($savedCompany['contact_person'] ?? '') === 'Priya Mehta');

// Now simulate admin approval and re-check
$db->prepare("UPDATE companies SET approval_status = 'approved' WHERE id = ?")->execute([$companyId]);
test('After admin approval, is_company_approved() returns true', is_company_approved($companyId));

// Reset back to pending for cleanup realism
$db->prepare("UPDATE companies SET approval_status = 'pending' WHERE id = ?")->execute([$companyId]);


// ==========================================================================
// SECTION 9: Login Credential Verification (Direct DB, No HTTP)
// ==========================================================================
section('9. Login Credential Verification Logic');

// Valid student login
$stmt = $db->prepare("SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.email = ? LIMIT 1");
$stmt->execute([$email]);
$testUser = $stmt->fetch();

test('Student user fetched by email', (bool)$testUser);
test('Valid password verifies for student', $testUser ? password_verify('Test@12345', $testUser['password_hash']) : false);
test('Student role_name = student', ($testUser['role_name'] ?? '') === 'student');
test('Student account status = active', ($testUser['status'] ?? '') === 'active');

// Invalid credentials
$stmt->execute(['nobody@nowhere.com']);
$noUser = $stmt->fetch();
test('Non-existent email returns no user', $noUser === false);

$stmt->execute([$email]);
$realUser = $stmt->fetch();
test('Wrong password fails verification', $realUser ? !password_verify('WrongPassword', $realUser['password_hash']) : false);

// Admin login verification
$stmtAdm = $db->prepare("SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.email = ? LIMIT 1");
$stmtAdm->execute(['admin@campushire.edu']);
$adminUser = $stmtAdm->fetch();
test('Admin login: password verifies', $adminUser ? password_verify('Password@123', $adminUser['password_hash']) : false);
test('Admin login: role_name = admin', ($adminUser['role_name'] ?? '') === 'admin');


// ==========================================================================
// SECTION 10: Seeded Company Login Verification
// ==========================================================================
section('10. Seeded Company Account Verification');

// Approved seeded company: recruiter@techcorp.com → TechCorp Solutions
$stmt->execute(['recruiter@techcorp.com']);
$techcorpUser = $stmt->fetch();
test('Seeded company (TechCorp) user exists', (bool)$techcorpUser);
test('Seeded company role = company', ($techcorpUser['role_name'] ?? '') === 'company');

if ($techcorpUser) {
    $compByUser = get_company_by_user_id((int)$techcorpUser['id']);
    test('TechCorp company profile linked correctly', (bool)$compByUser);
    test('TechCorp company is approved (seeded data)', is_company_approved((int)($compByUser['id'] ?? 0)));
}

// Pending seeded company: hiring@nextgenrobotics.com → NextGen Robotics (Decision 1)
$stmt->execute(['hiring@nextgenrobotics.com']);
$nextgenUser = $stmt->fetch();
test('Seeded pending company (NextGen) user exists', (bool)$nextgenUser);

if ($nextgenUser) {
    $nextgenComp = get_company_by_user_id((int)$nextgenUser['id']);
    test('NextGen company profile linked correctly', (bool)$nextgenComp);
    test('NextGen company is NOT approved (seeded pending state)', !is_company_approved((int)($nextgenComp['id'] ?? 0)));
}


// ==========================================================================
// SECTION 11: Logout / Session Destruction
// ==========================================================================
section('11. logout_user() Session Clearing');

login_user(
    ['id' => 99, 'role_id' => (int)$studentRole, 'email' => 'session@test.com', 'status' => 'active', 'password_hash' => ''],
    'student',
    ['id' => 1, 'first_name' => 'Test', 'last_name' => 'User']
);
test('is_logged_in() true before logout', is_logged_in());

logout_user();

// After logout_user(), $_SESSION is cleared
test('$_SESSION cleared after logout_user()', empty($_SESSION['user']));
test('is_logged_in() false after logout_user()', !is_logged_in());
test('current_user() returns null after logout', current_user() === null);


// ==========================================================================
// SECTION 12: Business Rule — Application Freeze (Decision 2)
// ==========================================================================
section('12. Business Rule — Application Freeze (Decision 2)');

test('New student not frozen (is_application_frozen = 0)', !is_student_application_frozen($studentId));

// Manually freeze via DB (simulates accepted offer)
$db->prepare('UPDATE students SET is_application_frozen = 1 WHERE id = ?')->execute([$studentId]);
test('After accepting offer, is_student_application_frozen() = true', is_student_application_frozen($studentId));

// Unfreeze
$db->prepare('UPDATE students SET is_application_frozen = 0 WHERE id = ?')->execute([$studentId]);
test('After unfreeze, is_student_application_frozen() = false', !is_student_application_frozen($studentId));


// ==========================================================================
// SECTION 13: CSRF Token (Auth Flow Requirement)
// ==========================================================================
section('13. CSRF Token Integrity');

$_SESSION = [];
$token = generate_csrf_token();
test('CSRF token generated (64-char hex)', strlen($token) === 64);
test('verify_csrf_token() passes with correct token', verify_csrf_token($token));
test('verify_csrf_token() fails with wrong token', !verify_csrf_token('badinput'));
test('verify_csrf_token() fails with empty string', !verify_csrf_token(''));


// ==========================================================================
// SECTION 14: get_student_by_user_id / get_company_by_user_id
// ==========================================================================
section('14. Profile Lookup Helpers');

$foundStudent = get_student_by_user_id($userId);
test('get_student_by_user_id() returns student for valid user ID', (bool)$foundStudent);
test('Returned student has correct roll_number', ($foundStudent['roll_number'] ?? '') === $rollNumber);

$foundCompany = get_company_by_user_id($companyUserId);
test('get_company_by_user_id() returns company for valid user ID', (bool)$foundCompany);
test('Returned company has correct name', ($foundCompany['name'] ?? '') === 'Test Corp Pvt Ltd');

$notFound = get_student_by_user_id(999999);
test('get_student_by_user_id() returns null for unknown ID', $notFound === null);


// ==========================================================================
// SECTION 15: Profile Completion Calculator
// ==========================================================================
section('15. Profile Completion Calculator');

$minProfile = ['first_name' => 'Arjun', 'last_name' => 'Sharma', 'roll_number' => 'A001', 'department' => 'CS', 'degree' => 'B.Tech', 'batch_year' => 2025, 'cgpa' => 8.5];
$minPct = calculate_profile_completion($minProfile);
test('Min profile (7 fields) completion > 0', $minPct > 0);
test('Min profile completion = 50%', $minPct === 50);

$fullProfile = array_merge($minProfile, ['phone' => '9999999999', 'gender' => 'male', 'dob' => '2002-01-01', 'tenth_percentage' => '92', 'twelfth_percentage' => '88', 'skills' => 'PHP, JS', 'resume_path' => '/uploads/resume.pdf']);
test('Full profile completion = 100%', calculate_profile_completion($fullProfile) === 100);


// ==========================================================================
// CLEANUP
// ==========================================================================
section('Cleanup');
$db->exec("DELETE FROM users WHERE email LIKE '%@test-phase2.dev%'");
test('Test users cleaned up from DB', (int)$db->query("SELECT COUNT(*) FROM users WHERE email LIKE '%@test-phase2.dev%'")->fetchColumn() === 0);


// ==========================================================================
// SUMMARY
// ==========================================================================
$total = $passed + $failed;
echo "\n";
echo "╔══════════════════════════════════════════════════════════╗\n";
printf("║  Results: %d/%d passed  |  %d failed  %s║\n",
    $passed, $total, $failed,
    str_repeat(' ', max(0, 18 - strlen((string)$passed) - strlen((string)$total) - strlen((string)$failed)))
);
echo "╚══════════════════════════════════════════════════════════╝\n";

if ($failed > 0) {
    echo "\n\033[31mFailed tests:\033[0m\n";
    foreach ($results as $r) {
        if ($r[0] === 'FAIL') {
            echo "  • {$r[1]}" . ($r[2] ? " ({$r[2]})" : '') . "\n";
        }
    }
}

echo "\n";
exit($failed > 0 ? 1 : 0);
