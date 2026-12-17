<?php
/**
 * CampusHire — College Student Placement Management System
 * AuthController — Login, Registration, and Role Routing Logic
 *
 * All credential operations, hashing, and session initiation live here.
 * Views (login.php, register-*.php) delegate POST handling to these methods.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

class AuthController
{
    // =====================================================
    // 1. LOGIN
    // =====================================================

    /**
     * Attempt to authenticate a user by email + password.
     * On success: builds session and redirects to role dashboard.
     * On failure: stores flash and redirects back to login.
     *
     * @param string $email
     * @param string $password
     * @return void
     */
    public static function login(string $email, string $password): void
    {
        $email    = sanitize_email($email);
        $password = trim($password);

        // Basic presence validation
        if (empty($email) || empty($password)) {
            redirect_with_message('login.php', 'danger', 'Email and password are required.');
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            redirect_with_message('login.php', 'danger', 'Please enter a valid email address.');
        }

        $db = get_db();

        // Fetch user with role name joined
        $stmt = $db->prepare(
            'SELECT u.*, r.name AS role_name
               FROM users u
               JOIN roles r ON r.id = u.role_id
              WHERE u.email = ?
              LIMIT 1'
        );
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        // Verify password (timing-safe comparison via password_verify)
        if (!$user || !password_verify($password, $user['password_hash'])) {
            redirect_with_message('login.php', 'danger', 'Invalid email address or password.');
        }

        // Reject inactive accounts
        if ($user['status'] === 'inactive') {
            redirect_with_message('login.php', 'warning', 'Your account has been deactivated. Please contact the Placement Cell.');
        }

        $roleName = $user['role_name'];

        // Load associated profile record
        $profileData = [];
        if ($roleName === 'student') {
            $profileData = get_student_by_user_id((int)$user['id']) ?? [];
        } elseif ($roleName === 'company') {
            $profileData = get_company_by_user_id((int)$user['id']) ?? [];
            // Company with 'pending' approval may log in but cannot post drives
        }

        // Establish authenticated session
        login_user($user, $roleName, $profileData);

        // Friendly welcome flash
        $name = $_SESSION['user']['name'] ?? 'User';
        set_flash('success', 'Welcome back, ' . $name . '!');

        // Redirect to the role-appropriate dashboard
        redirect(get_role_dashboard_url($roleName));
    }

    // =====================================================
    // 2. STUDENT REGISTRATION
    // =====================================================

    /**
     * Register a new student account.
     * Creates: users row + students row (atomic via transaction).
     * On success: auto-logs-in the student and redirects to dashboard.
     * On failure: stores flash and redirects back to register-student.php.
     *
     * Expected POST fields:
     *   first_name, last_name, email, roll_number, department, degree,
     *   batch_year, cgpa, password, confirm_password
     *
     * @param array $post  $_POST data
     * @return void
     */
    public static function registerStudent(array $post): void
    {
        // --- Sanitize inputs ---
        $firstName   = sanitize_input($post['first_name']   ?? '');
        $lastName    = sanitize_input($post['last_name']    ?? '');
        $email       = sanitize_email($post['email']        ?? '');
        $rollNumber  = sanitize_input($post['roll_number']  ?? '');
        $department  = sanitize_input($post['department']   ?? '');
        $degree      = sanitize_input($post['degree']       ?? '');
        $batchYear   = (int)($post['batch_year']            ?? 0);
        $cgpa        = (float)($post['cgpa']                ?? 0);
        $password    = $post['password']                    ?? '';
        $confirmPw   = $post['confirm_password']            ?? '';

        // --- Presence validation ---
        $errors = [];

        if (empty($firstName))                       $errors[] = 'First name is required.';
        if (empty($lastName))                        $errors[] = 'Last name is required.';
        if (empty($email))                           $errors[] = 'Email address is required.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
        if (empty($rollNumber))                      $errors[] = 'Roll number is required.';
        if (empty($department))                      $errors[] = 'Department is required.';
        if (empty($degree))                          $errors[] = 'Degree is required.';
        if ($batchYear < 2000 || $batchYear > 2100)  $errors[] = 'Please enter a valid batch year (e.g. 2025).';
        if ($cgpa < 0 || $cgpa > 10)                 $errors[] = 'CGPA must be between 0.00 and 10.00.';
        if (strlen($password) < 8)                   $errors[] = 'Password must be at least 8 characters.';
        if ($password !== $confirmPw)                $errors[] = 'Passwords do not match.';

        if (!empty($errors)) {
            // Store first error as flash and redirect
            redirect_with_message('register-student.php', 'danger', implode(' ', $errors));
        }

        $db = get_db();

        // --- Uniqueness checks ---
        $stmtEmail = $db->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $stmtEmail->execute([$email]);
        if ($stmtEmail->fetch()) {
            redirect_with_message('register-student.php', 'danger', 'An account with this email address already exists.');
        }

        $stmtRoll = $db->prepare('SELECT id FROM students WHERE roll_number = ? LIMIT 1');
        $stmtRoll->execute([$rollNumber]);
        if ($stmtRoll->fetch()) {
            redirect_with_message('register-student.php', 'danger', 'This roll number is already registered.');
        }

        // --- Get student role ID ---
        $stmtRole = $db->prepare("SELECT id FROM roles WHERE name = 'student' LIMIT 1");
        $stmtRole->execute();
        $role = $stmtRole->fetch();
        if (!$role) {
            redirect_with_message('register-student.php', 'danger', 'System configuration error. Please contact the administrator.');
        }
        $roleId = (int)$role['id'];

        // --- Password hash ---
        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

        // --- Atomic insert: users + students ---
        try {
            $db->beginTransaction();

            // Insert user record
            $stmtUser = $db->prepare(
                'INSERT INTO users (role_id, email, password_hash, status)
                 VALUES (?, ?, ?, ?)'
            );
            $stmtUser->execute([$roleId, $email, $hash, 'active']);
            $userId = (int)$db->lastInsertId();

            // Insert student profile record
            $stmtStudent = $db->prepare(
                'INSERT INTO students
                    (user_id, roll_number, first_name, last_name, department, degree, batch_year, cgpa, profile_complete_pct)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $completionPct = calculate_profile_completion([
                'first_name'  => $firstName,
                'last_name'   => $lastName,
                'roll_number' => $rollNumber,
                'department'  => $department,
                'degree'      => $degree,
                'batch_year'  => $batchYear,
                'cgpa'        => $cgpa,
            ]);
            $stmtStudent->execute([
                $userId, $rollNumber, $firstName, $lastName,
                $department, $degree, $batchYear, $cgpa, $completionPct
            ]);
            $studentId = (int)$db->lastInsertId();

            $db->commit();

        } catch (PDOException $e) {
            $db->rollBack();
            redirect_with_message('register-student.php', 'danger', 'Registration failed. Please try again.');
        }

        // --- Auto-login after successful registration ---
        $newUser = [
            'id'            => $userId,
            'role_id'       => $roleId,
            'email'         => $email,
            'status'        => 'active',
            'password_hash' => $hash,
        ];
        $newProfile = [
            'id'         => $studentId,
            'first_name' => $firstName,
            'last_name'  => $lastName,
        ];
        login_user($newUser, 'student', $newProfile);

        set_flash('success', 'Welcome to CampusHire! Your student account has been created successfully.');
        redirect('student/dashboard.php');
    }

    // =====================================================
    // 3. COMPANY REGISTRATION
    // =====================================================

    /**
     * Register a new company/recruiter account.
     * Creates: users row (status=active) + companies row (approval_status=pending).
     * Decision 1: Company starts pending; cannot post drives until approved by Admin.
     * On success: auto-logs-in the company user and redirects to dashboard.
     *
     * Expected POST fields:
     *   company_name, contact_person, email, industry, location,
     *   website, password, confirm_password
     *
     * @param array $post  $_POST data
     * @return void
     */
    public static function registerCompany(array $post): void
    {
        // --- Sanitize ---
        $companyName   = sanitize_input($post['company_name']   ?? '');
        $contactPerson = sanitize_input($post['contact_person'] ?? '');
        $email         = sanitize_email($post['email']          ?? '');
        $industry      = sanitize_input($post['industry']       ?? '');
        $location      = sanitize_input($post['location']       ?? '');
        $website       = sanitize_input($post['website']        ?? '');
        $password      = $post['password']                      ?? '';
        $confirmPw     = $post['confirm_password']              ?? '';

        // --- Validation ---
        $errors = [];

        if (empty($companyName))                       $errors[] = 'Company name is required.';
        if (empty($contactPerson))                     $errors[] = 'Contact person name is required.';
        if (empty($email))                             $errors[] = 'Email address is required.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
        if (strlen($password) < 8)                    $errors[] = 'Password must be at least 8 characters.';
        if ($password !== $confirmPw)                 $errors[] = 'Passwords do not match.';

        if (!empty($website) && !filter_var($website, FILTER_VALIDATE_URL)) {
            $errors[] = 'Please enter a valid website URL (include https://).';
        }

        if (!empty($errors)) {
            redirect_with_message('register-company.php', 'danger', implode(' ', $errors));
        }

        $db = get_db();

        // --- Email uniqueness ---
        $stmtEmail = $db->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $stmtEmail->execute([$email]);
        if ($stmtEmail->fetch()) {
            redirect_with_message('register-company.php', 'danger', 'An account with this email address already exists.');
        }

        // --- Get company role ID ---
        $stmtRole = $db->prepare("SELECT id FROM roles WHERE name = 'company' LIMIT 1");
        $stmtRole->execute();
        $role = $stmtRole->fetch();
        if (!$role) {
            redirect_with_message('register-company.php', 'danger', 'System configuration error. Please contact the administrator.');
        }
        $roleId = (int)$role['id'];

        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

        // --- Atomic insert: users + companies ---
        try {
            $db->beginTransaction();

            $stmtUser = $db->prepare(
                'INSERT INTO users (role_id, email, password_hash, status)
                 VALUES (?, ?, ?, ?)'
            );
            $stmtUser->execute([$roleId, $email, $hash, 'active']);
            $userId = (int)$db->lastInsertId();

            // Decision 1: approval_status starts as 'pending'
            $stmtCompany = $db->prepare(
                'INSERT INTO companies (user_id, name, contact_person, industry, location, website, approval_status)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $stmtCompany->execute([
                $userId, $companyName, $contactPerson,
                $industry, $location, $website, 'pending'
            ]);
            $companyId = (int)$db->lastInsertId();

            $db->commit();

        } catch (PDOException $e) {
            $db->rollBack();
            redirect_with_message('register-company.php', 'danger', 'Registration failed. Please try again.');
        }

        // --- Auto-login ---
        $newUser = [
            'id'            => $userId,
            'role_id'       => $roleId,
            'email'         => $email,
            'status'        => 'active',
            'password_hash' => $hash,
        ];
        $newProfile = [
            'id'   => $companyId,
            'name' => $companyName,
        ];
        login_user($newUser, 'company', $newProfile);

        set_flash('info', 'Your company account has been created. It is currently pending Admin approval. You will be able to post placement drives once approved.');
        redirect('company/dashboard.php');
    }
}
