<?php
/**
 * CampusHire — College Student Placement Management System
 * ApplicationController — Apply, Withdraw, Pipeline Stages, Recruiter
 * Shortlisting/Rejection, and Interview Scheduling
 *
 * OWNERSHIP RULES (enforced in SQL, never via request input):
 *   - Student mutations scope on `students.user_id` = session user id.
 *   - Company mutations join `jobs.company_id` → `companies.user_id` = session
 *     user id, so a company can only ever see or touch its own drives'
 *     applications and interviews.
 *
 * PIPELINE STATE (existing schema only — nothing invented):
 *   current_stage: applied → assessment → technical_interview →
 *                  hr_interview → selected   (rejected / withdrawn terminal)
 *   status:        in_progress → shortlisted → selected
 *                  (rejected / withdrawn terminal)
 *
 * Explicit server-side transitions:
 *   apply()      → stage 'applied', status 'in_progress'
 *   shortlist()  → status 'shortlisted' (stage unchanged)
 *   reject()     → status 'rejected', stage 'rejected' (terminal)
 *   withdraw()   → status 'withdrawn', stage 'withdrawn' (terminal);
 *                  permitted only while status = 'in_progress'
 *   scheduleInterview() → interview row + stage advance to the round's
 *                  matching stage key (assessment / technical_interview /
 *                  hr_interview) so the stepper reflects the live round
 *   recordOutcome()     → interview completed + passed/failed;
 *                  failed rejects the application (terminal)
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/StudentController.php';
require_once __DIR__ . '/../includes/notifications.php';

class ApplicationController
{
    /** Maps an interview round name to its pipeline stage key. */
    private const ROUND_STAGE_MAP = [
        'assessment'          => 'assessment',
        'technical'           => 'technical_interview',
        'tech'                => 'technical_interview',
        'hr'                  => 'hr_interview',
    ];

    // =====================================================
    // STUDENT: APPLY
    // =====================================================

    /**
     * Submit an application for the authenticated student.
     *
     * Guards (all server-side; POST/JS values are never trusted):
     *   - Decision 2 freeze: is_application_frozen blocks submission
     *   - Resume must exist on file (and on disk)
     *   - Drive must be ACTIVE and belong to an APPROVED company
     *   - Student must pass StudentController::evaluateEligibility()
     *   - No duplicate application (pre-check + UNIQUE constraint)
     *
     * @param int $userId Session user id
     * @param int $jobId  Requested drive id
     * @return array ['ok' => bool, 'errors' => string[]]
     */
    public static function apply(int $userId, int $jobId): array
    {
        $db      = get_db();
        $student = StudentController::getOwnStudent($userId);

        if (!$student) {
            return ['ok' => false, 'errors' => ['Student profile not found.']];
        }

        // Decision 2: frozen students cannot apply
        if (!empty($student['is_application_frozen'])) {
            return ['ok' => false, 'errors' => ['Your application privileges are frozen because you accepted an official placement offer.']];
        }

        // Resume required before applying
        if (empty($student['resume_path']) || !is_file(ROOT_DIR . '/' . $student['resume_path'])) {
            return ['ok' => false, 'errors' => ['Please upload your resume (PDF) on your profile before applying.']];
        }

        // Drive must exist, be active, and belong to an approved company
        $stmt = $db->prepare(
            "SELECT j.*, c.approval_status
               FROM jobs j
               JOIN companies c ON c.id = j.company_id
              WHERE j.id = ? LIMIT 1"
        );
        $stmt->execute([$jobId]);
        $job = $stmt->fetch();

        if (!$job) {
            return ['ok' => false, 'errors' => ['Placement drive not found.']];
        }
        if ($job['status'] !== 'active') {
            return ['ok' => false, 'errors' => ['This drive is not accepting applications (status: ' . $job['status'] . ').']];
        }
        if ($job['approval_status'] !== 'approved') {
            return ['ok' => false, 'errors' => ['This drive belongs to a company that is not approved by the Placement Cell.']];
        }

        // Server-side eligibility re-evaluation (never trust the client)
        $elig = StudentController::evaluateEligibility($student, $job);
        if (!$elig['eligible']) {
            return ['ok' => false, 'errors' => array_merge(['You are not eligible for this drive.'], $elig['reasons'])];
        }

        // Duplicate guard (pre-check; UNIQUE key uq_job_student is the backstop)
        $stmt = $db->prepare('SELECT id FROM applications WHERE job_id = ? AND student_id = ? LIMIT 1');
        $stmt->execute([$jobId, (int)$student['id']]);
        if ($stmt->fetch()) {
            return ['ok' => false, 'errors' => ['You have already applied to this drive.']];
        }

        try {
            $stmt = $db->prepare(
                "INSERT INTO applications (job_id, student_id, resume_path, current_stage, status)
                 VALUES (?, ?, ?, 'applied', 'in_progress')"
            );
            $stmt->execute([$jobId, (int)$student['id'], $student['resume_path']]);
        } catch (PDOException $e) {
            if (str_contains($e->getMessage(), '1062') || str_contains($e->getMessage(), 'Duplicate')) {
                return ['ok' => false, 'errors' => ['You have already applied to this drive.']];
            }
            return ['ok' => false, 'errors' => ['Could not submit your application right now. Please try again.']];
        }

        notify(
            $userId,
            'Application submitted',
            'Your application for ' . $job['title'] . ' was submitted successfully.',
            'success',
            'student/applications.php'
        );

        return ['ok' => true, 'errors' => []];
    }

    // =====================================================
    // STUDENT: LIST & WITHDRAW
    // =====================================================

    /**
     * All applications of the authenticated student with drive + company info.
     *
     * @return array[]
     */
    public static function listOwnApplications(int $userId): array
    {
        $db   = get_db();
        $stmt = $db->prepare(
            'SELECT a.*, j.title AS job_title, j.location AS job_location,
                    j.salary_package, c.name AS company_name
               FROM applications a
               JOIN students s  ON s.id = a.student_id
               JOIN jobs j      ON j.id = a.job_id
               JOIN companies c ON c.id = j.company_id
              WHERE s.user_id = ?
              ORDER BY a.applied_at DESC, a.id DESC'
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    /**
     * Withdraw an application. Permitted only while status = 'in_progress'
     * (before shortlisting and before any terminal state).
     *
     * @return array ['ok' => bool, 'errors' => string[]]
     */
    public static function withdraw(int $userId, int $applicationId): array
    {
        $db   = get_db();
        $stmt = $db->prepare(
            'SELECT a.*
               FROM applications a
               JOIN students s ON s.id = a.student_id
              WHERE a.id = ? AND s.user_id = ? LIMIT 1'
        );
        $stmt->execute([$applicationId, $userId]);
        $app = $stmt->fetch();

        if (!$app) {
            return ['ok' => false, 'errors' => ['Application not found among your applications.']];
        }

        if ($app['status'] !== 'in_progress') {
            return ['ok' => false, 'errors' => ['This application can no longer be withdrawn (status: ' . $app['status'] . ').']];
        }

        $upd = $db->prepare(
            "UPDATE applications SET current_stage = 'withdrawn', status = 'withdrawn'
              WHERE id = ? AND student_id = ?
                AND status = 'in_progress'"
        );
        $upd->execute([$applicationId, (int)$app['student_id']]);

        return ['ok' => true, 'errors' => []];
    }

    // =====================================================
    // COMPANY: APPLICANT LISTING & PIPELINE ACTIONS
    // =====================================================

    /**
     * Fetch one application owned by the authenticated company (i.e. an
     * application on one of ITS drives). Null for anything else.
     */
    public static function getOwnCompanyApplication(int $companyUserId, int $applicationId): ?array
    {
        $db   = get_db();
        $stmt = $db->prepare(
            'SELECT a.*, j.title AS job_title, j.company_id
               FROM applications a
               JOIN jobs j      ON j.id = a.job_id
               JOIN companies c ON c.id = j.company_id
              WHERE a.id = ? AND c.user_id = ? LIMIT 1'
        );
        $stmt->execute([$applicationId, $companyUserId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * List applicants across the authenticated company's drives with student
     * profile details. Optionally filter to one drive and/or by search text,
     * department, application status, or pipeline stage.
     *
     * @param int      $companyUserId Session user id
     * @param int|null $jobId         Optional drive filter (ownership-scoped)
     * @param array    $filters       q (name/roll), department, status, stage
     * @return array[]
     */
    public static function listOwnApplicants(int $companyUserId, ?int $jobId = null, array $filters = []): array
    {
        $db   = get_db();
        $sql  =
            'SELECT a.id AS application_id, a.current_stage, a.status, a.applied_at, a.resume_path,
                    s.id AS student_id, s.roll_number, s.first_name, s.last_name, s.department,
                    s.degree, s.batch_year, s.cgpa, s.active_backlogs, s.skills,
                    j.title AS job_title, j.id AS job_id
               FROM applications a
               JOIN students s   ON s.id = a.student_id
               JOIN jobs j       ON j.id = a.job_id
               JOIN companies c  ON c.id = j.company_id
              WHERE c.user_id = ?';
        $params = [$companyUserId];

        if ($jobId !== null) {
            $sql .= ' AND j.id = ?';
            $params[] = $jobId;
        }

        $q = sanitize_input($filters['q'] ?? '');
        if ($q !== '') {
            $sql .= ' AND (CONCAT(s.first_name, " ", s.last_name) LIKE ? OR s.roll_number LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like);
        }

        $department = sanitize_input($filters['department'] ?? '');
        if ($department !== '') {
            $sql .= ' AND s.department = ?';
            $params[] = $department;
        }

        $status = sanitize_input($filters['status'] ?? '');
        if (in_array($status, ['in_progress', 'shortlisted', 'selected', 'rejected', 'withdrawn'], true)) {
            $sql .= ' AND a.status = ?';
            $params[] = $status;
        }

        $stage = sanitize_input($filters['stage'] ?? '');
        if (in_array($stage, ['applied', 'assessment', 'technical_interview', 'hr_interview', 'selected', 'rejected', 'withdrawn'], true)) {
            $sql .= ' AND a.current_stage = ?';
            $params[] = $stage;
        }

        $sql .= ' ORDER BY a.applied_at DESC, a.id DESC';

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Full detail for one applicant (student + application + interview +
     * placement history) on the authenticated company's own drive.
     * Returns null when the application does not belong to this company.
     */
    public static function getOwnApplicantDetails(int $companyUserId, int $applicationId): ?array
    {
        $db   = get_db();
        $stmt = $db->prepare(
            'SELECT a.id AS application_id, a.current_stage, a.status, a.applied_at, a.resume_path, a.notes,
                    s.id AS student_id, s.roll_number, s.first_name, s.last_name, s.department,
                    s.degree, s.batch_year, s.cgpa, s.active_backlogs, s.skills, s.phone,
                    j.id AS job_id, j.title AS job_title, j.location AS job_location, j.salary_package
               FROM applications a
               JOIN students s   ON s.id = a.student_id
               JOIN jobs j       ON j.id = a.job_id
               JOIN companies c  ON c.id = j.company_id
              WHERE a.id = ? AND c.user_id = ?
              LIMIT 1'
        );
        $stmt->execute([$applicationId, $companyUserId]);
        $app = $stmt->fetch();
        if (!$app) {
            return null;
        }

        // Student login email (from users)
        $stmt = $db->prepare('SELECT u.email FROM students s JOIN users u ON u.id = s.user_id WHERE s.id = ?');
        $stmt->execute([(int)$app['student_id']]);
        $app['student_email'] = (string)($stmt->fetchColumn() ?: '');

        // Interview history for this application
        $stmt = $db->prepare('SELECT * FROM interviews WHERE application_id = ? ORDER BY round_order ASC, id ASC');
        $stmt->execute([$applicationId]);
        $app['interviews'] = $stmt->fetchAll();

        // Offer/placement history for this application
        $stmt = $db->prepare('SELECT * FROM placements WHERE application_id = ? ORDER BY id DESC');
        $stmt->execute([$applicationId]);
        $app['placements'] = $stmt->fetchAll();

        return $app;
    }

    /**
     * Shortlist an applicant on one of the authenticated company's drives.
     * Explicit transition: status in_progress → shortlisted.
     */
    public static function shortlist(int $companyUserId, int $applicationId): array
    {
        $app = self::getOwnCompanyApplication($companyUserId, $applicationId);
        if (!$app) {
            return ['ok' => false, 'errors' => ['Application not found among your company drives.']];
        }
        if ($app['status'] !== 'in_progress') {
            return ['ok' => false, 'errors' => ['Only applications in progress can be shortlisted (status: ' . $app['status'] . ').']];
        }

        $db   = get_db();
        $stmt = $db->prepare(
            "UPDATE applications SET status = 'shortlisted'
              WHERE id = ? AND status = 'in_progress'"
        );
        $stmt->execute([$applicationId]);

        notify(
            self::studentUserIdFor($app['student_id'] ?? null),
            'Application shortlisted',
            'You were shortlisted for ' . $app['job_title'] . '. Keep tracking your pipeline.',
            'success',
            'student/applications.php'
        );

        return ['ok' => true, 'errors' => []];
    }

    /**
     * Reject an applicant on one of the authenticated company's drives.
     * Explicit transition: status → rejected, stage → rejected (terminal).
     */
    public static function reject(int $companyUserId, int $applicationId): array
    {
        $app = self::getOwnCompanyApplication($companyUserId, $applicationId);
        if (!$app) {
            return ['ok' => false, 'errors' => ['Application not found among your company drives.']];
        }
        if (in_array($app['status'], ['rejected', 'withdrawn', 'selected'], true)) {
            return ['ok' => false, 'errors' => ['This application is already ' . $app['status'] . ' and cannot be rejected.']];
        }

        $db   = get_db();
        $stmt = $db->prepare(
            "UPDATE applications SET status = 'rejected', current_stage = 'rejected'
              WHERE id = ?"
        );
        $stmt->execute([$applicationId]);

        notify(
            self::studentUserIdFor($app['student_id'] ?? null),
            'Application not selected',
            'Your application for ' . $app['job_title'] . ' was not selected this time.',
            'danger',
            'student/applications.php'
        );

        return ['ok' => true, 'errors' => []];
    }

    // =====================================================
    // COMPANY: INTERVIEW SCHEDULING & OUTCOMES
    // =====================================================

    /**
     * Validate interview input (pure check — safe to unit test).
     * Expected keys: round_name, round_order, scheduled_at, mode,
     * venue_or_link, duration_minutes (optional), instructions (optional)
     *
     * @return string[] Error list (empty = valid)
     */
    public static function validateInterviewInput(array $post): array
    {
        $errors = [];

        $roundName  = sanitize_input($post['round_name'] ?? '');
        $roundOrder = (int)($post['round_order'] ?? 0);
        $scheduled  = sanitize_input($post['scheduled_at'] ?? '');
        $mode       = sanitize_input($post['mode'] ?? '');
        $venue      = sanitize_input($post['venue_or_link'] ?? '');
        $duration   = (int)($post['duration_minutes'] ?? 45);

        if ($roundName === '')                    $errors[] = 'Round name is required.';
        if (mb_strlen($roundName) > 100)          $errors[] = 'Round name must be 100 characters or fewer.';
        if ($roundOrder < 1 || $roundOrder > 20)  $errors[] = 'Round order must be between 1 and 20.';
        if ($scheduled === '') {
            $errors[] = 'Interview date & time is required.';
        } else {
            $ts = strtotime($scheduled);
            if ($ts === false) $errors[] = 'Please enter a valid interview date & time.';
        }
        if (!in_array($mode, ['online', 'offline'], true)) $errors[] = 'Mode must be online or offline.';
        if ($venue === '')                        $errors[] = ($mode === 'online' ? 'Meeting link' : 'Venue') . ' is required.';
        if ($duration < 5 || $duration > 480)     $errors[] = 'Duration must be between 5 and 480 minutes.';

        return $errors;
    }

    /**
     * Schedule an interview for an application on one of the authenticated
     * company's drives. Advances current_stage to the round's matching
     * pipeline stage (assessment / technical_interview / hr_interview)
     * so the student stepper reflects the live round. Withdrawn or rejected
     * applications cannot be scheduled.
     *
     * @return array ['ok' => bool, 'errors' => string[], 'interview_id' => ?int]
     */
    public static function scheduleInterview(int $companyUserId, int $applicationId, array $post): array
    {
        $app = self::getOwnCompanyApplication($companyUserId, $applicationId);
        if (!$app) {
            return ['ok' => false, 'errors' => ['Application not found among your company drives.'], 'interview_id' => null];
        }
        if (in_array($app['status'], ['rejected', 'withdrawn'], true)) {
            return ['ok' => false, 'errors' => ['Cannot schedule an interview for a ' . $app['status'] . ' application.'], 'interview_id' => null];
        }

        $errors = self::validateInterviewInput($post);
        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors, 'interview_id' => null];
        }

        $roundName  = sanitize_input($post['round_name']);
        $roundOrder = (int)$post['round_order'];
        $scheduled  = date('Y-m-d H:i:s', strtotime($post['scheduled_at']));
        $mode       = sanitize_input($post['mode']);
        $venue      = sanitize_input($post['venue_or_link']);
        $duration   = (int)($post['duration_minutes'] ?? 45);
        $notes      = sanitize_input($post['instructions'] ?? '');

        // Map the round to its pipeline stage (never move the pipeline backwards)
        $stage = self::stageForRound($roundName);
        $stageOrder = ['applied' => 1, 'assessment' => 2, 'technical_interview' => 3, 'hr_interview' => 4, 'selected' => 5];
        $currentNum = $stageOrder[$app['current_stage']] ?? 1;
        $targetNum  = $stageOrder[$stage] ?? 1;
        if ($targetNum < $currentNum) {
            $stage = $app['current_stage']; // keep the furthest stage reached
        }

        $db = get_db();
        try {
            $db->beginTransaction();

            $stmt = $db->prepare(
                "INSERT INTO interviews
                    (application_id, round_name, round_order, scheduled_at, duration_minutes,
                     mode, venue_or_link, instructions, status, outcome)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'scheduled', 'pending')"
            );
            $stmt->execute([$applicationId, $roundName, $roundOrder, $scheduled, $duration, $mode, $venue, $notes ?: null]);
            $interviewId = (int)$db->lastInsertId();

            // Advance the application stage for the live round
            if ($stage !== $app['current_stage']) {
                $upd = $db->prepare('UPDATE applications SET current_stage = ? WHERE id = ?');
                $upd->execute([$stage, $applicationId]);
            }

            $db->commit();
        } catch (PDOException $e) {
            $db->rollBack();
            return ['ok' => false, 'errors' => ['Could not schedule the interview right now. Please try again.'], 'interview_id' => null];
        }

        notify(
            self::studentUserIdFor($app['student_id'] ?? null),
            'Interview scheduled',
            $roundName . ' for ' . $app['job_title'] . ' is scheduled on ' . date('d M Y, h:i A', strtotime($scheduled)) . ' (' . $mode . ').',
            'info',
            'student/interviews.php'
        );

        return ['ok' => true, 'errors' => [], 'interview_id' => $interviewId];
    }

    /**
     * Record an interview outcome on one of the authenticated company's
     * interviews. completed+passed keeps the application alive;
     * completed+failed rejects the application (terminal).
     *
     * @param int    $companyUserId
     * @param int    $interviewId
     * @param string $outcome 'passed' | 'failed'
     */
    public static function recordOutcome(int $companyUserId, int $interviewId, string $outcome): array
    {
        if (!in_array($outcome, ['passed', 'failed'], true)) {
            return ['ok' => false, 'errors' => ['Invalid outcome.']];
        }

        $db   = get_db();
        $stmt = $db->prepare(
            'SELECT i.id, i.status, a.id AS application_id, a.status AS app_status
               FROM interviews i
               JOIN applications a ON a.id = i.application_id
               JOIN jobs j      ON j.id = a.job_id
               JOIN companies c ON c.id = j.company_id
              WHERE i.id = ? AND c.user_id = ? LIMIT 1'
        );
        $stmt->execute([$interviewId, $companyUserId]);
        $row = $stmt->fetch();

        if (!$row) {
            return ['ok' => false, 'errors' => ['Interview not found among your company interviews.']];
        }
        if ($row['status'] !== 'scheduled') {
            return ['ok' => false, 'errors' => ['This interview is already ' . $row['status'] . '.']];
        }

        $db->beginTransaction();
        try {
            $db->prepare("UPDATE interviews SET status = 'completed', outcome = ? WHERE id = ?")
               ->execute([$outcome, $interviewId]);

            if ($outcome === 'failed') {
                $db->prepare("UPDATE applications SET status = 'rejected', current_stage = 'rejected' WHERE id = ?")
                   ->execute([$row['application_id']]);
            }

            notify(
                self::studentUserIdForApplication($row['application_id']),
                'Interview ' . $outcome,
                'Your interview for the application was marked ' . $outcome . '.' . ($outcome === 'failed' ? ' The application was not selected.' : ''),
                $outcome === 'passed' ? 'success' : 'danger',
                'student/interviews.php'
            );

            $db->commit();
        } catch (PDOException $e) {
            $db->rollBack();
            return ['ok' => false, 'errors' => ['Could not update the interview outcome. Please try again.']];
        }

        return ['ok' => true, 'errors' => []];
    }

    /**
     * List interviews across the authenticated company's drives.
     *
     * @return array[]
     */
    public static function listOwnInterviews(int $companyUserId): array
    {
        $db   = get_db();
        $stmt = $db->prepare(
            'SELECT i.*, j.title AS job_title,
                    s.first_name, s.last_name, s.roll_number, a.id AS application_id
               FROM interviews i
               JOIN applications a ON a.id = i.application_id
               JOIN jobs j      ON j.id = a.job_id
               JOIN companies c ON c.id = j.company_id
               JOIN students s  ON s.id = a.student_id
              WHERE c.user_id = ?
              ORDER BY i.scheduled_at ASC, i.id ASC'
        );
        $stmt->execute([$companyUserId]);
        return $stmt->fetchAll();
    }

    /**
     * Recruiter pipeline KPIs for the dashboard (Hardening Item 10):
     * shortlisted volume, interviews awaiting outcome, offers made/accepted.
     */
    public static function getCompanyPipelineStats(int $companyUserId): array
    {
        $db   = get_db();
        $base = 'FROM applications a
                 JOIN jobs j      ON j.id = a.job_id
                 JOIN companies c ON c.id = j.company_id
                 WHERE c.user_id = ?';

        $stmt = $db->prepare("SELECT COUNT(*) $base AND a.status = 'shortlisted'");
        $stmt->execute([$companyUserId]);
        $shortlisted = (int)$stmt->fetchColumn();

        $stmt = $db->prepare(
            "SELECT COUNT(*)
               FROM interviews i
               JOIN applications a ON a.id = i.application_id
               JOIN jobs j         ON j.id = a.job_id
               JOIN companies c    ON c.id = j.company_id
              WHERE c.user_id = ? AND i.status = 'scheduled'"
        );
        $stmt->execute([$companyUserId]);
        $interviewsScheduled = (int)$stmt->fetchColumn();

        $stmt = $db->prepare(
            "SELECT
                SUM(p.status = 'offered')  AS offers_pending,
                SUM(p.status = 'accepted') AS offers_accepted
               FROM placements p
               JOIN companies c ON c.id = p.company_id
              WHERE c.user_id = ?"
        );
        $stmt->execute([$companyUserId]);
        $offers = $stmt->fetch() ?: ['offers_pending' => 0, 'offers_accepted' => 0];

        $stmt = $db->prepare("SELECT COUNT(*) $base AND a.status = 'selected'");
        $stmt->execute([$companyUserId]);
        $selected = (int)$stmt->fetchColumn();

        return [
            'shortlisted'          => $shortlisted,
            'interviews_scheduled' => $interviewsScheduled,
            'offers_pending'       => (int)($offers['offers_pending'] ?? 0),
            'offers_accepted'      => (int)($offers['offers_accepted'] ?? 0),
            'selected'             => $selected,
        ];
    }

    /**
     * All interviews across the authenticated student's applications.
     * Ownership scoped on students.user_id.
     */
    public static function listOwnStudentInterviews(int $userId): array
    {
        $db   = get_db();
        $stmt = $db->prepare(
            'SELECT i.*, j.title AS job_title, c.name AS company_name
               FROM interviews i
               JOIN applications a ON a.id = i.application_id
               JOIN students s     ON s.id = a.student_id
               JOIN jobs j         ON j.id = a.job_id
               JOIN companies c    ON c.id = j.company_id
              WHERE s.user_id = ?
              ORDER BY i.scheduled_at ASC, i.id ASC'
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    // =====================================================
    // HELPERS
    // =====================================================

    /**
     * Resolve a student's login user id from students.id
     * (for notification recipients).
     */
    private static function studentUserIdFor(?int $studentId): int
    {
        if (!$studentId) return 0;
        $stmt = get_db()->prepare('SELECT user_id FROM students WHERE id = ? LIMIT 1');
        $stmt->execute([$studentId]);
        return (int)($stmt->fetchColumn() ?: 0);
    }

    /**
     * Resolve a student's login user id from an application id
     * (for notification recipients).
     */
    private static function studentUserIdForApplication(int $applicationId): int
    {
        $stmt = get_db()->prepare('SELECT s.user_id FROM applications a JOIN students s ON s.id = a.student_id WHERE a.id = ? LIMIT 1');
        $stmt->execute([$applicationId]);
        return (int)($stmt->fetchColumn() ?: 0);
    }

    /** Map a round name to its pipeline stage key. */
    public static function stageForRound(string $roundName): string
    {
        $lower = mb_strtolower($roundName);
        foreach (self::ROUND_STAGE_MAP as $needle => $stage) {
            if (str_contains($lower, $needle)) {
                return $stage;
            }
        }
        return 'assessment'; // generic rounds land on the OA/Assessment stage
    }
}
