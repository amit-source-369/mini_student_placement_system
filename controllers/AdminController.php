<?php
/**
 * CampusHire — AdminController — Admin Console & Reports (Phase 6)
 * Every mutation is called only from admin-guarded pages (require_role('admin'))
 * with CSRF verification. Company approval writes the real
 * companies.approval_status / approved_by / approved_at columns, completing
 * the Decision 1 loop with the Phase 3 guard.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/notifications.php';

class AdminController
{
    // =====================================================
    // DASHBOARD
    // =====================================================

    /** Institutional KPIs (all live queries — nothing hard-coded). */
    public static function getStats(): array
    {
        $db = get_db();
        return [
            'students'           => (int)$db->query('SELECT COUNT(*) FROM students')->fetchColumn(),
            'companies_total'    => (int)$db->query('SELECT COUNT(*) FROM companies')->fetchColumn(),
            'companies_approved' => (int)$db->query("SELECT COUNT(*) FROM companies WHERE approval_status = 'approved'")->fetchColumn(),
            'companies_pending'  => (int)$db->query("SELECT COUNT(*) FROM companies WHERE approval_status = 'pending'")->fetchColumn(),
            'drives_active'      => (int)$db->query("SELECT COUNT(*) FROM jobs WHERE status = 'active'")->fetchColumn(),
            'applications'       => (int)$db->query('SELECT COUNT(*) FROM applications')->fetchColumn(),
            'shortlisted'        => (int)$db->query("SELECT COUNT(*) FROM applications WHERE status IN ('shortlisted','selected')")->fetchColumn(),
            'placements_accepted'=> (int)$db->query("SELECT COUNT(*) FROM placements WHERE status = 'accepted'")->fetchColumn(),
            'offers_pending'     => (int)$db->query("SELECT COUNT(*) FROM placements WHERE status = 'offered'")->fetchColumn(),
            'unread_messages'    => (int)$db->query("SELECT COUNT(*) FROM contact_messages WHERE status = 'unread'")->fetchColumn(),
        ];
    }

    // =====================================================
    // COMPANY APPROVAL QUEUE (Decision 1 loop)
    // =====================================================

    public static function listCompanies(?string $status = null): array
    {
        $db = get_db();
        $sql = 'SELECT c.*, u.email, u.status AS user_status
                  FROM companies c JOIN users u ON u.id = c.user_id';
        $params = [];
        if ($status !== null && in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $sql .= ' WHERE c.approval_status = ?';
            $params[] = $status;
        }
        $sql .= " ORDER BY FIELD(c.approval_status, 'pending', 'approved', 'rejected'), c.created_at ASC";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Set a company's approval status. Valid transitions:
     *   pending → approved | rejected, rejected → approved, approved → rejected.
     * Writes approved_by/approved_at for approvals.
     */
    public static function setCompanyApproval(int $adminUserId, int $companyId, string $status): array
    {
        if (!in_array($status, ['approved', 'rejected'], true)) {
            return ['ok' => false, 'errors' => ['Invalid approval status.']];
        }

        $db   = get_db();
        $stmt = $db->prepare('SELECT id, name, approval_status FROM companies WHERE id = ? LIMIT 1');
        $stmt->execute([$companyId]);
        $company = $stmt->fetch();

        if (!$company) {
            return ['ok' => false, 'errors' => ['Company not found.']];
        }
        if ($company['approval_status'] === $status) {
            return ['ok' => false, 'errors' => ['Company is already ' . $status . '.']];
        }

        if ($status === 'approved') {
            $stmt = $db->prepare("UPDATE companies SET approval_status = 'approved', approved_by = ?, approved_at = NOW() WHERE id = ?");
            $stmt->execute([$adminUserId, $companyId]);
        } else {
            $stmt = $db->prepare("UPDATE companies SET approval_status = 'rejected' WHERE id = ?");
            $stmt->execute([$companyId]);
        }

        // Notify the company's login user (real domain event — Decision 1 loop)
        $cu = $db->prepare('SELECT user_id FROM companies WHERE id = ? LIMIT 1');
        $cu->execute([$companyId]);
        notify(
            (int)($cu->fetchColumn() ?: 0),
            $status === 'approved' ? 'Company account approved' : 'Company registration rejected',
            $status === 'approved'
                ? 'Your company account was approved by the Placement Cell. You can now publish placement drives.'
                : 'Your company registration was not approved by the Placement Cell. Please contact the Placement Cell office.',
            $status === 'approved' ? 'success' : 'danger',
            'company/dashboard.php'
        );

        return ['ok' => true, 'errors' => [], 'company_name' => $company['name']];
    }

    // =====================================================
    // MANAGEMENT LISTINGS
    // =====================================================

    public static function listStudents(): array
    {
        return get_db()->query(
            'SELECT s.*, u.email, u.status AS user_status,
                    (SELECT COUNT(*) FROM applications a WHERE a.student_id = s.id) AS application_count
               FROM students s JOIN users u ON u.id = s.user_id
              ORDER BY s.batch_year ASC, s.roll_number ASC'
        )->fetchAll();
    }

    public static function listDrives(): array
    {
        return get_db()->query(
            'SELECT j.*, c.name AS company_name, c.approval_status AS company_approval,
                    (SELECT COUNT(*) FROM applications a WHERE a.job_id = j.id) AS application_count
               FROM jobs j JOIN companies c ON c.id = j.company_id
              ORDER BY j.created_at DESC, j.id DESC'
        )->fetchAll();
    }

    public static function listApplications(): array
    {
        return get_db()->query(
            'SELECT a.id, a.current_stage, a.status, a.applied_at,
                    s.first_name, s.last_name, s.roll_number,
                    j.title AS job_title, c.name AS company_name
               FROM applications a
               JOIN students s  ON s.id = a.student_id
               JOIN jobs j      ON j.id = a.job_id
               JOIN companies c ON c.id = j.company_id
              ORDER BY a.applied_at DESC, a.id DESC'
        )->fetchAll();
    }

    public static function listPlacements(): array
    {
        return get_db()->query(
            'SELECT p.*, s.first_name, s.last_name, s.roll_number, s.department,
                    c.name AS company_name, j.title AS job_title
               FROM placements p
               JOIN students s  ON s.id = p.student_id
               JOIN companies c ON c.id = p.company_id
               JOIN jobs j      ON j.id = p.job_id
              ORDER BY p.created_at DESC, p.id DESC'
        )->fetchAll();
    }

    /** Institution-wide interview monitor (admin-only view). */
    public static function listInterviews(): array
    {
        return get_db()->query(
            'SELECT i.*, j.title AS job_title, c.name AS company_name,
                    CONCAT(s.first_name, " ", s.last_name) AS student_name, s.roll_number
               FROM interviews i
               JOIN applications a ON a.id = i.application_id
               JOIN students s     ON s.id = a.student_id
               JOIN jobs j         ON j.id = a.job_id
               JOIN companies c    ON c.id = j.company_id
              ORDER BY i.scheduled_at DESC, i.id DESC'
        )->fetchAll();
    }

    // =====================================================
    // STUDENT MUTATIONS (Hardening Item 7)
    // =====================================================

    /**
     * Admin creates a student account (users + students atomically).
     * Expected $post: first_name, last_name, email, roll_number, department,
     * degree, batch_year, cgpa, password.
     */
    public static function createStudent(array $post): array
    {
        $firstName  = sanitize_input($post['first_name'] ?? '');
        $lastName   = sanitize_input($post['last_name'] ?? '');
        $email      = sanitize_email($post['email'] ?? '');
        $rollNumber = sanitize_input($post['roll_number'] ?? '');
        $department = sanitize_input($post['department'] ?? '');
        $degree     = sanitize_input($post['degree'] ?? '');
        $batchYear  = (int)($post['batch_year'] ?? 0);
        $cgpa       = (float)($post['cgpa'] ?? 0);
        $password   = (string)($post['password'] ?? '');

        $errors = [];
        if ($firstName === '') $errors[] = 'First name is required.';
        if ($lastName === '')  $errors[] = 'Last name is required.';
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'A valid email address is required.';
        if ($rollNumber === '') $errors[] = 'Roll number is required.';
        if ($department === '') $errors[] = 'Department is required.';
        if ($degree === '')     $errors[] = 'Degree is required.';
        if ($batchYear < 2000 || $batchYear > 2100) $errors[] = 'Please enter a valid batch year.';
        if ($cgpa < 0 || $cgpa > 10) $errors[] = 'CGPA must be between 0.00 and 10.00.';
        if (strlen($password) < 8) $errors[] = 'Password must be at least 8 characters.';

        $db = get_db();
        if ($email !== '') {
            $stmt = $db->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
            if ($stmt->fetch()) $errors[] = 'An account with this email address already exists.';
        }
        if ($rollNumber !== '') {
            $stmt = $db->prepare('SELECT id FROM students WHERE roll_number = ? LIMIT 1');
            $stmt->execute([$rollNumber]);
            if ($stmt->fetch()) $errors[] = 'This roll number is already registered.';
        }

        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors];
        }

        $roleId = (int)($db->query("SELECT id FROM roles WHERE name = 'student'")->fetchColumn() ?: 0);
        if (!$roleId) {
            return ['ok' => false, 'errors' => ['System configuration error.']];
        }

        try {
            $db->beginTransaction();
            $db->prepare('INSERT INTO users (role_id, email, password_hash, status) VALUES (?, ?, ?, ?)')
               ->execute([$roleId, $email, password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]), 'active']);
            $userId = (int)$db->lastInsertId();
            $db->prepare('INSERT INTO students (user_id, roll_number, first_name, last_name, department, degree, batch_year, cgpa, profile_complete_pct) VALUES (?,?,?,?,?,?,?,?,?)')
               ->execute([$userId, $rollNumber, $firstName, $lastName, $department, $degree, $batchYear, $cgpa, calculate_profile_completion([
                   'first_name' => $firstName, 'last_name' => $lastName, 'roll_number' => $rollNumber,
                   'department' => $department, 'degree' => $degree, 'batch_year' => $batchYear, 'cgpa' => $cgpa,
               ])]);
            $db->commit();
        } catch (PDOException $e) {
            $db->rollBack();
            return ['ok' => false, 'errors' => ['Could not create the student account. Please try again.']];
        }

        return ['ok' => true, 'errors' => [], 'user_id' => $userId];
    }

    /**
     * Admin edits a student's academic/contact profile. Name and roll number
     * are institutional identifiers and remain fixed (same rule as the
     * student-facing editor).
     */
    public static function updateStudent(int $studentId, array $post): array
    {
        $db = get_db();
        $stmt = $db->prepare('SELECT id FROM students WHERE id = ? LIMIT 1');
        $stmt->execute([$studentId]);
        if (!$stmt->fetch()) {
            return ['ok' => false, 'errors' => ['Student not found.']];
        }

        $phone      = sanitize_input($post['phone'] ?? '');
        $department = sanitize_input($post['department'] ?? '');
        $degree     = sanitize_input($post['degree'] ?? '');
        $batchYear  = (int)($post['batch_year'] ?? 0);
        $cgpa       = (float)($post['cgpa'] ?? 0);
        $backlogs   = (int)($post['active_backlogs'] ?? 0);
        $skills     = sanitize_input($post['skills'] ?? '');

        $errors = [];
        if ($phone !== '' && !preg_match('/^[0-9+\-\s()]{6,20}$/', $phone)) $errors[] = 'Please enter a valid phone number.';
        if ($department === '') $errors[] = 'Department is required.';
        if ($degree === '')     $errors[] = 'Degree is required.';
        if ($batchYear < 2000 || $batchYear > 2100) $errors[] = 'Please enter a valid batch year.';
        if ($cgpa < 0 || $cgpa > 10) $errors[] = 'CGPA must be between 0.00 and 10.00.';
        if ($backlogs < 0 || $backlogs > 50) $errors[] = 'Active backlogs must be between 0 and 50.';
        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors];
        }

        $db->prepare('UPDATE students SET phone = ?, department = ?, degree = ?, batch_year = ?, cgpa = ?, active_backlogs = ?, skills = ? WHERE id = ?')
           ->execute([$phone ?: null, $department, $degree, $batchYear, $cgpa, $backlogs, $skills ?: null, $studentId]);
        return ['ok' => true, 'errors' => []];
    }

    /**
     * Activate / deactivate a user account (student or company login).
     * Deactivated users are rejected at login by AuthController::login().
     * An admin cannot deactivate their own account.
     */
    public static function setUserStatus(int $adminUserId, int $targetUserId, string $status): array
    {
        if (!in_array($status, ['active', 'inactive'], true)) {
            return ['ok' => false, 'errors' => ['Invalid account status.']];
        }
        if ($targetUserId === $adminUserId) {
            return ['ok' => false, 'errors' => ['You cannot deactivate your own admin account.']];
        }

        $db   = get_db();
        $stmt = $db->prepare(
            'SELECT u.id, u.status, r.name AS role_name
               FROM users u JOIN roles r ON r.id = u.role_id
              WHERE u.id = ? LIMIT 1'
        );
        $stmt->execute([$targetUserId]);
        $user = $stmt->fetch();

        if (!$user) {
            return ['ok' => false, 'errors' => ['Account not found.']];
        }
        if ($user['role_name'] === 'admin') {
            return ['ok' => false, 'errors' => ['Admin accounts cannot be deactivated here.']];
        }
        if ($user['status'] === $status) {
            return ['ok' => false, 'errors' => ['Account is already ' . $status . '.']];
        }

        $db->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$status, $targetUserId]);
        return ['ok' => true, 'errors' => []];
    }

    /**
     * Delete a student account. Only allowed when the student has zero
     * applications — dependent history is never silently orphaned or wiped
     * (recommend deactivation instead, which is always available).
     */
    public static function deleteStudent(int $studentId): array
    {
        $db   = get_db();
        $stmt = $db->prepare(
            'SELECT s.id, u.id AS user_id, u.email
               FROM students s JOIN users u ON u.id = s.user_id
              WHERE s.id = ? LIMIT 1'
        );
        $stmt->execute([$studentId]);
        $student = $stmt->fetch();
        if (!$student) {
            return ['ok' => false, 'errors' => ['Student not found.']];
        }

        $stmt = $db->prepare('SELECT COUNT(*) FROM applications WHERE student_id = ?');
        $stmt->execute([$studentId]);
        if ((int)$stmt->fetchColumn() > 0) {
            return ['ok' => false, 'errors' => ['This student has applications on record and cannot be deleted. Deactivate the account instead.']];
        }

        $db->prepare('DELETE FROM users WHERE id = ?')->execute([(int)$student['user_id']]); // cascades students row
        return ['ok' => true, 'errors' => [], 'email' => $student['email']];
    }

    // =====================================================
    // COMPANY MUTATIONS (Hardening Item 7)
    // =====================================================

    /** Admin edits a company profile. */
    public static function updateCompany(int $companyId, array $post): array
    {
        $db = get_db();
        $stmt = $db->prepare('SELECT id FROM companies WHERE id = ? LIMIT 1');
        $stmt->execute([$companyId]);
        if (!$stmt->fetch()) {
            return ['ok' => false, 'errors' => ['Company not found.']];
        }

        $name          = sanitize_input($post['name'] ?? '');
        $industry      = sanitize_input($post['industry'] ?? '');
        $website       = sanitize_input($post['website'] ?? '');
        $location      = sanitize_input($post['location'] ?? '');
        $contactPerson = sanitize_input($post['contact_person'] ?? '');
        $contactPhone  = sanitize_input($post['contact_phone'] ?? '');

        $errors = [];
        if ($name === '') $errors[] = 'Company name is required.';
        if ($website !== '' && !filter_var($website, FILTER_VALIDATE_URL)) $errors[] = 'Please enter a valid website URL.';
        if ($contactPhone !== '' && !preg_match('/^[0-9+\-\s()]{6,20}$/', $contactPhone)) $errors[] = 'Please enter a valid contact phone number.';
        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors];
        }

        $db->prepare('UPDATE companies SET name = ?, industry = ?, website = ?, location = ?, contact_person = ?, contact_phone = ? WHERE id = ?')
           ->execute([$name, $industry ?: null, $website ?: null, $location ?: null, $contactPerson ?: null, $contactPhone ?: null, $companyId]);
        return ['ok' => true, 'errors' => []];
    }

    // =====================================================
    // DRIVE MUTATIONS (Hardening Item 7 — no per-job approval; Decision 1)
    // =====================================================

    /** Fetch one drive for admin edit (any company). */
    public static function getDrive(int $jobId): ?array
    {
        $stmt = get_db()->prepare('SELECT j.*, c.name AS company_name FROM jobs j JOIN companies c ON c.id = j.company_id WHERE j.id = ? LIMIT 1');
        $stmt->execute([$jobId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** Admin edits core drive fields (title, location, package, vacancies, deadline). */
    public static function updateDrive(int $jobId, array $post): array
    {
        $db = get_db();
        $stmt = $db->prepare('SELECT id FROM jobs WHERE id = ? LIMIT 1');
        $stmt->execute([$jobId]);
        if (!$stmt->fetch()) {
            return ['ok' => false, 'errors' => ['Drive not found.']];
        }

        $title     = sanitize_input($post['title'] ?? '');
        $location  = sanitize_input($post['location'] ?? '');
        $salary    = sanitize_input($post['salary_package'] ?? '');
        $vacancies = (int)($post['vacancies'] ?? 0);
        $deadline  = sanitize_input($post['deadline'] ?? '');

        $errors = [];
        if ($title === '')    $errors[] = 'Drive title is required.';
        if ($location === '') $errors[] = 'Location is required.';
        if ($salary === '')   $errors[] = 'Salary / package is required.';
        if ($vacancies < 1 || $vacancies > 1000) $errors[] = 'Vacancies must be between 1 and 1000.';
        $deadlineSql = null;
        if ($deadline === '' || ($ts = strtotime($deadline)) === false) {
            $errors[] = 'Please enter a valid application deadline.';
        } else {
            $deadlineSql = date('Y-m-d H:i:s', $ts);
        }
        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors];
        }

        $db->prepare('UPDATE jobs SET title = ?, location = ?, salary_package = ?, vacancies = ?, deadline = ? WHERE id = ?')
           ->execute([$title, $location, $salary, $vacancies, $deadlineSql, $jobId]);
        return ['ok' => true, 'errors' => []];
    }

    /** Admin closes a drive (status → closed). */
    public static function closeDrive(int $jobId): array
    {
        $db = get_db();
        $stmt = $db->prepare("UPDATE jobs SET status = 'closed' WHERE id = ? AND status IN ('active', 'draft')");
        $stmt->execute([$jobId]);
        if ($stmt->rowCount() !== 1) {
            return ['ok' => false, 'errors' => ['Drive not found or already closed.']];
        }
        return ['ok' => true, 'errors' => []];
    }

    /** Admin deletes a drive — only when it has zero applications. */
    public static function deleteDrive(int $jobId): array
    {
        $db   = get_db();
        $stmt = $db->prepare('SELECT COUNT(*) FROM applications WHERE job_id = ?');
        $stmt->execute([$jobId]);
        if ((int)$stmt->fetchColumn() > 0) {
            return ['ok' => false, 'errors' => ['This drive has applications on record and cannot be deleted. Close it instead.']];
        }

        $stmt = $db->prepare('DELETE FROM jobs WHERE id = ?');
        $stmt->execute([$jobId]);
        if ($stmt->rowCount() !== 1) {
            return ['ok' => false, 'errors' => ['Drive not found.']];
        }
        return ['ok' => true, 'errors' => []];
    }

    // =====================================================
    // CONTACT MESSAGE INBOX
    // =====================================================

    public static function listMessages(): array
    {
        return get_db()->query(
            'SELECT * FROM contact_messages ORDER BY created_at DESC, id DESC'
        )->fetchAll();
    }

    /** Mark a message read or replied (admin inbox action). */
    public static function setMessageStatus(int $messageId, string $status): array
    {
        if (!in_array($status, ['read', 'replied', 'unread'], true)) {
            return ['ok' => false, 'errors' => ['Invalid message status.']];
        }
        $stmt = get_db()->prepare('UPDATE contact_messages SET status = ? WHERE id = ?');
        $stmt->execute([$status, $messageId]);
        return ['ok' => true, 'errors' => []];
    }

    // =====================================================
    // REPORTS (real queries — no hard-coded numbers)
    // =====================================================

    /** Placement + application progress per department/branch. */
    public static function reportByDepartment(): array
    {
        return get_db()->query(
            "SELECT s.department,
                    COUNT(DISTINCT s.id) AS students,
                    (SELECT COUNT(*) FROM applications a JOIN students s2 ON s2.id = a.student_id WHERE s2.department = s.department) AS applications,
                    (SELECT COUNT(*) FROM applications a JOIN students s3 ON s3.id = a.student_id WHERE s3.department = s.department AND a.status IN ('shortlisted','selected')) AS shortlisted,
                    (SELECT COUNT(*) FROM placements p JOIN students s4 ON s4.id = p.student_id WHERE s4.department = s.department AND p.status = 'accepted') AS placed
               FROM students s
              GROUP BY s.department
              ORDER BY placed DESC, students DESC"
        )->fetchAll();
    }

    /** Cohort progress per batch year. */
    public static function reportByBatch(): array
    {
        return get_db()->query(
            "SELECT s.batch_year,
                    COUNT(DISTINCT s.id) AS students,
                    (SELECT COUNT(*) FROM applications a JOIN students s2 ON s2.id = a.student_id WHERE s2.batch_year = s.batch_year) AS applications,
                    (SELECT COUNT(*) FROM placements p JOIN students s3 ON s3.id = p.student_id WHERE s3.batch_year = s.batch_year AND p.status = 'accepted') AS placed
               FROM students s
              GROUP BY s.batch_year
              ORDER BY s.batch_year ASC"
        )->fetchAll();
    }

    /** Company-wise participation: drives, applications, accepted placements. */
    public static function reportByCompany(): array
    {
        return get_db()->query(
            "SELECT c.name AS company_name, c.approval_status,
                    (SELECT COUNT(*) FROM jobs j WHERE j.company_id = c.id) AS drives,
                    (SELECT COUNT(*) FROM applications a JOIN jobs j2 ON j2.id = a.job_id WHERE j2.company_id = c.id) AS applications,
                    (SELECT COUNT(*) FROM placements p WHERE p.company_id = c.id AND p.status = 'accepted') AS placements_accepted
               FROM companies c
              ORDER BY placements_accepted DESC, applications DESC"
        )->fetchAll();
    }

    /** Overall placed vs unplaced students. */
    public static function reportPlacedUnplaced(): array
    {
        $db = get_db();
        $total  = (int)$db->query('SELECT COUNT(*) FROM students')->fetchColumn();
        $placed = (int)$db->query("SELECT COUNT(DISTINCT student_id) FROM placements WHERE status = 'accepted'")->fetchColumn();
        return ['total' => $total, 'placed' => $placed, 'unplaced' => $total - $placed];
    }
}
