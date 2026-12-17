<?php
/**
 * CampusHire — College Student Placement Management System
 * StudentController — Profile Management, Resume Upload & Eligibility Engine
 *
 * OWNERSHIP RULE: every profile read/write is scoped to the authenticated
 * student's own row via `user_id` taken from the session — never from
 * request input. A student can never read or modify another student's record.
 *
 * ELIGIBILITY ENGINE (server-side, reusable by Phase 5 application flow):
 * Evaluates a student against a drive's published criteria exactly as
 * stored in the `jobs` table (min_cgpa, allowed_departments,
 * eligible_batch_years, max_backlogs). No hidden rules; no client input
 * participates in the evaluation — only the authenticated student's
 * database record and the drive row.
 *
 * DECISION 2 (Placement Freeze): `is_application_frozen` is surfaced to
 * the UI here; application submission (Phase 5) must refuse to apply
 * while the flag is TRUE.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

class StudentController
{
    // =====================================================
    // PROFILE
    // =====================================================

    /**
     * Fetch the authenticated student's own profile row.
     *
     * @param int $userId Session user id
     * @return array|null
     */
    public static function getOwnStudent(int $userId): ?array
    {
        $db   = get_db();
        $stmt = $db->prepare('SELECT * FROM students WHERE user_id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Update the authenticated student's own profile (PRD 6.2 fields)
     * and recalculate profile completion using the shared helper.
     *
     * Editable fields: phone, gender, dob, department, degree, batch_year,
     * cgpa, tenth_percentage, twelfth_percentage, skills.
     * (first_name/last_name/roll_number are set at registration.)
     *
     * @param int   $userId Session user id (ownership scope)
     * @param array $post
     * @return array ['ok' => bool, 'errors' => string[]]
     */
    public static function updateProfile(int $userId, array $post): array
    {
        $student = self::getOwnStudent($userId);
        if (!$student) {
            return ['ok' => false, 'errors' => ['Student profile not found.']];
        }

        $phone       = sanitize_input($post['phone'] ?? '');
        $gender      = sanitize_input($post['gender'] ?? '');
        $dob         = sanitize_input($post['dob'] ?? '');
        $department  = sanitize_input($post['department'] ?? '');
        $degree      = sanitize_input($post['degree'] ?? '');
        $batchYear   = (int)($post['batch_year'] ?? 0);
        $cgpa        = (float)($post['cgpa'] ?? 0);
        $tenth       = (float)($post['tenth_percentage'] ?? 0);
        $twelfth     = (float)($post['twelfth_percentage'] ?? 0);
        $skills      = sanitize_input($post['skills'] ?? '');

        $errors = [];

        if ($phone !== '' && !preg_match('/^[0-9+\-\s()]{6,20}$/', $phone)) {
            $errors[] = 'Please enter a valid phone number.';
        }
        if ($gender !== '' && !in_array($gender, ['male', 'female', 'other'], true)) {
            $errors[] = 'Please select a valid gender.';
        }
        if ($dob !== '') {
            $ts = strtotime($dob);
            if ($ts === false || $ts > time()) {
                $errors[] = 'Please enter a valid date of birth (in the past).';
            } else {
                $dob = date('Y-m-d', $ts);
            }
        }
        if ($department === '') $errors[] = 'Department is required.';
        if ($degree === '')     $errors[] = 'Degree is required.';
        if ($batchYear < 2000 || $batchYear > 2100) $errors[] = 'Please enter a valid batch year.';
        if ($cgpa < 0 || $cgpa > 10)   $errors[] = 'CGPA must be between 0.00 and 10.00.';
        if ($tenth < 0 || $tenth > 100)   $errors[] = '10th percentage must be between 0 and 100.';
        if ($twelfth < 0 || $twelfth > 100) $errors[] = '12th percentage must be between 0 and 100.';

        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors];
        }

        // Recalculate completion from the merged profile state
        $merged = array_merge($student, [
            'phone'              => $phone ?: null,
            'gender'             => $gender ?: null,
            'dob'                => $dob ?: null,
            'department'         => $department,
            'degree'             => $degree,
            'batch_year'         => $batchYear,
            'cgpa'               => $cgpa,
            'tenth_percentage'   => $tenth ?: null,
            'twelfth_percentage' => $twelfth ?: null,
            'skills'             => $skills ?: null,
        ]);
        $completion = calculate_profile_completion($merged);

        try {
            $db   = get_db();
            $stmt = $db->prepare(
                'UPDATE students
                    SET phone = ?, gender = ?, dob = ?, department = ?, degree = ?,
                        batch_year = ?, cgpa = ?, tenth_percentage = ?, twelfth_percentage = ?,
                        skills = ?, profile_complete_pct = ?
                  WHERE user_id = ?'
            );
            $stmt->execute([
                $phone ?: null, $gender ?: null, $dob ?: null, $department, $degree,
                $batchYear, $cgpa, $tenth ?: null, $twelfth ?: null,
                $skills ?: null, $completion,
                $userId,
            ]);
        } catch (PDOException $e) {
            return ['ok' => false, 'errors' => ['Could not update your profile right now. Please try again.']];
        }

        return ['ok' => true, 'errors' => [], 'completion' => $completion];
    }

    // =====================================================
    // RESUME UPLOAD
    // =====================================================

    /**
     * Validate an uploaded resume file (pure check — safe to unit test).
     * PDF only: extension check, real finfo MIME sniffing, size limit.
     * Anything not a genuine PDF (including executables disguised with a
     * .pdf extension) is rejected by content sniffing.
     *
     * @param array $file One element of $_FILES
     * @return string[] Validation error list (empty = valid)
     */
    public static function validateResumeFile(array $file): array
    {
        $errors = [];

        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $errors[] = 'Please choose a resume file to upload.';
            return $errors;
        }

        if (($file['size'] ?? 0) <= 0) {
            $errors[] = 'The selected file is empty.';
            return $errors;
        }

        if ($file['size'] > MAX_UPLOAD_SIZE_BYTES) {
            $errors[] = 'Resume must be ' . (MAX_UPLOAD_SIZE_BYTES / 1024 / 1024) . ' MB or smaller.';
        }

        $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
        if ($ext !== 'pdf') {
            $errors[] = 'Resume must be a PDF file.';
        }

        // Real MIME sniffing — never trust the client-supplied type
        $mime = '';
        if (is_readable($file['tmp_name'] ?? '')) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime  = (string)$finfo->file($file['tmp_name']);
        }
        if (!in_array($mime, ALLOWED_RESUME_MIME_TYPES, true)) {
            $errors[] = 'The file content is not a valid PDF document.';
        }

        // Strict content check: a genuine PDF always begins with '%PDF-'.
        // libmagic can classify polyglot files (e.g. script payloads with an
        // embedded %PDF marker) as application/pdf — the header check blocks
        // executable uploads that mimic the PDF magic.
        if ($errors === [] && is_readable($file['tmp_name'] ?? '')) {
            $head = (string)file_get_contents($file['tmp_name'], false, null, 0, 8);
            if (!str_starts_with($head, '%PDF-')) {
                $errors[] = 'The file content is not a valid PDF document.';
            }
        }

        return $errors;
    }

    /**
     * Persist a validated resume upload for the authenticated student.
     * Generates a safe random filename, stores it under uploads/resumes/,
     * and removes the previous resume file.
     *
     * @param int   $userId Session user id (ownership scope)
     * @param array $file   One element of $_FILES
     * @return array ['ok' => bool, 'errors' => string[], 'path' => ?string]
     */
    public static function uploadResume(int $userId, array $file): array
    {
        $errors = self::validateResumeFile($file);
        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors, 'path' => null];
        }

        $student = self::getOwnStudent($userId);
        if (!$student) {
            return ['ok' => false, 'errors' => ['Student profile not found.'], 'path' => null];
        }

        if (!is_dir(RESUME_UPLOAD_DIR)) {
            @mkdir(RESUME_UPLOAD_DIR, 0755, true);
        }

        $name = 'resume_u' . $userId . '_' . bin2hex(random_bytes(8)) . '.pdf';
        $dest = RESUME_UPLOAD_DIR . $name;

        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            return ['ok' => false, 'errors' => ['Could not store the uploaded resume. Please try again.'], 'path' => null];
        }

        // Remove the previous resume file to avoid orphaned uploads
        $oldPath = (string)($student['resume_path'] ?? '');
        if ($oldPath !== '') {
            $oldFile = ROOT_DIR . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $oldPath);
            if (strpos($oldPath, 'uploads/resumes/') === 0 && is_file($oldFile)) {
                @unlink($oldFile);
            }
        }

        // Persist path + recalculated completion (resume_path carries 10%)
        $merged     = array_merge($student, ['resume_path' => 'uploads/resumes/' . $name]);
        $completion = calculate_profile_completion($merged);

        $db   = get_db();
        $stmt = $db->prepare('UPDATE students SET resume_path = ?, profile_complete_pct = ? WHERE user_id = ?');
        $stmt->execute(['uploads/resumes/' . $name, $completion, $userId]);

        return ['ok' => true, 'errors' => [], 'path' => 'uploads/resumes/' . $name];
    }

    // =====================================================
    // PROFILE PHOTO UPLOAD (Hardening Item 8)
    // =====================================================

    /**
     * Validate an uploaded profile photo (pure check — safe to unit test).
     * Same secure approach as company logos: extension whitelist + real
     * finfo MIME sniffing + size limit. Executables/polyglots fail the
     * content check.
     */
    public static function validateAvatarFile(array $file): array
    {
        $errors = [];

        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $errors[] = 'Please choose a photo to upload.';
            return $errors;
        }
        if (($file['size'] ?? 0) <= 0) {
            $errors[] = 'The selected file is empty.';
            return $errors;
        }
        if ($file['size'] > MAX_UPLOAD_SIZE_BYTES) {
            $errors[] = 'Photo must be ' . (MAX_UPLOAD_SIZE_BYTES / 1024 / 1024) . ' MB or smaller.';
        }

        $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $errors[] = 'Photo must be a JPG, PNG, or WebP file.';
        }

        $mime = '';
        if (is_readable($file['tmp_name'] ?? '')) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime  = (string)$finfo->file($file['tmp_name']);
        }
        if (!in_array($mime, ALLOWED_IMAGE_MIME_TYPES, true)) {
            $errors[] = 'The file content is not a valid image (JPG, PNG, or WebP required).';
        }

        return $errors;
    }

    /**
     * Persist a validated avatar for the authenticated student.
     * Random filename under uploads/avatars/; previous avatar removed.
     */
    public static function uploadAvatar(int $userId, array $file): array
    {
        $errors = self::validateAvatarFile($file);
        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors, 'path' => null];
        }

        $student = self::getOwnStudent($userId);
        if (!$student) {
            return ['ok' => false, 'errors' => ['Student profile not found.'], 'path' => null];
        }

        $dir = AVATAR_UPLOAD_DIR;
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $name = 'avatar_u' . $userId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        $dest = $dir . $name;

        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            return ['ok' => false, 'errors' => ['Could not store the uploaded photo. Please try again.'], 'path' => null];
        }

        // Remove previous avatar
        $oldPath = (string)($student['avatar_path'] ?? '');
        if ($oldPath !== '') {
            $oldFile = ROOT_DIR . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $oldPath);
            if (strpos($oldPath, 'uploads/avatars/') === 0 && is_file($oldFile)) {
                $ok = @unlink($oldFile);
                file_put_contents(ROOT_DIR . '/storage/av_debug.log', "old={$oldFile} isfile=" . var_export(is_file($oldFile), true) . " unlink=" . var_export($ok, true) . " err=" . json_encode(error_get_last()) . PHP_EOL, FILE_APPEND);
            } else {
                file_put_contents(ROOT_DIR . '/storage/av_debug.log', "skip old={$oldFile} isfile=" . var_export(is_file($oldFile), true) . PHP_EOL, FILE_APPEND);
            }
        }

        $db   = get_db();
        $db->prepare('UPDATE students SET avatar_path = ? WHERE user_id = ?')
           ->execute(['uploads/avatars/' . $name, $userId]);

        return ['ok' => true, 'errors' => [], 'path' => 'uploads/avatars/' . $name];
    }

    /**
     * Remove the student's avatar (ownership-scoped).
     */
    public static function removeAvatar(int $userId): array
    {
        $student = self::getOwnStudent($userId);
        if (!$student || empty($student['avatar_path'])) {
            return ['ok' => true, 'errors' => []];
        }

        $oldFile = ROOT_DIR . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string)$student['avatar_path']);
        if (strpos((string)$student['avatar_path'], 'uploads/avatars/') === 0 && is_file($oldFile)) {
            @unlink($oldFile);
        }
        get_db()->prepare('UPDATE students SET avatar_path = NULL WHERE user_id = ?')->execute([$userId]);
        return ['ok' => true, 'errors' => []];
    }

    // =====================================================
    // ELIGIBILITY ENGINE
    // =====================================================

    /**
     * Evaluate a student against one drive's eligibility criteria.
     *
     * Rules (exactly the criteria published on the drive — nothing more):
     *   - CGPA:            student.cgpa >= job.min_cgpa
     *   - Department:      student.department in job.allowed_departments
     *   - Batch year:      student.batch_year in job.eligible_batch_years
     *   - Active backlogs: student.active_backlogs <= job.max_backlogs
     *
     * @param array $student Row from `students`
     * @param array $job     Row from `jobs`
     * @return array ['eligible' => bool, 'reasons' => string[]]
     */
    public static function evaluateEligibility(array $student, array $job): array
    {
        $reasons = [];

        $minCgpa = (float)$job['min_cgpa'];
        if ((float)$student['cgpa'] < $minCgpa) {
            $reasons[] = sprintf('Requires minimum CGPA %.2f (your CGPA: %.2f).', $minCgpa, (float)$student['cgpa']);
        }

        $allowed = array_map('trim', explode(',', (string)$job['allowed_departments']));
        if (!in_array((string)$student['department'], $allowed, true)) {
            $reasons[] = 'Your department is not among the eligible departments for this drive.';
        }

        $batches = array_map('trim', explode(',', (string)$job['eligible_batch_years']));
        if (!in_array((string)$student['batch_year'], $batches, true)) {
            $reasons[] = sprintf('Open to batch year(s) %s (your batch: %d).', implode(', ', $batches), (int)$student['batch_year']);
        }

        $maxBacklogs = (int)$job['max_backlogs'];
        if ((int)$student['active_backlogs'] > $maxBacklogs) {
            $reasons[] = sprintf('Allows at most %d active backlog(s) (you have %d).', $maxBacklogs, (int)$student['active_backlogs']);
        }

        return ['eligible' => empty($reasons), 'reasons' => $reasons];
    }

    /**
     * All published (active) drives from approved companies, each annotated
     * with the authenticated student's server-side eligibility result.
     *
     * @param int $userId Session user id
     * @return array[] Each row: drive fields + company_name + ['eligibility' => result]
     */
    public static function listDrivesWithEligibility(int $userId): array
    {
        $student = self::getOwnStudent($userId);
        if (!$student) {
            return [];
        }

        $db   = get_db();
        $stmt = $db->prepare(
            "SELECT j.*, c.name AS company_name
               FROM jobs j
               JOIN companies c ON c.id = j.company_id
              WHERE j.status = 'active' AND c.approval_status = 'approved'
              ORDER BY j.deadline ASC, j.id ASC"
        );
        $stmt->execute();

        $drives = [];
        foreach ($stmt->fetchAll() as $job) {
            $job['eligibility'] = self::evaluateEligibility($student, $job);
            $drives[] = $job;
        }
        return $drives;
    }

    /**
     * Discovery WITH search/filters (Hardening Item 5).
     *
     * Filters narrow the pool BEFORE the eligibility engine runs — they can
     * never grant eligibility the engine denies, and the eligible-only
     * filter is applied AFTER per-drive evaluation (so it can only remove
     * rows, never create eligibility). All SQL values are bound parameters.
     *
     * Supported filters (all optional):
     *   q           text match on title / description / location / company
     *   company_id  exact drive owner
     *   job_type    full_time | internship | internship_plus_fte
     *   location    text match
     *   min_lpa     numeric heuristic on the free-text salary_package field
     *               (extracts the first number, interpreted as LPA — the
     *               schema stores salary as VARCHAR, so this is best-effort)
     *   eligibility 'eligible' → post-filter to drives the student passes
     */
    public static function searchDrivesWithEligibility(int $userId, array $filters = []): array
    {
        $student = self::getOwnStudent($userId);
        if (!$student) {
            return [];
        }

        $db     = get_db();
        $sql    = "SELECT j.*, c.name AS company_name
                     FROM jobs j
                     JOIN companies c ON c.id = j.company_id
                    WHERE j.status = 'active' AND c.approval_status = 'approved'";
        $params = [];

        $q = sanitize_input($filters['q'] ?? '');
        if ($q !== '') {
            $sql .= ' AND (j.title LIKE ? OR j.description LIKE ? OR j.location LIKE ? OR c.name LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like);
        }

        $companyId = (int)($filters['company_id'] ?? 0);
        if ($companyId > 0) {
            $sql .= ' AND c.id = ?';
            $params[] = $companyId;
        }

        $jobType = sanitize_input($filters['job_type'] ?? '');
        if (in_array($jobType, ['full_time', 'internship', 'internship_plus_fte'], true)) {
            $sql .= ' AND j.job_type = ?';
            $params[] = $jobType;
        }

        $location = sanitize_input($filters['location'] ?? '');
        if ($location !== '') {
            $sql .= ' AND j.location LIKE ?';
            $params[] = '%' . $location . '%';
        }

        $minLpa = (float)($filters['min_lpa'] ?? 0);
        $salaryFiltered = $minLpa > 0;

        $sql .= ' ORDER BY j.deadline ASC, j.id ASC';
        $stmt = $db->prepare($sql);
        $stmt->execute($params);

        $drives = [];
        foreach ($stmt->fetchAll() as $job) {
            // Salary heuristic (free-text column) — post-fetch numeric match
            if ($salaryFiltered) {
                if (!preg_match('/([\d]+(?:\.\d+)?)/', (string)$job['salary_package'], $m) || (float)$m[1] < $minLpa) {
                    continue;
                }
            }

            $job['eligibility'] = self::evaluateEligibility($student, $job);

            // Eligible-only is applied AFTER evaluation — a display filter,
            // never a source of eligibility
            if (($filters['eligibility'] ?? '') === 'eligible' && !$job['eligibility']['eligible']) {
                continue;
            }

            $drives[] = $job;
        }
        return $drives;
    }

    /** Distinct companies that own at least one active drive (filter dropdown). */
    public static function activeDriveCompanies(): array
    {
        return get_db()->query(
            "SELECT DISTINCT c.id, c.name
               FROM companies c
               JOIN jobs j ON j.company_id = c.id
              WHERE j.status = 'active' AND c.approval_status = 'approved'
              ORDER BY c.name ASC"
        )->fetchAll();
    }

    // =====================================================
    // DASHBOARD KPIs
    // =====================================================

    /**
     * Dashboard KPI block for the authenticated student.
     *
     * @param int $userId Session user id
     * @return array ['total_applications','shortlisted','profile_completion','active_drives','frozen','recent_drives']
     */
    public static function getDashboardStats(int $userId): array
    {
        $student = self::getOwnStudent($userId);
        $db      = get_db();

        $stmtApps = $db->prepare(
            'SELECT COUNT(*) FROM applications a JOIN students s ON s.id = a.student_id WHERE s.user_id = ?'
        );
        $stmtApps->execute([$userId]);
        $totalApps = (int)$stmtApps->fetchColumn();

        $stmtShort = $db->prepare(
            "SELECT COUNT(*) FROM applications a JOIN students s ON s.id = a.student_id
              WHERE s.user_id = ? AND (a.status = 'shortlisted' OR a.status = 'selected')"
        );
        $stmtShort->execute([$userId]);
        $shortlisted = (int)$stmtShort->fetchColumn();

        $activeDrives = (int)$db->query(
            "SELECT COUNT(*) FROM jobs j JOIN companies c ON c.id = j.company_id
              WHERE j.status = 'active' AND c.approval_status = 'approved'"
        )->fetchColumn();

        $recent = $db->query(
            "SELECT j.id, j.title, j.location, j.salary_package, j.deadline, c.name AS company_name
               FROM jobs j JOIN companies c ON c.id = j.company_id
              WHERE j.status = 'active' AND c.approval_status = 'approved'
              ORDER BY j.deadline ASC LIMIT 3"
        )->fetchAll();

        return [
            'total_applications' => $totalApps,
            'shortlisted'        => $shortlisted,
            'profile_completion' => $student ? (int)$student['profile_complete_pct'] : 0,
            'active_drives'      => $activeDrives,
            'frozen'             => $student ? (bool)$student['is_application_frozen'] : false,
            'recent_drives'      => $recent,
            // Hardening Item 10: interview + offer widgets
            'upcoming_interviews'=> self::listUpcomingStudentInterviews($userId, 3),
            'pending_offers'     => self::countPendingOffers($userId),
        ];
    }

    /** Next scheduled interviews for the student's applications (for the dashboard widget). */
    public static function listUpcomingStudentInterviews(int $userId, int $limit = 3): array
    {
        $db   = get_db();
        $stmt = $db->prepare(
            "SELECT i.*, j.title AS job_title, c.name AS company_name
               FROM interviews i
               JOIN applications a ON a.id = i.application_id
               JOIN students s     ON s.id = a.student_id
               JOIN jobs j         ON j.id = a.job_id
               JOIN companies c    ON c.id = j.company_id
              WHERE s.user_id = ? AND i.status = 'scheduled' AND i.scheduled_at >= NOW()
              ORDER BY i.scheduled_at ASC
              LIMIT " . (int)$limit
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    /** Count of placement offers awaiting the student's response. */
    public static function countPendingOffers(int $userId): int
    {
        $db   = get_db();
        $stmt = $db->prepare(
            "SELECT COUNT(*)
               FROM placements p
               JOIN students s ON s.id = p.student_id
              WHERE s.user_id = ? AND p.status = 'offered'"
        );
        $stmt->execute([$userId]);
        return (int)$stmt->fetchColumn();
    }
}
